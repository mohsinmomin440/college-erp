<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\EnrollmentStatus;
use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Exceptions\Domain\ExamException;
use App\Models\Exam;
use App\Models\ExamSchedule;
use App\Models\Room;
use App\Models\StudentEnrollment;
use App\Models\Subject;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Exam schedule management and 4-rule clash validation (Phase 5A §3.2):
 * 1. Same exam overlap on same date.
 * 2. Same semester & academic year overlap on same date across exams.
 * 3. Same room overlap on same date across any exam.
 * 4. Room capacity >= enrolled student count for that semester & year.
 * Touching end/start times are permitted (strict start < other_end && other_start < end).
 */
final class ExamScheduleService
{
    public function __construct(private readonly ExamService $exams) {}

    /**
     * @param  array<string, mixed>  $data  subject_id, date, start_time, end_time, room_id?, max_marks?
     *
     * @throws ExamException
     */
    public function save(Exam $exam, ?ExamSchedule $schedule, array $data): ExamSchedule
    {
        return DB::transaction(function () use ($exam, $schedule, $data): ExamSchedule {
            /** @var Exam $lockedExam */
            $lockedExam = Exam::query()->whereKey($exam->id)->lockForUpdate()->firstOrFail();

            if ($lockedExam->status !== ExamStatus::Draft) {
                throw new ExamException('The schedule is locked once the exam has moved past Draft.');
            }

            $subject = Subject::query()->findOrFail((int) $data['subject_id']);

            if ($subject->semester_id !== $lockedExam->semester_id) {
                throw new ExamException($subject->label().' does not belong to this exam’s semester.');
            }

            if ($schedule?->subject_id !== $subject->id && ! $subject->is_active) {
                throw new ExamException($subject->label().' is inactive.');
            }

            if ($lockedExam->type === ExamType::Supplementary) {
                $failedIds = $this->exams->failedSubjectIds($lockedExam->semester_id);

                if (! in_array($subject->id, $failedIds, true)) {
                    throw new ExamException($subject->label().' has no pending failures and cannot be added to a supplementary exam.');
                }
            }

            $duplicateExists = ExamSchedule::query()
                ->where('exam_id', $lockedExam->id)
                ->where('subject_id', $subject->id)
                ->when($schedule !== null, fn ($q) => $q->whereKeyNot($schedule->id))
                ->exists();

            if ($duplicateExists) {
                throw new ExamException($subject->label().' is already scheduled in this exam.');
            }

            $date = Carbon::parse((string) $data['date'])->startOfDay();

            if ($date->lt($lockedExam->start_date) || $date->gt($lockedExam->end_date)) {
                throw new ExamException(sprintf(
                    'Exam paper date must be between %s and %s.',
                    $lockedExam->start_date->format('d-m-Y'),
                    $lockedExam->end_date->format('d-m-Y'),
                ));
            }

            $startTime = $this->normalizeTime((string) $data['start_time']);
            $endTime = $this->normalizeTime((string) $data['end_time']);

            if ($startTime >= $endTime) {
                throw new ExamException('Start time must be earlier than end time.');
            }

            $roomId = ($data['room_id'] ?? null) !== null && $data['room_id'] !== '' ? (int) $data['room_id'] : null;
            $room = $roomId !== null ? Room::query()->findOrFail($roomId) : null;

            if ($room !== null && $schedule?->room_id !== $room->id && ! $room->is_active) {
                throw new ExamException('Selected room '.$room->name.' is inactive.');
            }

            $defaultMax = $lockedExam->type->producesResult() ? $subject->external_max : $subject->internal_max;
            $maxMarks = ($data['max_marks'] ?? null) !== null && $data['max_marks'] !== ''
                ? (int) $data['max_marks']
                : $defaultMax;

            if ($maxMarks <= 0) {
                throw new ExamException('Maximum marks must be greater than zero.');
            }

            $this->assertNoClashes($lockedExam, $subject, $schedule?->id, $date, $startTime, $endTime, $room);

            $row = $schedule ?? new ExamSchedule(['exam_id' => $lockedExam->id]);
            $row->fill([
                'subject_id' => $subject->id,
                'date' => $date->toDateString(),
                'start_time' => $startTime,
                'end_time' => $endTime,
                'room_id' => $room?->id,
                'max_marks' => $maxMarks,
            ]);
            $row->save();

            return $row;
        });
    }

    /**
     * @throws ExamException
     */
    public function delete(ExamSchedule $schedule): void
    {
        DB::transaction(function () use ($schedule): void {
            /** @var Exam $exam */
            $exam = Exam::query()->whereKey($schedule->exam_id)->lockForUpdate()->firstOrFail();

            if ($exam->status !== ExamStatus::Draft) {
                throw new ExamException('The schedule is locked once the exam has moved past Draft.');
            }

            $schedule->delete();
        });
    }

    private function assertNoClashes(
        Exam $exam,
        Subject $subject,
        ?int $ignoreScheduleId,
        Carbon $date,
        string $startTime,
        string $endTime,
        ?Room $room,
    ): void {
        // Lock all scheduled papers on this date so concurrent writes serialize cleanly.
        $sameDate = ExamSchedule::query()
            ->with(['exam:id,academic_year_id,semester_id,name', 'subject:id,code,name', 'room:id,name'])
            ->where('date', $date->toDateString())
            ->when($ignoreScheduleId !== null, fn ($q) => $q->whereKeyNot($ignoreScheduleId))
            ->lockForUpdate()
            ->get();

        foreach ($sameDate as $other) {
            if (! $this->overlaps($startTime, $endTime, $other->start_time, $other->end_time)) {
                continue;
            }

            // Rule 1: two papers of the same exam cannot overlap.
            if ($other->exam_id === $exam->id) {
                throw new ExamException(sprintf(
                    'Time clash with %s (%s) in this same exam.',
                    $other->subject->label(),
                    $other->timeWindow(),
                ));
            }

            // Rule 2: two papers of any exam of the same semester and academic year cannot overlap.
            if ($other->exam->academic_year_id === $exam->academic_year_id
                && $other->exam->semester_id === $exam->semester_id) {
                throw new ExamException(sprintf(
                    'Time clash with %s in exam "%s" (%s) for the same semester and year.',
                    $other->subject->label(),
                    $other->exam->name,
                    $other->timeWindow(),
                ));
            }

            // Rule 3: same room booked at overlapping time by any exam.
            if ($room !== null && $other->room_id === $room->id) {
                throw new ExamException(sprintf(
                    'Room %s is already booked for %s (%s) in "%s".',
                    $room->name,
                    $other->subject->label(),
                    $other->timeWindow(),
                    $other->exam->name,
                ));
            }
        }

        // Rule 4: room capacity must accommodate the students sitting this paper:
        // the semester's enrolled students, or for a supplementary exam only those
        // who failed this subject.
        if ($room !== null) {
            $enrolled = $exam->type === ExamType::Supplementary
                ? count($this->exams->studentsWithFailedSubjects($exam->semester_id, [$subject->id]))
                : StudentEnrollment::query()
                    ->where('academic_year_id', $exam->academic_year_id)
                    ->where('semester_id', $exam->semester_id)
                    ->whereIn('status', [EnrollmentStatus::Active, EnrollmentStatus::Detained])
                    ->whereHas('student')
                    ->count();

            if ($enrolled > $room->capacity) {
                throw new ExamException(sprintf(
                    'Room %s capacity (%d) is smaller than the %d enrolled student(s) for this semester.',
                    $room->name,
                    $room->capacity,
                    $enrolled,
                ));
            }
        }
    }

    private function overlaps(string $startA, string $endA, string $startB, string $endB): bool
    {
        return $startA < $endB && $startB < $endA;
    }

    private function normalizeTime(string $time): string
    {
        $trimmed = trim($time);

        if (preg_match('/^\d{2}:\d{2}$/', $trimmed) === 1) {
            return $trimmed.':00';
        }

        return Carbon::parse($trimmed)->format('H:i:s');
    }
}
