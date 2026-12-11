<?php

declare(strict_types=1);

namespace App\Services\Fees;

use App\Exceptions\Domain\FeeException;
use App\Models\AcademicYear;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\Semester;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fee structures (Module 9 setup): items per head, installment template
 * (percentages that add up to 100 %, due dates inside the year) and the
 * late-fine policy. Invoices copy the structure, so later edits only affect
 * new invoices; the scope (year, course, semester, category) is fixed once
 * invoices exist.
 */
final class FeeSetupService
{
    private const DUPLICATE = 1062;

    /**
     * @param  array{academic_year_id: int, course_id: int, semester_id: int|null, category: string|null, name: string,
     *     fine_per_day_paise: int, grace_days: int, max_fine_paise: int, is_active: bool,
     *     items: list<array{fee_head_id: int, amount_paise: int}>, installments: list<array{percent_bp: int, due_date: string}>}  $data
     *
     * @throws FeeException
     */
    public function save(?FeeStructure $structure, array $data): FeeStructure
    {
        $this->validate($structure, $data);

        try {
            return DB::transaction(function () use ($structure, $data): FeeStructure {
                $structure ??= new FeeStructure;
                $structure->fill([
                    'academic_year_id' => $data['academic_year_id'],
                    'course_id' => $data['course_id'],
                    'semester_id' => $data['semester_id'],
                    'category' => $data['category'],
                    'name' => trim($data['name']),
                    'fine_per_day_paise' => $data['fine_per_day_paise'],
                    'grace_days' => $data['grace_days'],
                    'max_fine_paise' => $data['max_fine_paise'],
                    'is_active' => $data['is_active'],
                ])->save();

                $structure->items()->delete();
                $structure->items()->createMany($data['items']);
                $structure->installments()->delete();

                foreach ($data['installments'] as $i => $installment) {
                    $structure->installments()->create(['sequence' => $i + 1, 'percent_bp' => $installment['percent_bp'], 'due_date' => $installment['due_date']]);
                }

                return $structure->load(['items', 'installments']);
            });
        } catch (QueryException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === self::DUPLICATE) {
                throw new FeeException('A fee structure for this year, course, semester and category already exists.');
            }

            throw $e;
        }
    }

    /**
     * @throws FeeException
     */
    public function delete(FeeStructure $structure): void
    {
        if ($structure->invoices()->exists()) {
            throw new FeeException('Invoices were generated from this structure. Deactivate it instead.');
        }

        $structure->delete();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws FeeException
     */
    private function validate(?FeeStructure $structure, array $data): void
    {
        $year = AcademicYear::query()->findOrFail($data['academic_year_id']);

        if ($data['semester_id'] !== null && ! Semester::query()->whereKey($data['semester_id'])->where('course_id', $data['course_id'])->exists()) {
            throw new FeeException('The semester does not belong to the course.');
        }

        if ($structure?->exists && $structure->invoices()->exists()) {
            $scopeChanged = $structure->academic_year_id !== (int) $data['academic_year_id'] || $structure->course_id !== (int) $data['course_id']
                || $structure->semester_id !== $data['semester_id'] || $structure->category?->value !== $data['category'];

            if ($scopeChanged) {
                throw new FeeException('Invoices exist for this structure: its year, course, semester and category can no longer change.');
            }
        }

        $items = $data['items'];
        $heads = array_column($items, 'fee_head_id');

        if ($items === [] || count($heads) !== count(array_unique($heads))) {
            throw new FeeException('Add at least one fee head, each only once.');
        }

        foreach ($items as $item) {
            if ($item['amount_paise'] <= 0) {
                throw new FeeException('Every fee head needs an amount above zero.');
            }
        }

        $known = $structure?->exists ? $structure->items()->pluck('fee_head_id')->all() : [];
        $inactive = FeeHead::query()->whereIn('id', array_diff($heads, $known))->where('is_active', false)->pluck('name');

        if ($inactive->isNotEmpty() || FeeHead::query()->whereIn('id', $heads)->count() !== count($heads)) {
            throw new FeeException('Choose active fee heads only.');
        }

        $installments = $data['installments'];

        if ($installments === [] || array_sum(array_column($installments, 'percent_bp')) !== 10000) {
            throw new FeeException('The installments must add up to exactly 100%.');
        }

        $previous = null;

        foreach ($installments as $installment) {
            $due = Carbon::parse($installment['due_date'])->startOfDay();

            if ($installment['percent_bp'] <= 0) {
                throw new FeeException('Every installment needs a share above 0%.');
            }

            if ($due->lt($year->start_date) || $due->gt($year->end_date)) {
                throw new FeeException('Installment due dates must fall inside the academic year '.$year->name.'.');
            }

            if ($previous !== null && ! $due->gt($previous)) {
                throw new FeeException('Installment due dates must be in order, one after another.');
            }

            $previous = $due;
        }

        if ($data['max_fine_paise'] < 0 || $data['fine_per_day_paise'] < 0 || $data['grace_days'] < 0) {
            throw new FeeException('The fine policy cannot be negative.');
        }
    }
}
