<?php

declare(strict_types=1);

namespace App\Actions\Exams;

use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\MarkStatus;
use App\Enums\ResultStatus;
use App\Exceptions\Domain\ExamException;
use App\Exceptions\Domain\ResultAlreadyPublishedException;
use App\Models\Exam;
use App\Models\Mark;
use App\Models\MarkSheet;
use App\Models\Result;
use App\Models\ResultSubject;
use App\Models\User;
use App\Services\Core\SettingsService;
use App\Services\Exams\GradeCalculator;
use App\Services\Exams\MarksService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Computes results and subject outcomes for an External or Supplementary exam
 * (Module 11, §4.4). Idempotent and re-runnable until published.
 *
 * @phpstan-type SubjectRow array{subject_id: int, internal: string|null, external: string|null, total: string, total_hundredths: int, max_total: int, is_pass: bool, is_absent: bool, grade: string, grade_point: string, grade_point_hundredths: int, credits: int, credits_earned: int, attempt_no: int}
 */
final class ComputeResultsAction
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly MarksService $marks,
    ) {}

    /**
     * Compute results for all students (or a chunk of student IDs) of $exam.
     * Dropped students are skipped; a full run also removes their stale,
     * unpublished results.
     *
     * @param  list<int>|null  $onlyStudentIds
     *
     * @throws ExamException
     * @throws ResultAlreadyPublishedException
     */
    public function execute(Exam $exam, ?array $onlyStudentIds = null): int
    {
        $this->assertComputable($exam);

        $calculator = GradeCalculator::fromScale();
        $atktLimit = $this->settings->int('exams.atkt_limit', 2);
        $eligibleIds = $this->marks->resultStudentIds($exam);

        if ($onlyStudentIds === null) {
            $this->pruneStale($exam, $eligibleIds);
        } else {
            $eligibleIds = array_values(array_intersect($eligibleIds, $onlyStudentIds));
        }

        /** @var Collection<int, Collection<int, Mark>> $byStudent */
        $byStudent = Mark::query()
            ->with('subject')
            ->where('exam_id', $exam->id)
            ->whereIn('student_id', $eligibleIds === [] ? [0] : $eligibleIds)
            ->orderBy('student_id')
            ->orderBy('subject_id')
            ->get()
            ->groupBy('student_id');

        $count = 0;

        foreach ($byStudent as $studentId => $studentMarks) {
            DB::transaction(function () use ($exam, $studentId, $studentMarks, $calculator, $atktLimit): void {
                $this->computeStudent($exam, (int) $studentId, $studentMarks, $calculator, $atktLimit);
            });
            $count++;
        }

        return $count;
    }

    /**
     * Delete unpublished results of students who no longer get one (e.g. dropped
     * after an earlier compute).
     *
     * @param  list<int>  $eligibleIds
     */
    public function pruneStale(Exam $exam, array $eligibleIds): int
    {
        return DB::transaction(function () use ($exam, $eligibleIds): int {
            $staleIds = Result::query()
                ->where('exam_id', $exam->id)
                ->whereNull('published_at')
                ->when($eligibleIds !== [], fn ($q) => $q->whereNotIn('student_id', $eligibleIds))
                ->pluck('id');

            if ($staleIds->isEmpty()) {
                return 0;
            }

            ResultSubject::query()->whereIn('result_id', $staleIds)->delete();

            return Result::query()->whereIn('id', $staleIds)->delete();
        });
    }

    /**
     * Revaluation (§5.1): re-grade only $subjectId in the student's published
     * result for $exam; every other subject keeps its published grade, so a
     * grade-scale change after publish does not leak into other subjects.
     * Later published results of the same semester that copied this attempt
     * (a supplementary result) get the same new row, so the effective result
     * and therefore CGPA follow the revaluation.
     *
     * @throws ExamException
     */
    public function recomputeSinglePublished(Exam $exam, int $studentId, int $subjectId): Result
    {
        $calculator = GradeCalculator::fromScale();
        $atktLimit = $this->settings->int('exams.atkt_limit', 2);

        return DB::transaction(function () use ($exam, $studentId, $subjectId, $calculator, $atktLimit): Result {
            /** @var Result|null $result */
            $result = Result::query()
                ->with('subjects')
                ->where('student_id', $studentId)
                ->where('semester_id', $exam->semester_id)
                ->where('exam_id', $exam->id)
                ->lockForUpdate()
                ->first();

            if ($result === null || $result->published_at === null) {
                throw new ExamException('Only a published result can be revised.');
            }

            /** @var Mark $mark */
            $mark = Mark::query()
                ->with('subject')
                ->where('exam_id', $exam->id)
                ->where('subject_id', $subjectId)
                ->where('student_id', $studentId)
                ->firstOrFail();

            $existing = $result->subjects->firstWhere('subject_id', $subjectId);
            $attempt = $existing !== null ? $existing->attempt_no : 1;
            $subject = $mark->subject;

            $newRow = [
                'subject_id' => $subjectId,
                ...$calculator->subjectOutcome(
                    $mark->internal_marks,
                    $mark->external_marks,
                    $mark->is_absent,
                    $subject->internal_max,
                    $subject->external_max,
                    $subject->internal_pass,
                    $subject->external_pass,
                    $subject->total_pass,
                    $subject->credits,
                ),
                'attempt_no' => $attempt,
            ];

            $rows = $this->rowsFromResult($result);
            $rows[$subjectId] = $newRow;
            $this->writeResult($result, $rows, $calculator, $atktLimit, revised: true);

            $later = Result::query()
                ->with('subjects')
                ->where('student_id', $studentId)
                ->where('semester_id', $exam->semester_id)
                ->whereKeyNot($result->id)
                ->whereNotNull('published_at')
                ->where(function ($q) use ($result): void {
                    $q->where('published_at', '>', $result->published_at)
                        ->orWhere(fn ($tie) => $tie->where('published_at', $result->published_at)->where('id', '>', $result->id));
                })
                ->orderBy('published_at')
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            foreach ($later as $next) {
                $copied = $next->subjects->firstWhere('subject_id', $subjectId);

                // Only a copy of this attempt follows; a re-attempt keeps its own marks.
                if ($copied === null || $copied->attempt_no !== $attempt) {
                    continue;
                }

                $nextRows = $this->rowsFromResult($next);
                $nextRows[$subjectId] = $newRow;
                $this->writeResult($next, $nextRows, $calculator, $atktLimit, revised: true);
            }

            return $result->refresh();
        });
    }

    /**
     * Admin withholds a student's result with a mandatory reason.
     *
     * @throws ExamException
     */
    public function withhold(Result $result, string $reason, User $actor): Result
    {
        $trimmed = trim($reason);

        if (mb_strlen($trimmed) < 3) {
            throw new ExamException('Provide a reason (at least 3 characters) to withhold a result.');
        }

        return DB::transaction(function () use ($result, $trimmed, $actor): Result {
            /** @var Result $locked */
            $locked = Result::query()->whereKey($result->id)->lockForUpdate()->firstOrFail();

            $locked->forceFill([
                'result_status' => ResultStatus::Withheld,
                'withheld_reason' => $trimmed,
            ])->save();

            activity('audit')->performedOn($locked)->causedBy($actor)->event('withheld')
                ->withProperties(['reason' => $trimmed])
                ->log('Result withheld');

            return $locked;
        });
    }

    public function releaseWithhold(Result $result, User $actor): Result
    {
        $atktLimit = $this->settings->int('exams.atkt_limit', 2);
        $calculator = GradeCalculator::fromScale();

        return DB::transaction(function () use ($result, $actor, $atktLimit, $calculator): Result {
            /** @var Result $locked */
            $locked = Result::query()->with('subjects')->whereKey($result->id)->lockForUpdate()->firstOrFail();

            if ($locked->result_status !== ResultStatus::Withheld) {
                return $locked;
            }

            $rows = $locked->subjects->map(fn (ResultSubject $s): array => [
                'is_pass' => $s->is_pass,
                'is_absent' => $s->is_absent,
            ])->all();

            $locked->forceFill([
                'result_status' => $calculator->resultStatus($rows, $atktLimit),
                'withheld_reason' => null,
            ])->save();

            activity('audit')->performedOn($locked)->causedBy($actor)->event('withhold_released')
                ->log('Result withhold released');

            return $locked;
        });
    }

    /**
     * @throws ExamException
     * @throws ResultAlreadyPublishedException
     */
    public function assertComputable(Exam $exam): void
    {
        if (! $exam->type->producesResult()) {
            throw new ExamException('Results are only computed for External and Supplementary exams.');
        }

        if ($exam->status === ExamStatus::Published) {
            throw new ResultAlreadyPublishedException('Results for this exam have already been published.');
        }

        if ($exam->status !== ExamStatus::Verification) {
            throw new ExamException('Exam must be in Verification status before computing results.');
        }

        $sheets = MarkSheet::query()
            ->with(['subject:id,code', 'division:id,name'])
            ->where('exam_id', $exam->id)
            ->get();

        if ($sheets->isEmpty()) {
            throw new ExamException('No mark sheets found for this exam.');
        }

        $pending = $sheets->filter(fn (MarkSheet $s): bool => $s->status !== MarkStatus::Verified);

        if ($pending->isNotEmpty()) {
            $labels = $pending->take(5)->map(fn (MarkSheet $s): string => $s->subject->code.' '.$s->division->name.' ('.$s->status->label().')')->implode(', ');

            throw new ExamException('All mark sheets must be Verified first. Pending: '.$labels.($pending->count() > 5 ? '…' : '.'));
        }
    }

    /**
     * @param  Collection<int, Mark>  $studentMarks
     */
    private function computeStudent(
        Exam $exam,
        int $studentId,
        Collection $studentMarks,
        GradeCalculator $calculator,
        int $atktLimit,
    ): Result {
        /** @var Result|null $existing */
        $existing = Result::query()
            ->where('student_id', $studentId)
            ->where('semester_id', $exam->semester_id)
            ->where('exam_id', $exam->id)
            ->lockForUpdate()
            ->first();

        if ($existing?->published_at !== null) {
            throw new ResultAlreadyPublishedException('Results for this exam are already published.');
        }

        /** @var array<int, SubjectRow> $priorBySubject */
        $priorBySubject = [];

        if ($exam->type === ExamType::Supplementary) {
            $priorResult = Result::query()
                ->with('subjects')
                ->where('student_id', $studentId)
                ->where('semester_id', $exam->semester_id)
                ->where('exam_id', '!=', $exam->id)
                ->whereNotNull('published_at')
                ->orderByDesc('published_at')
                ->orderByDesc('id')
                ->first();

            if ($priorResult !== null) {
                $priorBySubject = $this->rowsFromResult($priorResult);
            }
        }

        $merged = $priorBySubject;

        foreach ($studentMarks as $mark) {
            $subject = $mark->subject;
            $outcome = $calculator->subjectOutcome(
                $mark->internal_marks,
                $mark->external_marks,
                $mark->is_absent,
                $subject->internal_max,
                $subject->external_max,
                $subject->internal_pass,
                $subject->external_pass,
                $subject->total_pass,
                $subject->credits,
            );
            $prevAttempt = isset($priorBySubject[$subject->id]) ? $priorBySubject[$subject->id]['attempt_no'] : 0;

            $merged[$subject->id] = [
                'subject_id' => $subject->id,
                ...$outcome,
                'attempt_no' => $prevAttempt + 1,
            ];
        }

        $result = $existing ?? new Result([
            'student_id' => $studentId,
            'exam_id' => $exam->id,
            'semester_id' => $exam->semester_id,
            'verification_id' => (string) Str::ulid(),
        ]);

        return $this->writeResult($result, $merged, $calculator, $atktLimit, revised: false);
    }

    /**
     * @return array<int, SubjectRow>
     */
    private function rowsFromResult(Result $result): array
    {
        $rows = [];

        foreach ($result->subjects as $subject) {
            $rows[$subject->subject_id] = [
                'subject_id' => $subject->subject_id,
                'internal' => $subject->internal,
                'external' => $subject->external,
                'total' => $subject->total,
                'total_hundredths' => GradeCalculator::toHundredths($subject->total),
                'max_total' => $subject->max_total,
                'is_pass' => $subject->is_pass,
                'is_absent' => $subject->is_absent,
                'grade' => $subject->grade,
                'grade_point' => $subject->grade_point,
                'grade_point_hundredths' => GradeCalculator::toHundredths($subject->grade_point),
                'credits' => $subject->credits,
                'credits_earned' => $subject->credits_earned,
                'attempt_no' => $subject->attempt_no,
            ];
        }

        return $rows;
    }

    /**
     * Save totals, SGPA and status for $rows and replace the result's subject rows.
     * A withheld result stays withheld.
     *
     * @param  array<int, SubjectRow>  $rowsBySubject
     */
    private function writeResult(Result $result, array $rowsBySubject, GradeCalculator $calculator, int $atktLimit, bool $revised): Result
    {
        ksort($rowsBySubject);
        $rows = array_values($rowsBySubject);

        $totalMarksH = 0;
        $maxMarks = 0;
        $backlogCount = 0;

        foreach ($rows as $row) {
            $totalMarksH += $row['total_hundredths'];
            $maxMarks += $row['max_total'];

            if (! $row['is_pass']) {
                $backlogCount++;
            }
        }

        $status = $result->exists && $result->result_status === ResultStatus::Withheld
            ? ResultStatus::Withheld
            : $calculator->resultStatus($rows, $atktLimit);

        $result->forceFill([
            'total_marks' => GradeCalculator::formatHundredths($totalMarksH),
            'max_marks' => $maxMarks,
            'percentage' => $calculator->percentage($totalMarksH, $maxMarks),
            'sgpa' => $calculator->sgpa($rows),
            'result_status' => $status,
            'backlog_count' => $backlogCount,
            ...($revised ? ['revised_at' => now()] : ['computed_at' => now()]),
        ])->save();

        ResultSubject::query()->where('result_id', $result->id)->delete();

        foreach ($rows as $row) {
            ResultSubject::query()->create([
                'result_id' => $result->id,
                'subject_id' => $row['subject_id'],
                'internal' => $row['internal'],
                'external' => $row['external'],
                'total' => $row['total'],
                'max_total' => $row['max_total'],
                'grade' => $row['grade'],
                'grade_point' => $row['grade_point'],
                'credits' => $row['credits'],
                'credits_earned' => $row['credits_earned'],
                'is_pass' => $row['is_pass'],
                'is_absent' => $row['is_absent'],
                'attempt_no' => $row['attempt_no'],
            ]);
        }

        $result->unsetRelation('subjects');

        return $result;
    }
}
