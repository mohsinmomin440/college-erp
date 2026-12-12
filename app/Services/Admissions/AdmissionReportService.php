<?php

declare(strict_types=1);

namespace App\Services\Admissions;

use App\Enums\AdmissionStatus;
use App\Enums\StudentCategory;
use App\Models\Course;
use Illuminate\Support\Facades\DB;

/**
 * Admission funnel and category breakdown reports (Phase 6D §6.1).
 */
final class AdmissionReportService
{
    /**
     * Application counts per stage per course, plus conversion rate (approved / total * 100).
     *
     * @return array{rows: list<array{course_id: int, course_code: string, course_name: string, submitted: int, under_review: int, documents_pending: int, waitlisted: int, approved: int, rejected: int, total: int, conversion_percent: float}>, totals: array{submitted: int, under_review: int, documents_pending: int, waitlisted: int, approved: int, rejected: int, total: int, conversion_percent: float}}
     */
    public function funnel(int $academicYearId, ?int $courseId = null): array
    {
        $raw = DB::table('admissions')
            ->where('academic_year_id', $academicYearId)
            ->when($courseId !== null, fn ($q) => $q->where('course_id', $courseId))
            ->groupBy('course_id', 'status')
            ->selectRaw('course_id, status, COUNT(*) as total')
            ->get();

        /** @var array<int, array<string, int>> $matrix */
        $matrix = [];

        foreach ($raw as $r) {
            $matrix[(int) $r->course_id][(string) $r->status] = (int) $r->total;
        }

        $courses = Course::query()
            ->when($courseId !== null, fn ($q) => $q->whereKey($courseId))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_active']);

        $rows = [];
        $totals = [
            'submitted' => 0,
            'under_review' => 0,
            'documents_pending' => 0,
            'waitlisted' => 0,
            'approved' => 0,
            'rejected' => 0,
            'total' => 0,
            'conversion_percent' => 0.0,
        ];

        foreach ($courses as $course) {
            $counts = $matrix[$course->id] ?? [];
            $submitted = $counts[AdmissionStatus::Submitted->value] ?? 0;
            $underReview = $counts[AdmissionStatus::UnderReview->value] ?? 0;
            $docsPending = $counts[AdmissionStatus::DocumentsPending->value] ?? 0;
            $waitlisted = $counts[AdmissionStatus::Waitlisted->value] ?? 0;
            $approved = $counts[AdmissionStatus::Approved->value] ?? 0;
            $rejected = $counts[AdmissionStatus::Rejected->value] ?? 0;
            $total = $submitted + $underReview + $docsPending + $waitlisted + $approved + $rejected;

            if ($total === 0 && ! $course->is_active && $courseId === null) {
                continue;
            }

            $rows[] = [
                'course_id' => $course->id,
                'course_code' => $course->code,
                'course_name' => $course->name,
                'submitted' => $submitted,
                'under_review' => $underReview,
                'documents_pending' => $docsPending,
                'waitlisted' => $waitlisted,
                'approved' => $approved,
                'rejected' => $rejected,
                'total' => $total,
                'conversion_percent' => $total > 0 ? round(($approved / $total) * 100, 1) : 0.0,
            ];

            $totals['submitted'] += $submitted;
            $totals['under_review'] += $underReview;
            $totals['documents_pending'] += $docsPending;
            $totals['waitlisted'] += $waitlisted;
            $totals['approved'] += $approved;
            $totals['rejected'] += $rejected;
            $totals['total'] += $total;
        }

        $totals['conversion_percent'] = $totals['total'] > 0
            ? round(($totals['approved'] / $totals['total']) * 100, 1)
            : 0.0;

        return ['rows' => $rows, 'totals' => $totals];
    }

    /**
     * Application or approved admission counts per reservation category per course.
     *
     * @return array{rows: list<array{course_id: int, course_code: string, course_name: string, general: int, obc: int, sc: int, st: int, ews: int, total: int}>, totals: array{general: int, obc: int, sc: int, st: int, ews: int, total: int}}
     */
    public function categoryWise(int $academicYearId, ?int $courseId = null, bool $approvedOnly = false): array
    {
        $raw = DB::table('admissions')
            ->where('academic_year_id', $academicYearId)
            ->when($courseId !== null, fn ($q) => $q->where('course_id', $courseId))
            ->when($approvedOnly, fn ($q) => $q->where('status', AdmissionStatus::Approved->value))
            ->groupBy('course_id', 'category')
            ->selectRaw('course_id, category, COUNT(*) as total')
            ->get();

        /** @var array<int, array<string, int>> $matrix */
        $matrix = [];

        foreach ($raw as $r) {
            $matrix[(int) $r->course_id][(string) $r->category] = (int) $r->total;
        }

        $courses = Course::query()
            ->when($courseId !== null, fn ($q) => $q->whereKey($courseId))
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'is_active']);

        $rows = [];
        $totals = ['general' => 0, 'obc' => 0, 'sc' => 0, 'st' => 0, 'ews' => 0, 'total' => 0];

        foreach ($courses as $course) {
            $counts = $matrix[$course->id] ?? [];
            $general = $counts[StudentCategory::General->value] ?? 0;
            $obc = $counts[StudentCategory::Obc->value] ?? 0;
            $sc = $counts[StudentCategory::Sc->value] ?? 0;
            $st = $counts[StudentCategory::St->value] ?? 0;
            $ews = $counts[StudentCategory::Ews->value] ?? 0;
            $total = $general + $obc + $sc + $st + $ews;

            $rows[] = [
                'course_id' => $course->id,
                'course_code' => $course->code,
                'course_name' => $course->name,
                'general' => $general,
                'obc' => $obc,
                'sc' => $sc,
                'st' => $st,
                'ews' => $ews,
                'total' => $total,
            ];

            $totals['general'] += $general;
            $totals['obc'] += $obc;
            $totals['sc'] += $sc;
            $totals['st'] += $st;
            $totals['ews'] += $ews;
            $totals['total'] += $total;
        }

        return ['rows' => $rows, 'totals' => $totals];
    }
}
