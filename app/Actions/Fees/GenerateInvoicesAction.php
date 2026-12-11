<?php

declare(strict_types=1);

namespace App\Actions\Fees;

use App\Enums\ApprovalStatus;
use App\Enums\FeeStatus;
use App\Enums\StudentStatus;
use App\Models\Concession;
use App\Models\FeeInstallmentTemplate;
use App\Models\FeeStructure;
use App\Models\FeeStructureItem;
use App\Models\Student;
use App\Models\StudentFee;
use App\Services\Core\NumberSequenceService;
use App\Services\Fees\FeeLedgerService;
use App\Services\Fees\FeeMath;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * Module 9 GenerateInvoicesAction: copy a structure's items into a student's
 * invoice, split it into installments, apply approved concessions.
 * Idempotent: unique (student, year, structure) — a second run skips.
 *
 * Each student gets the most specific active structure of the year for their
 * course: one naming their semester beats "all semesters", one naming their
 * category beats "all categories".
 */
final class GenerateInvoicesAction
{
    private const DUPLICATE = 1062;

    public function __construct(
        private readonly NumberSequenceService $sequences,
        private readonly FeeLedgerService $ledger,
    ) {}

    /** The structure that applies to a student in a year, if any. */
    public function structureFor(Student $student, int $yearId): ?FeeStructure
    {
        return $this->pick($student, $this->candidates($yearId, $student->course_id));
    }

    /**
     * Students the structure applies to, split into those still without its invoice and those with one.
     *
     * @return array{pending: Collection<int, Student>, invoiced: int}
     */
    public function preview(FeeStructure $structure): array
    {
        $candidates = $this->candidates($structure->academic_year_id, $structure->course_id);
        $students = $structure->studentsQuery()->get()
            ->filter(fn (Student $s): bool => $this->pick($s, $candidates)?->id === $structure->id);
        $invoiced = StudentFee::query()->where('fee_structure_id', $structure->id)->whereIn('student_id', $students->modelKeys())->pluck('student_id')->all();

        return [
            'pending' => $students->reject(fn (Student $s): bool => in_array($s->id, $invoiced, true))->values(),
            'invoiced' => count($invoiced),
        ];
    }

    /** @return array{created: int, skipped: int} */
    public function forStructure(FeeStructure $structure): array
    {
        $preview = $this->preview($structure);
        $created = 0;

        foreach ($preview['pending'] as $student) {
            $created += $this->forStudent($student, $structure)->wasRecentlyCreated ? 1 : 0;
        }

        return ['created' => $created, 'skipped' => $preview['invoiced'] + $preview['pending']->count() - $created];
    }

    /** One invoice; returns the existing one when it was generated before. */
    public function forStudent(Student $student, FeeStructure $structure): StudentFee
    {
        $existing = $this->existing($student, $structure);

        if ($existing !== null) {
            return $existing;
        }

        $structure->loadMissing(['items', 'installments', 'academicYear']);

        try {
            return DB::transaction(function () use ($student, $structure): StudentFee {
                $gross = $structure->total();
                $fee = StudentFee::query()->create([
                    'student_id' => $student->id,
                    'academic_year_id' => $structure->academic_year_id,
                    'fee_structure_id' => $structure->id,
                    'invoice_no' => $this->invoiceNumber($structure),
                    'gross_paise' => $gross,
                    'concession_paise' => 0,
                    'net_paise' => $gross,
                    'paid_paise' => 0,
                    'status' => FeeStatus::Pending,
                ]);
                $fee->items()->createMany($structure->items->map(fn (FeeStructureItem $i): array => ['fee_head_id' => $i->fee_head_id, 'amount_paise' => $i->amount_paise])->all());

                $shares = FeeMath::split($gross->paise, $structure->installments->mapWithKeys(fn (FeeInstallmentTemplate $t): array => [$t->sequence => $t->percent_bp])->all());

                foreach ($structure->installments as $template) {
                    $fee->installments()->create([
                        'sequence' => $template->sequence,
                        // a due date that has already passed starts today: no backdated fines
                        'due_date' => $template->due_date->lt(today()) ? today() : $template->due_date,
                        'amount_paise' => Money::ofPaise($shares[$template->sequence]),
                        'status' => FeeStatus::Pending,
                    ]);
                }

                $fee = $this->ledger->lock($fee);
                $concessions = Concession::query()->where('student_id', $student->id)->where('academic_year_id', $structure->academic_year_id)
                    ->where('status', ApprovalStatus::Approved)->whereNull('student_fee_id')->orderBy('id')->lockForUpdate()->get();

                foreach ($concessions as $concession) {
                    $this->ledger->applyConcession($fee, $concession);
                }

                $this->ledger->refresh($fee);
                $fee->wasRecentlyCreated = true;

                return $fee;
            });
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === self::DUPLICATE && ($existing = $this->existing($student, $structure)) !== null) {
                return $existing; // generated concurrently
            }

            throw $e;
        }
    }

    private function existing(Student $student, FeeStructure $structure): ?StudentFee
    {
        return StudentFee::query()->where('student_id', $student->id)
            ->where('academic_year_id', $structure->academic_year_id)->where('fee_structure_id', $structure->id)->first();
    }

    /** INV/2026-27/000001 — numbered per academic year. */
    private function invoiceNumber(FeeStructure $structure): string
    {
        $scope = 'INV/'.$structure->academicYear->name;

        return $scope.'/'.str_pad((string) $this->sequences->next('invoice', $scope), 6, '0', STR_PAD_LEFT);
    }

    /** @return Collection<int, FeeStructure> */
    private function candidates(int $yearId, int $courseId): Collection
    {
        return FeeStructure::query()->where('academic_year_id', $yearId)->where('course_id', $courseId)->where('is_active', true)->get();
    }

    /** @param  Collection<int, FeeStructure>  $candidates */
    private function pick(Student $student, Collection $candidates): ?FeeStructure
    {
        if (! in_array($student->status, [StudentStatus::Active, StudentStatus::Detained], true)) {
            return null;
        }

        return $candidates
            ->filter(fn (FeeStructure $s): bool => ($s->semester_id === null || $s->semester_id === $student->current_semester_id)
                && ($s->category === null || $s->category === $student->category))
            ->sortByDesc(fn (FeeStructure $s): int => ($s->semester_id !== null ? 2 : 0) + ($s->category !== null ? 1 : 0))
            ->first();
    }
}
