<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Enums\ExamStatus;
use App\Enums\ExamType;
use App\Enums\StudentStatus;
use App\Exceptions\Domain\ExamException;
use App\Models\AcademicYear;
use App\Models\Exam;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Exam lifecycle (Module 10): create/edit while Draft, forward-only status
 * transitions, delete while empty Draft, and helper to locate failed subjects
 * for Supplementary exams.
 */
final class ExamService
{
    /**
     * @param  array<string, mixed>  $data  academic_year_id, semester_id, name, type, start_date, end_date
     *
     * @throws ExamException
     */
    public function save(?Exam $exam, array $data, User $actor): Exam
    {
        if ($exam !== null && $exam->status !== ExamStatus::Draft) {
            throw new ExamException('Only draft exams can be edited.');
        }

        $year = AcademicYear::query()->findOrFail((int) $data['academic_year_id']);
        $semester = Semester::query()->with('course')->findOrFail((int) $data['semester_id']);
        $type = $data['type'] instanceof ExamType ? $data['type'] : ExamType::from((string) $data['type']);
        $start = Carbon::parse((string) $data['start_date'])->startOfDay();
        $end = Carbon::parse((string) $data['end_date'])->startOfDay();

        if ($exam === null) {
            if (! $year->is_active) {
                throw new ExamException('Selected academic year is inactive.');
            }

            if (! $semester->is_active || ! $semester->course->is_active) {
                throw new ExamException('Selected semester or course is inactive.');
            }
        }

        if ($end->lt($start)) {
            throw new ExamException('End date cannot be before the start date.');
        }

        if ($start->lt($year->start_date) || $end->gt($year->end_date)) {
            throw new ExamException(sprintf(
                'Exam dates must fall inside academic year %s (%s to %s).',
                $year->name, $year->start_date->format('d-m-Y'), $year->end_date->format('d-m-Y'),
            ));
        }

        if ($exam !== null && $exam->schedules()->exists() && (
            $exam->academic_year_id !== $year->id
            || $exam->semester_id !== $semester->id
            || $exam->type !== $type
        )) {
            throw new ExamException('Remove all scheduled papers before changing the year, semester, or exam type.');
        }

        return DB::transaction(function () use ($exam, $year, $semester, $data, $type, $start, $end, $actor): Exam {
            $model = $exam ?? new Exam(['status' => ExamStatus::Draft, 'created_by' => $actor->id]);
            $model->fill([
                'academic_year_id' => $year->id,
                'semester_id' => $semester->id,
                'name' => trim((string) $data['name']),
                'type' => $type,
                'start_date' => $start->toDateString(),
                'end_date' => $end->toDateString(),
            ]);
            $model->save();

            return $model;
        });
    }

    /**
     * @throws ExamException
     */
    public function delete(Exam $exam): void
    {
        DB::transaction(function () use ($exam): void {
            /** @var Exam $locked */
            $locked = Exam::query()->whereKey($exam->id)->lockForUpdate()->firstOrFail();

            if ($locked->status !== ExamStatus::Draft) {
                throw new ExamException('Only draft exams can be deleted.');
            }

            if ($locked->schedules()->exists()) {
                throw new ExamException('Delete all scheduled papers before deleting this exam.');
            }

            if ($locked->hallTickets()->exists()) {
                throw new ExamException('Cannot delete an exam that already has hall tickets.');
            }

            $locked->delete();
        });
    }

    /**
     * Forward-only transitions: Draft → Scheduled → MarksEntry → Verification.
     * Verification → Published is allowed only through PublishResultsAction.
     *
     * @throws ExamException
     */
    public function transition(Exam $exam, ExamStatus $target, User $actor): Exam
    {
        if ($target === ExamStatus::Published) {
            throw new ExamException('Exams can only move to Published by publishing results.');
        }

        return DB::transaction(function () use ($exam, $target, $actor): Exam {
            /** @var Exam $locked */
            $locked = Exam::query()->whereKey($exam->id)->lockForUpdate()->firstOrFail();
            $from = $locked->status;

            if (! $from->canTransitionTo($target)) {
                throw new ExamException(sprintf(
                    'Exam cannot transition from %s to %s.',
                    $from->label(),
                    $target->label(),
                ));
            }

            if ($target === ExamStatus::Scheduled && ! $locked->schedules()->exists()) {
                throw new ExamException('Add at least one subject to the schedule before marking the exam as Scheduled.');
            }

            $locked->forceFill(['status' => $target])->save();

            if ($target === ExamStatus::MarksEntry) {
                app(MarksService::class)->openSheetsForExam($locked);
            }

            activity('audit')->performedOn($locked)->causedBy($actor)->event('status_changed')
                ->withProperties(['from' => $from->value, 'to' => $target->value])
                ->log('Exam moved from '.$from->label().' to '.$target->label());

            return $exam->refresh();
        });
    }

    /**
     * Subject IDs of a semester where at least one student's latest published
     * result attempt is still a failure.
     *
     * @return list<int>
     */
    public function failedSubjectIds(int $semesterId): array
    {
        return array_values(array_unique(array_map(
            fn (array $row): int => $row['subject_id'],
            $this->latestFailures($semesterId, null),
        )));
    }

    /**
     * Student IDs (not dropped) whose latest published result attempt in any of
     * $subjectIds for $semesterId is still a failure.
     *
     * @param  list<int>  $subjectIds
     * @return list<int>
     */
    public function studentsWithFailedSubjects(int $semesterId, array $subjectIds): array
    {
        return array_keys($this->supplementaryCandidates($semesterId, $subjectIds));
    }

    /**
     * Who sits a supplementary exam: every student (not dropped) whose latest
     * published attempt in one of $subjectIds is a failure, with the division of
     * their latest enrollment in that semester. Enrollment status and academic
     * year are ignored on purpose: an ATKT student has usually been promoted
     * (enrollment "promoted"), and the exam may be held in a later year.
     *
     * @param  list<int>  $subjectIds
     * @return array<int, array{division_id: int, subject_ids: list<int>}> keyed by student id
     */
    public function supplementaryCandidates(int $semesterId, array $subjectIds): array
    {
        if ($subjectIds === []) {
            return [];
        }

        /** @var array<int, list<int>> $subjectsByStudent */
        $subjectsByStudent = [];

        foreach ($this->latestFailures($semesterId, $subjectIds) as $row) {
            $subjectsByStudent[$row['student_id']][] = $row['subject_id'];
        }

        if ($subjectsByStudent === []) {
            return [];
        }

        $eligible = Student::query()
            ->whereIn('id', array_keys($subjectsByStudent))
            ->where('status', '!=', StudentStatus::Dropped->value)
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($eligible === []) {
            return [];
        }

        // Ordered oldest → newest, so the latest enrollment of the semester wins.
        $divisions = [];
        $enrollments = DB::table('student_enrollments as se')
            ->join('academic_years as ay', 'ay.id', '=', 'se.academic_year_id')
            ->whereIn('se.student_id', $eligible)
            ->where('se.semester_id', $semesterId)
            ->orderBy('ay.start_date')
            ->orderBy('se.id')
            ->get(['se.student_id', 'se.division_id']);

        foreach ($enrollments as $enrollment) {
            $divisions[(int) $enrollment->student_id] = (int) $enrollment->division_id;
        }

        $candidates = [];

        foreach ($eligible as $studentId) {
            if (! isset($divisions[$studentId])) {
                continue;
            }

            $subjects = array_values(array_unique($subjectsByStudent[$studentId]));
            sort($subjects);
            $candidates[$studentId] = ['division_id' => $divisions[$studentId], 'subject_ids' => $subjects];
        }

        ksort($candidates);

        return $candidates;
    }

    /**
     * (student, subject) pairs whose latest published attempt in the semester failed.
     *
     * @param  list<int>|null  $subjectIds
     * @return list<array{student_id: int, subject_id: int}>
     */
    private function latestFailures(int $semesterId, ?array $subjectIds): array
    {
        if (! Schema::hasTable('result_subjects') || ! Schema::hasTable('results')) {
            return [];
        }

        return DB::table('result_subjects as rs')
            ->join('results as r', 'r.id', '=', 'rs.result_id')
            ->where('r.semester_id', $semesterId)
            ->when($subjectIds !== null, fn ($q) => $q->whereIn('rs.subject_id', $subjectIds))
            ->whereNotNull('r.published_at')
            ->where('rs.is_pass', false)
            ->whereNotExists(function ($q): void {
                $q->selectRaw('1')
                    ->from('result_subjects as rs2')
                    ->join('results as r2', 'r2.id', '=', 'rs2.result_id')
                    ->whereColumn('r2.student_id', 'r.student_id')
                    ->whereColumn('rs2.subject_id', 'rs.subject_id')
                    ->whereNotNull('r2.published_at')
                    ->where(function ($w): void {
                        $w->whereColumn('r2.published_at', '>', 'r.published_at')
                            ->orWhere(function ($tie): void {
                                $tie->whereColumn('r2.published_at', '=', 'r.published_at')
                                    ->whereColumn('r2.id', '>', 'r.id');
                            });
                    });
            })
            ->distinct()
            ->get(['r.student_id', 'rs.subject_id'])
            ->map(fn (object $row): array => ['student_id' => (int) $row->student_id, 'subject_id' => (int) $row->subject_id])
            ->values()
            ->all();
    }
}
