<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Actions\Exams\ComputeResultsAction;
use App\Enums\RevaluationStatus;
use App\Exceptions\Domain\ExamException;
use App\Models\Mark;
use App\Models\MarkRevision;
use App\Models\Result;
use App\Models\RevaluationRequest;
use App\Models\User;
use App\Notifications\RevaluationDecidedNotification;
use App\Services\Core\SettingsService;
use Illuminate\Support\Facades\DB;

/**
 * Revaluation workflow (Module 11, §5.1):
 * Student/parent requests within exams.revaluation_window_days of published_at
 * (no fee in Phase 5); HOD/Admin rejects or completes with new external marks,
 * writing mark_revisions and recomputing only that student's result and CGPA.
 */
final class RevaluationService
{
    public function __construct(
        private readonly SettingsService $settings,
        private readonly MarksService $marks,
        private readonly ComputeResultsAction $compute,
        private readonly CgpaSnapshotService $cgpa,
    ) {}

    /**
     * @throws ExamException
     */
    public function request(Result $result, int $subjectId, string $reason, User $actor): RevaluationRequest
    {
        $trimmed = trim($reason);

        if (mb_strlen($trimmed) < 3) {
            throw new ExamException('Provide a reason (at least 3 characters) for revaluation.');
        }

        $result->loadMissing(['exam', 'subjects']);

        if (! $result->isPublishedAndVisible()) {
            throw new ExamException('Revaluation can only be requested for published, non-withheld results.');
        }

        if (! $result->exam->type->producesResult()) {
            throw new ExamException('Revaluation is only available for External and Supplementary exams.');
        }

        $windowDays = $this->settings->int('exams.revaluation_window_days', 15);
        $deadline = $result->published_at->copy()->addDays($windowDays);

        if (now()->gt($deadline)) {
            throw new ExamException("The {$windowDays}-day revaluation window for this exam has closed.");
        }

        if (! $result->subjects->contains('subject_id', $subjectId)) {
            throw new ExamException('Selected subject is not part of this result.');
        }

        $mark = Mark::query()
            ->where('exam_id', $result->exam_id)
            ->where('subject_id', $subjectId)
            ->where('student_id', $result->student_id)
            ->first();

        if ($mark === null) {
            throw new ExamException('This subject was not examined in this exam sitting and cannot be revalued here.');
        }

        if ($mark->is_absent) {
            throw new ExamException('Revaluation is not available for a paper the student was absent in.');
        }

        $exists = RevaluationRequest::query()
            ->where('student_id', $result->student_id)
            ->where('exam_id', $result->exam_id)
            ->where('subject_id', $subjectId)
            ->exists();

        if ($exists) {
            throw new ExamException('A revaluation request has already been submitted for this subject.');
        }

        $revaluation = DB::transaction(fn (): RevaluationRequest => RevaluationRequest::query()->create([
            'student_id' => $result->student_id,
            'exam_id' => $result->exam_id,
            'subject_id' => $subjectId,
            'result_id' => $result->id,
            'fee_payment_id' => null, // No revaluation fee in Phase 5
            'reason' => $trimmed,
            'status' => RevaluationStatus::Requested,
            'old_external' => $mark->external_marks,
        ]));

        activity('audit')->performedOn($revaluation)->causedBy($actor)->event('requested')
            ->withProperties(['subject_id' => $subjectId, 'reason' => $trimmed])
            ->log('Revaluation requested');

        return $revaluation;
    }

    /**
     * @throws ExamException
     */
    public function reject(RevaluationRequest $request, string $remarks, User $actor): RevaluationRequest
    {
        $trimmed = trim($remarks);

        if (mb_strlen($trimmed) < 3) {
            throw new ExamException('Provide remarks (at least 3 characters) when rejecting a revaluation request.');
        }

        $updated = DB::transaction(function () use ($request, $trimmed, $actor): RevaluationRequest {
            /** @var RevaluationRequest $locked */
            $locked = RevaluationRequest::query()->whereKey($request->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== RevaluationStatus::Requested) {
                throw new ExamException('This revaluation request has already been decided.');
            }

            $locked->forceFill([
                'status' => RevaluationStatus::Rejected,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'remarks' => $trimmed,
            ])->save();

            activity('audit')->performedOn($locked)->causedBy($actor)->event('rejected')
                ->withProperties(['remarks' => $trimmed])
                ->log('Revaluation rejected');

            return $locked;
        });

        $this->notifyStudent($updated);

        return $request->refresh();
    }

    /**
     * Complete revaluation with new external marks. If marks are unchanged,
     * marks as Completed with "No change" and leaves results/marks untouched.
     *
     * @throws ExamException
     */
    public function complete(RevaluationRequest $request, int|string $newExternal, string $reason, User $actor): RevaluationRequest
    {
        $trimmed = trim($reason);

        if (mb_strlen($trimmed) < 3) {
            throw new ExamException('Provide remarks/reason (at least 3 characters) when completing revaluation.');
        }

        $updated = DB::transaction(function () use ($request, $newExternal, $trimmed, $actor): RevaluationRequest {
            /** @var RevaluationRequest $locked */
            $locked = RevaluationRequest::query()
                ->with(['exam.semester', 'subject'])
                ->whereKey($request->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->status !== RevaluationStatus::Requested) {
                throw new ExamException('This revaluation request has already been decided.');
            }

            /** @var Mark $mark */
            $mark = Mark::query()
                ->where('exam_id', $locked->exam_id)
                ->where('subject_id', $locked->subject_id)
                ->where('student_id', $locked->student_id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($mark->is_absent) {
                throw new ExamException('Revaluation is not available for a paper the student was absent in.');
            }

            [, $validatedExternal] = $this->marks->validateValues(
                $mark->internal_marks,
                $newExternal,
                false,
                $locked->subject->internal_max,
                $locked->subject->external_max,
            );

            if ($validatedExternal === null) {
                throw new ExamException('Enter the new external marks.');
            }

            $oldExternal = $mark->external_marks;
            $oldH = GradeCalculator::tryParseHundredths($oldExternal);
            $newH = GradeCalculator::toHundredths($validatedExternal);
            $unchanged = $oldH === $newH;

            if ($unchanged) {
                $locked->forceFill([
                    'status' => RevaluationStatus::Completed,
                    'decided_by' => $actor->id,
                    'decided_at' => now(),
                    'old_external' => $oldExternal,
                    'new_external' => $validatedExternal,
                    'remarks' => str_contains(mb_strtolower($trimmed), 'no change') ? $trimmed : 'No change — '.$trimmed,
                ])->save();

                activity('audit')->performedOn($locked)->causedBy($actor)->event('completed')
                    ->withProperties(['old_external' => $oldExternal, 'new_external' => $validatedExternal, 'changed' => false])
                    ->log('Revaluation completed with no change in marks');

                return $locked;
            }

            $oldValues = [
                'internal_marks' => $mark->internal_marks,
                'external_marks' => $oldExternal,
                'is_absent' => $mark->is_absent,
            ];

            $mark->forceFill([
                'external_marks' => $validatedExternal,
                'is_absent' => false,
            ])->save();

            MarkRevision::query()->create([
                'mark_id' => $mark->id,
                'old_values' => $oldValues,
                'new_values' => [
                    'internal_marks' => $mark->internal_marks,
                    'external_marks' => $validatedExternal,
                    'is_absent' => false,
                ],
                'reason' => 'Revaluation: '.$trimmed,
                'changed_by' => $actor->id,
            ]);

            $this->compute->recomputeSinglePublished($locked->exam, $locked->student_id, $locked->subject_id);
            $this->cgpa->refreshFromSemester($locked->student_id, $locked->exam->semester, $locked->exam);

            $locked->forceFill([
                'status' => RevaluationStatus::Completed,
                'decided_by' => $actor->id,
                'decided_at' => now(),
                'old_external' => $oldExternal,
                'new_external' => $validatedExternal,
                'remarks' => $trimmed,
            ])->save();

            activity('audit')->performedOn($locked)->causedBy($actor)->event('completed')
                ->withProperties(['old_external' => $oldExternal, 'new_external' => $validatedExternal, 'changed' => true, 'reason' => $trimmed])
                ->log('Revaluation completed and student result updated');

            return $locked;
        });

        $this->notifyStudent($updated);

        return $request->refresh();
    }

    private function notifyStudent(RevaluationRequest $revaluation): void
    {
        $revaluation->loadMissing(['student.user', 'subject:id,code,name', 'exam:id,name']);
        $revaluation->student->user->notify(new RevaluationDecidedNotification($revaluation));
    }
}
