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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Computes results and subject outcomes for an External or Supplementary exam
 * (Module 11, §4.4). Idempotent and re-runnable until published.
 */
final class ComputeResultsAction
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * Compute results for all students (or a chunk of student IDs) of $exam.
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

        $marksQuery = Mark::query()
            ->with('subject')
            ->where('exam_id', $exam->id)
            ->when($onlyStudentIds !== null, fn ($q) => $q->whereIn('student_id', $onlyStudentIds))
            ->orderBy('student_id')
            ->orderBy('subject_id');

        /** @var Collection<int, Collection<int, Mark>> $byStudent */
        $byStudent = $marksQuery->get()->groupBy('student_id');
        $count = 0;

        foreach ($byStudent as $studentId => $studentMarks) {
            DB::transaction(function () use ($exam, $studentId, $studentMarks, $calculator, $atktLimit): void {
                $this->computeStudent($exam, (int) $studentId, $studentMarks, $calculator, $atktLimit, allowPublishedRecompute: false);
            });
            $count++;
        }

        return $count;
    }

    /**
     * Recompute a single student's already-published result after revaluation (§5.1).
     */
    public function recomputeSinglePublished(Exam $exam, int $studentId): Result
    {
        $calculator = GradeCalculator::fromScale();
        $atktLimit = $this->settings->int('exams.atkt_limit', 2);

        $studentMarks = Mark::query()
            ->with('subject')
            ->where('exam_id', $exam->id)
            ->where('student_id', $studentId)
            ->orderBy('subject_id')
            ->get();

        return DB::transaction(fn (): Result => $this->computeStudent(
            $exam,
            $studentId,
            $studentMarks,
            $calculator,
            $atktLimit,
            allowPublishedRecompute: true,
        ));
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
        bool $allowPublishedRecompute,
    ): Result {
        /** @var Result|null $existing */
        $existing = Result::query()
            ->where('student_id', $studentId)
            ->where('semester_id', $exam->semester_id)
            ->where('exam_id', $exam->id)
            ->lockForUpdate()
            ->first();

        if (! $allowPublishedRecompute && $existing?->published_at !== null) {
            throw new ResultAlreadyPublishedException('Results for this exam are already published.');
        }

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
                foreach ($priorResult->subjects as $priorSubject) {
                    $priorBySubject[$priorSubject->subject_id] = $priorSubject;
                }
            }
        }

        /** @var array<int, array{subject_id: int, internal: string|null, external: string|null, total: string, total_hundredths: int, max_total: int, is_pass: bool, is_absent: bool, grade: string, grade_point: string, grade_point_hundredths: int, credits: int, credits_earned: int, attempt_no: int}> $merged */
        $merged = [];

        foreach ($priorBySubject as $subjectId => $prior) {
            $merged[$subjectId] = [
                'subject_id' => $subjectId,
                'internal' => $prior->internal,
                'external' => $prior->external,
                'total' => $prior->total,
                'total_hundredths' => GradeCalculator::toHundredths($prior->total),
                'max_total' => $prior->max_total,
                'is_pass' => $prior->is_pass,
                'is_absent' => $prior->is_absent,
                'grade' => $prior->grade,
                'grade_point' => $prior->grade_point,
                'grade_point_hundredths' => GradeCalculator::toHundredths($prior->grade_point),
                'credits' => $prior->credits,
                'credits_earned' => $prior->credits_earned,
                'attempt_no' => $prior->attempt_no,
            ];
        }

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
            $prevAttempt = isset($priorBySubject[$subject->id]) ? $priorBySubject[$subject->id]->attempt_no : 0;

            $merged[$subject->id] = [
                'subject_id' => $subject->id,
                ...$outcome,
                'attempt_no' => $prevAttempt > 0 ? $prevAttempt + 1 : 1,
            ];
        }

        ksort($merged);
        $rows = array_values($merged);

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

        $percentage = $calculator->percentage($totalMarksH, $maxMarks);
        $sgpa = $calculator->sgpa($rows);
        $computedStatus = $calculator->resultStatus($rows, $atktLimit);

        if ($existing?->result_status === ResultStatus::Withheld) {
            $computedStatus = ResultStatus::Withheld;
        }

        $attributes = [
            'total_marks' => GradeCalculator::formatHundredths($totalMarksH),
            'max_marks' => $maxMarks,
            'percentage' => $percentage,
            'sgpa' => $sgpa,
            'result_status' => $computedStatus,
            'backlog_count' => $backlogCount,
            'computed_at' => $allowPublishedRecompute && $existing !== null ? $existing->computed_at : now(),
        ];

        if ($allowPublishedRecompute) {
            $attributes['revised_at'] = now();
        }

        if ($existing === null) {
            $result = Result::query()->create([
                'student_id' => $studentId,
                'exam_id' => $exam->id,
                'semester_id' => $exam->semester_id,
                'verification_id' => (string) Str::ulid(),
                ...$attributes,
            ]);
        } else {
            $existing->forceFill($attributes)->save();
            $result = $existing;
            ResultSubject::query()->where('result_id', $result->id)->delete();
        }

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

        return $result;
    }
}
