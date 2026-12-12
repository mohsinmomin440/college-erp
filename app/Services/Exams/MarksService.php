<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\MarkStatus;
use App\Enums\StudentStatus;
use App\Events\MarksVerified;
use App\Exceptions\Domain\MarksException;
use App\Exports\ArrayExport;
use App\Models\Division;
use App\Models\Exam;
use App\Models\Mark;
use App\Models\MarkRevision;
use App\Models\MarkSheet;
use App\Models\Result;
use App\Models\Student;
use App\Models\User;
use App\Services\Dashboard\DashboardCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Mark sheets & marks entry workflow (Module 10, §4.1–4.2):
 * Draft/Returned → Submitted → Verified (or Returned) → Reopened → Published.
 */
final class MarksService
{
    public function __construct(private readonly ExamService $exams) {}

    /**
     * Create one mark sheet per (scheduled subject × division of exam's year+semester)
     * and seed empty draft rows for the current roster. Idempotent.
     */
    public function openSheetsForExam(Exam $exam): void
    {
        $subjectIds = $exam->schedules()->pluck('subject_id')->map(fn ($id): int => (int) $id)->all();

        if ($subjectIds === []) {
            return;
        }

        foreach ($this->sheetKeys($exam, $subjectIds) as [$subjectId, $divisionId]) {
            $sheet = MarkSheet::query()->firstOrCreate(
                ['exam_id' => $exam->id, 'subject_id' => $subjectId, 'division_id' => $divisionId],
                ['status' => MarkStatus::Draft],
            );

            $this->ensureDraftRows($sheet);
        }
    }

    /**
     * Eligible students for a mark sheet. Supplementary filters to students whose
     * latest published attempt in this subject is a failure.
     *
     * @return Collection<int, Student>
     */
    public function roster(MarkSheet $sheet): Collection
    {
        $sheet->loadMissing('exam:id,academic_year_id,semester_id,type');
        $exam = $sheet->exam;

        if ($exam->type === ExamType::Supplementary) {
            $candidates = $this->exams->supplementaryCandidates($exam->semester_id, [$sheet->subject_id]);
            $ids = array_keys(array_filter(
                $candidates,
                fn (array $c): bool => $c['division_id'] === $sheet->division_id,
            ));

            return Student::query()
                ->with('user:id,name')
                ->whereIn('id', $ids === [] ? [0] : $ids)
                ->orderBy('enrollment_no')
                ->get();
        }

        return Student::query()
            ->with('user:id,name')
            ->where('status', '!=', StudentStatus::Dropped->value)
            ->whereHas('enrollments', fn ($q) => $q
                ->where('academic_year_id', $exam->academic_year_id)
                ->where('semester_id', $exam->semester_id)
                ->where('division_id', $sheet->division_id)
                ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Detained]))
            ->orderBy('enrollment_no')
            ->get();
    }

    /**
     * Students whose marks produce a result: everyone with a mark row in the
     * exam except dropped students (who are not on any roster either).
     *
     * @return list<int>
     */
    public function resultStudentIds(Exam $exam): array
    {
        return Mark::query()
            ->join('students', 'students.id', '=', 'marks.student_id')
            ->where('marks.exam_id', $exam->id)
            ->whereNull('students.deleted_at')
            ->where('students.status', '!=', StudentStatus::Dropped->value)
            ->distinct()
            ->orderBy('marks.student_id')
            ->pluck('marks.student_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * (subject, division) pairs that need a mark sheet.
     * Regular exams: every scheduled subject × every division of the exam's year
     * and semester. Supplementary: only where a student who failed that subject
     * sat the semester (that division may belong to an earlier year).
     *
     * @param  list<int>  $subjectIds
     * @return list<array{0: int, 1: int}>
     */
    private function sheetKeys(Exam $exam, array $subjectIds): array
    {
        if ($exam->type === ExamType::Supplementary) {
            $keys = [];

            foreach ($subjectIds as $subjectId) {
                $divisions = array_unique(array_column(
                    $this->exams->supplementaryCandidates($exam->semester_id, [$subjectId]),
                    'division_id',
                ));
                sort($divisions);

                foreach ($divisions as $divisionId) {
                    $keys[] = [$subjectId, (int) $divisionId];
                }
            }

            return $keys;
        }

        $divisionIds = Division::query()
            ->where('academic_year_id', $exam->academic_year_id)
            ->where('semester_id', $exam->semester_id)
            ->where(function ($q) use ($exam): void {
                $q->where('is_active', true)
                    ->orWhereHas('enrollments', fn ($e) => $e->where('academic_year_id', $exam->academic_year_id)
                        ->where('semester_id', $exam->semester_id)
                        ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Detained]));
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $keys = [];

        foreach ($subjectIds as $subjectId) {
            foreach ($divisionIds as $divisionId) {
                $keys[] = [$subjectId, $divisionId];
            }
        }

        return $keys;
    }

    /**
     * Seed empty draft marks rows for any late-added roster students when the
     * sheet is Draft or Returned.
     */
    public function ensureDraftRows(MarkSheet $sheet): void
    {
        if (! $sheet->status->isEditable()) {
            return;
        }

        $rosterIds = $this->roster($sheet)->pluck('id')->map(fn ($id): int => (int) $id)->all();

        if ($rosterIds === []) {
            return;
        }

        $existingIds = Mark::query()
            ->where('exam_id', $sheet->exam_id)
            ->where('subject_id', $sheet->subject_id)
            ->whereIn('student_id', $rosterIds)
            ->pluck('student_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $missing = array_diff($rosterIds, $existingIds);

        foreach ($missing as $studentId) {
            Mark::query()->firstOrCreate(
                ['exam_id' => $sheet->exam_id, 'subject_id' => $sheet->subject_id, 'student_id' => $studentId],
                [
                    'mark_sheet_id' => $sheet->id,
                    'is_absent' => false,
                    'status' => $sheet->status,
                ],
            );
        }
    }

    /**
     * Roster students who either have no mark row or have incomplete marks.
     *
     * @return list<Student>
     */
    public function missingRosterStudents(MarkSheet $sheet): array
    {
        $sheet->loadMissing(['exam:id,academic_year_id,semester_id,type', 'subject']);
        $roster = $this->roster($sheet);
        $marks = Mark::query()
            ->where('mark_sheet_id', $sheet->id)
            ->get()
            ->keyBy('student_id');

        $hasExternal = $sheet->exam->type->producesResult();
        $missing = [];

        foreach ($roster as $student) {
            /** @var Mark|null $mark */
            $mark = $marks->get($student->id);

            if ($mark === null || ! $this->isRowComplete($mark, $hasExternal)) {
                $missing[] = $student;
            }
        }

        return $missing;
    }

    /**
     * Auto-save or import a single student's marks row.
     *
     * @throws MarksException
     */
    public function saveRow(
        MarkSheet $sheet,
        int $studentId,
        int|string|null $internal,
        int|string|null $external,
        bool $isAbsent,
        User $actor,
        ?string $expectedUpdatedAt = null,
    ): Mark {
        return DB::transaction(function () use ($sheet, $studentId, $internal, $external, $isAbsent, $actor, $expectedUpdatedAt): Mark {
            /** @var MarkSheet $locked */
            $locked = MarkSheet::query()->with(['exam', 'subject'])->whereKey($sheet->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->exam->status, [ExamStatus::MarksEntry, ExamStatus::Verification], true)) {
                throw new MarksException('Marks can only be entered while the exam is in Marks Entry or Verification.');
            }

            if (! $locked->status->isEditable()) {
                throw new MarksException('This mark sheet is '.$locked->status->label().' and cannot be edited.');
            }

            if ($expectedUpdatedAt !== null && $locked->updated_at->format('Y-m-d H:i:s.u') !== $expectedUpdatedAt) {
                throw new MarksException('This mark sheet was modified in another tab. Refresh the page before saving.');
            }

            if (! $this->roster($locked)->contains('id', $studentId)) {
                throw new MarksException('Student is not on the roster for this mark sheet.');
            }

            $subject = $locked->subject;
            $hasExternal = $locked->exam->type->producesResult();

            if (! $hasExternal && $external !== null && trim((string) $external) !== '') {
                throw new MarksException('Internal and practical exams do not accept external marks.');
            }

            [$internalFormatted, $externalFormatted] = $this->validateValues(
                $internal,
                $hasExternal ? $external : null,
                $isAbsent,
                $subject->internal_max,
                $subject->external_max,
            );

            $mark = Mark::query()
                ->where('exam_id', $locked->exam_id)
                ->where('subject_id', $locked->subject_id)
                ->where('student_id', $studentId)
                ->lockForUpdate()
                ->first();

            $old = $mark === null ? null : [
                'internal_marks' => $mark->internal_marks,
                'external_marks' => $mark->external_marks,
                'is_absent' => $mark->is_absent,
            ];

            $mark ??= new Mark([
                'mark_sheet_id' => $locked->id,
                'exam_id' => $locked->exam_id,
                'subject_id' => $locked->subject_id,
                'student_id' => $studentId,
            ]);

            $mark->fill([
                'mark_sheet_id' => $locked->id,
                'internal_marks' => $internalFormatted,
                'external_marks' => $externalFormatted,
                'is_absent' => $isAbsent,
                'status' => $locked->status,
                'entered_by' => $actor->id,
            ]);

            $changed = $mark->isDirty(['internal_marks', 'external_marks', 'is_absent']);
            $mark->save();

            if ($changed && $locked->reopen_reason !== null && $old !== null) {
                MarkRevision::query()->create([
                    'mark_id' => $mark->id,
                    'old_values' => $old,
                    'new_values' => [
                        'internal_marks' => $mark->internal_marks,
                        'external_marks' => $mark->external_marks,
                        'is_absent' => $mark->is_absent,
                    ],
                    'reason' => $locked->reopen_reason,
                    'changed_by' => $actor->id,
                ]);
            }

            if ($changed) {
                // Ensure any pre-existing unpublished compute is recognised as stale even within the same second.
                Result::query()
                    ->where('exam_id', $locked->exam_id)
                    ->whereNull('published_at')
                    ->where('computed_at', '>=', $mark->updated_at)
                    ->update(['computed_at' => $mark->updated_at->copy()->subSecond()]);
            }

            $locked->touch();

            return $mark;
        });
    }

    /**
     * @throws MarksException
     */
    public function submit(MarkSheet $sheet, User $actor): MarkSheet
    {
        return DB::transaction(function () use ($sheet, $actor): MarkSheet {
            /** @var MarkSheet $locked */
            $locked = MarkSheet::query()->with(['exam', 'subject'])->whereKey($sheet->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->exam->status, [ExamStatus::MarksEntry, ExamStatus::Verification], true)) {
                throw new MarksException('Marks can only be submitted while the exam is in Marks Entry or Verification.');
            }

            if (! $locked->status->isEditable()) {
                throw new MarksException('Only Draft or Returned mark sheets can be submitted.');
            }

            $missing = $this->missingRosterStudents($locked);

            if ($missing !== []) {
                $names = implode(', ', array_map(fn (Student $s): string => $s->enrollment_no, array_slice($missing, 0, 5)));

                throw new MarksException('Marks are incomplete for: '.$names.(count($missing) > 5 ? '…' : '.'));
            }

            $locked->forceFill([
                'status' => MarkStatus::Submitted,
                'submitted_by' => $actor->id,
                'submitted_at' => now(),
                'return_comment' => null,
            ])->save();

            Mark::query()->where('mark_sheet_id', $locked->id)->update(['status' => MarkStatus::Submitted->value]);

            activity('audit')->performedOn($locked)->causedBy($actor)->event('submitted')->log('Mark sheet submitted');
            DashboardCache::invalidate('admin', 'hod');

            return $sheet->refresh();
        });
    }

    /**
     * HOD verifies a submitted mark sheet and notifies Admins.
     *
     * @throws MarksException
     */
    public function verify(MarkSheet $sheet, User $actor): MarkSheet
    {
        $verified = DB::transaction(function () use ($sheet, $actor): MarkSheet {
            /** @var MarkSheet $locked */
            $locked = MarkSheet::query()->with(['exam', 'subject'])->whereKey($sheet->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== MarkStatus::Submitted) {
                throw new MarksException('Only Submitted mark sheets can be verified.');
            }

            $missing = $this->missingRosterStudents($locked);

            if ($missing !== []) {
                $names = implode(', ', array_map(fn (Student $s): string => $s->enrollment_no, array_slice($missing, 0, 5)));

                throw new MarksException('Return this sheet first — missing marks for roster student(s): '.$names);
            }

            $locked->forceFill([
                'status' => MarkStatus::Verified,
                'verified_by' => $actor->id,
                'verified_at' => now(),
                'return_comment' => null,
            ])->save();

            Mark::query()->where('mark_sheet_id', $locked->id)->update([
                'status' => MarkStatus::Verified->value,
                'verified_by' => $actor->id,
            ]);

            activity('audit')->performedOn($locked)->causedBy($actor)->event('verified')->log('Mark sheet verified');

            return $locked;
        });

        MarksVerified::dispatch($verified);
        DashboardCache::invalidate('admin', 'hod');

        return $sheet->refresh();
    }

    /**
     * HOD returns a submitted sheet to the faculty with a mandatory comment.
     *
     * @throws MarksException
     */
    public function returnSheet(MarkSheet $sheet, string $comment, User $actor): MarkSheet
    {
        $trimmed = trim($comment);

        if (mb_strlen($trimmed) < 3) {
            throw new MarksException('Provide a return comment (at least 3 characters).');
        }

        return DB::transaction(function () use ($sheet, $trimmed, $actor): MarkSheet {
            /** @var MarkSheet $locked */
            $locked = MarkSheet::query()->whereKey($sheet->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== MarkStatus::Submitted) {
                throw new MarksException('Only Submitted mark sheets can be returned.');
            }

            $locked->forceFill([
                'status' => MarkStatus::Returned,
                'return_comment' => $trimmed,
            ])->save();

            Mark::query()->where('mark_sheet_id', $locked->id)->update(['status' => MarkStatus::Returned->value]);

            activity('audit')->performedOn($locked)->causedBy($actor)->event('returned')
                ->withProperties(['comment' => $trimmed])
                ->log('Mark sheet returned for correction');
            DashboardCache::invalidate('admin', 'hod');

            return $sheet->refresh();
        });
    }

    /**
     * HOD reopens a verified sheet before results are published. Subsequent edits
     * write mark_revisions rows.
     *
     * @throws MarksException
     */
    public function reopen(MarkSheet $sheet, string $reason, User $actor): MarkSheet
    {
        $trimmed = trim($reason);

        if (mb_strlen($trimmed) < 3) {
            throw new MarksException('Provide a reason (at least 3 characters) to reopen this sheet.');
        }

        return DB::transaction(function () use ($sheet, $trimmed, $actor): MarkSheet {
            /** @var MarkSheet $locked */
            $locked = MarkSheet::query()->with('exam')->whereKey($sheet->id)->lockForUpdate()->firstOrFail();

            if ($locked->exam->status === ExamStatus::Published || Result::query()->where('exam_id', $locked->exam_id)->whereNotNull('published_at')->exists()) {
                throw new MarksException('Cannot reopen marks after results are published.');
            }

            if ($locked->status !== MarkStatus::Verified) {
                throw new MarksException('Only Verified mark sheets can be reopened.');
            }

            $locked->forceFill([
                'status' => MarkStatus::Returned,
                'reopen_reason' => $trimmed,
                'verified_by' => null,
                'verified_at' => null,
            ])->save();

            Mark::query()->where('mark_sheet_id', $locked->id)->update([
                'status' => MarkStatus::Returned->value,
                'verified_by' => null,
            ]);

            $this->ensureDraftRows($locked);

            // Any computed unpublished results are now stale relative to this reopen.
            Result::query()
                ->where('exam_id', $locked->exam_id)
                ->whereNull('published_at')
                ->where('computed_at', '>=', now())
                ->update(['computed_at' => now()->subSecond()]);

            activity('audit')->performedOn($locked)->causedBy($actor)->event('reopened')
                ->withProperties(['reason' => $trimmed])
                ->log('Verified mark sheet reopened');
            DashboardCache::invalidate('admin', 'hod');

            return $sheet->refresh();
        });
    }

    /**
     * Pre-filled Excel template for this mark sheet.
     */
    public function templateExport(MarkSheet $sheet): ArrayExport
    {
        $roster = $this->roster($sheet);
        $marks = Mark::query()->where('mark_sheet_id', $sheet->id)->get()->keyBy('student_id');

        $rows = $roster->map(function (Student $student) use ($marks): array {
            /** @var Mark|null $mark */
            $mark = $marks->get($student->id);

            return [
                $student->enrollment_no,
                $student->user->name,
                $mark?->internal_marks,
                $mark?->external_marks,
                $mark?->is_absent ? 'Y' : 'N',
            ];
        })->values()->all();

        return new ArrayExport(['enrollment_no', 'name', 'internal', 'external', 'absent'], $rows);
    }

    /**
     * @return array{0: string|null, 1: string|null}
     *
     * @throws MarksException
     */
    public function validateValues(
        int|string|null $internal,
        int|string|null $external,
        bool $isAbsent,
        int $internalMax,
        int $externalMax,
    ): array {
        $internalFormatted = $this->parseAndBound($internal, $internalMax, 'Internal');

        if ($isAbsent) {
            if ($external !== null && trim((string) $external) !== '') {
                throw new MarksException('Absent students cannot have external marks.');
            }

            return [$internalFormatted, null];
        }

        $externalFormatted = $this->parseAndBound($external, $externalMax, 'External');

        return [$internalFormatted, $externalFormatted];
    }

    private function parseAndBound(int|string|null $value, int $max, string $label): ?string
    {
        try {
            $hundredths = GradeCalculator::tryParseHundredths($value);
        } catch (InvalidArgumentException) {
            throw new MarksException("{$label} marks must be a valid number with at most 2 decimal places.");
        }

        if ($hundredths === null) {
            return null;
        }

        if ($hundredths < 0) {
            throw new MarksException("{$label} marks cannot be negative.");
        }

        if ($hundredths > $max * 100) {
            throw new MarksException("{$label} marks ({$value}) cannot exceed {$max}.");
        }

        return GradeCalculator::formatHundredths($hundredths);
    }

    private function isRowComplete(Mark $mark, bool $hasExternal): bool
    {
        if ($mark->is_absent) {
            return $mark->external_marks === null;
        }

        if ($mark->internal_marks === null) {
            return false;
        }

        if ($hasExternal && $mark->external_marks === null) {
            return false;
        }

        return true;
    }

    /**
     * Latest audit timestamp across all mark rows of an exam.
     */
    public function latestMarkTimestamp(Exam $exam): ?Carbon
    {
        $max = Mark::query()->where('exam_id', $exam->id)->max('updated_at');

        return $max === null ? null : Carbon::parse((string) $max);
    }
}
