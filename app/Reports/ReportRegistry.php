<?php

declare(strict_types=1);

namespace App\Reports;

use App\Exceptions\Domain\ReportException;
use App\Models\User;
use App\Reports\Classes\AdmissionCategoryWiseReport;
use App\Reports\Classes\AdmissionFunnelReport;
use App\Reports\Classes\AtRiskStudentsReport;
use App\Reports\Classes\AttendanceComplianceReport;
use App\Reports\Classes\AttendanceMonthWiseReport;
use App\Reports\Classes\AttendanceShortageReport;
use App\Reports\Classes\AttendanceSubjectWiseReport;
use App\Reports\Classes\ExamCgpaDistributionReport;
use App\Reports\Classes\ExamRankListReport;
use App\Reports\Classes\ExamSubjectAnalysisReport;
use App\Reports\Classes\FeeCollectionReport;
use App\Reports\Classes\FeeDefaultersReport;
use App\Reports\Classes\FeeForecastReport;
use App\Reports\Classes\FeeHeadWiseReport;
use App\Reports\Classes\FeeReconciliationReport;
use App\Reports\Contracts\Report;

/**
 * Central catalog of all unified Reports Hub classes (Phase 6D §6.1).
 */
final class ReportRegistry
{
    /** @var list<class-string<Report>> */
    private const REPORT_CLASSES = [
        AttendanceSubjectWiseReport::class,
        AttendanceMonthWiseReport::class,
        AttendanceShortageReport::class,
        AttendanceComplianceReport::class,
        FeeCollectionReport::class,
        FeeDefaultersReport::class,
        FeeHeadWiseReport::class,
        FeeForecastReport::class,
        FeeReconciliationReport::class,
        ExamRankListReport::class,
        ExamSubjectAnalysisReport::class,
        ExamCgpaDistributionReport::class,
        AdmissionFunnelReport::class,
        AdmissionCategoryWiseReport::class,
        AtRiskStudentsReport::class,
    ];

    /** @return list<Report> */
    public function all(): array
    {
        return array_map(static fn (string $class): Report => app($class), self::REPORT_CLASSES);
    }

    /** @return list<Report> */
    public function forUser(User $user): array
    {
        if (! $user->can('reports.view')) {
            return [];
        }

        return array_values(array_filter(
            $this->all(),
            static fn (Report $report): bool => $report->allowedFor($user),
        ));
    }

    public function find(string $key): ?Report
    {
        foreach ($this->all() as $report) {
            if ($report->key() === $key) {
                return $report;
            }
        }

        return null;
    }

    /**
     * @throws ReportException
     */
    public function findOrFail(string $key): Report
    {
        $report = $this->find($key);

        if ($report === null) {
            throw new ReportException("Unknown report [{$key}].");
        }

        return $report;
    }
}
