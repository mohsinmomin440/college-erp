<?php

declare(strict_types=1);

namespace App\Services\Exams;

use App\Models\CgpaSnapshot;
use App\Models\Exam;
use App\Models\Result;
use App\Models\Semester;

/**
 * Maintains cgpa_snapshots (Phase 5B §4.5 & §5.1).
 * Only published effective results (latest published result per semester) are
 * included in CGPA. Unique per (student_id, semester_id) — updated, not duplicated.
 */
final class CgpaSnapshotService
{
    /**
     * Recompute and upsert CGPA snapshots for $student starting from $semester
     * and every later semester of their course that already has a published result.
     */
    public function refreshFromSemester(int $studentId, Semester $fromSemester, Exam $triggerExam): void
    {
        $calculator = GradeCalculator::fromScale();

        // All published results of this student across semesters of this course, newest first per semester.
        $published = Result::query()
            ->with(['semester:id,course_id,number', 'subjects'])
            ->where('student_id', $studentId)
            ->whereNotNull('published_at')
            ->whereHas('semester', fn ($q) => $q->where('course_id', $fromSemester->course_id))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get();

        // Effective result per semester = latest published result for that semester.
        /** @var array<int, Result> $effectiveByNumber semester_number => Result */
        $effectiveByNumber = [];

        foreach ($published as $result) {
            $num = $result->semester->number;

            if (! isset($effectiveByNumber[$num])) {
                $effectiveByNumber[$num] = $result;
            }
        }

        ksort($effectiveByNumber);

        $cumulativeSemesters = [];
        $totalCredits = 0;
        $earnedCredits = 0;

        foreach ($effectiveByNumber as $semNumber => $result) {
            $semRows = [];

            foreach ($result->subjects as $sub) {
                $semRows[] = [
                    'subject_id' => $sub->subject_id,
                    'credits' => $sub->credits,
                    'grade_point_hundredths' => GradeCalculator::toHundredths((string) $sub->grade_point),
                    'attempt_no' => $sub->attempt_no,
                ];
                $totalCredits += $sub->credits;
                $earnedCredits += $sub->credits_earned;
            }

            $cumulativeSemesters[] = $semRows;

            if ($semNumber < $fromSemester->number) {
                continue;
            }

            $cgpa = $calculator->cgpa($cumulativeSemesters);

            CgpaSnapshot::query()->updateOrCreate(
                ['student_id' => $studentId, 'semester_id' => $result->semester_id],
                [
                    'exam_id' => $triggerExam->id,
                    'cgpa' => $cgpa,
                    'total_credits' => $totalCredits,
                    'earned_credits' => $earnedCredits,
                ],
            );
        }
    }
}
