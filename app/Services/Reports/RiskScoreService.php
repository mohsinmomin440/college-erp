<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\RiskLevel;
use App\Services\Core\SettingsService;

/**
 * Pure, deterministic student at-risk score calculator (Phase 6D §6.3):
 * - Attendance < min_percent (75 default): +weight (40 default); null (0 sessions held) => +0
 * - Failed subjects >= 1 in published results: +weight (30 default)
 * - Fee overdue > 30 days (strictly > 30): +weight (20 default)
 * - Pending overdue assignments >= 2: +weight (10 default)
 * Capped at 100. High >= 50, Medium >= 30, Low < 30 (configurable in Settings).
 */
final readonly class RiskScoreService
{
    public function __construct(
        public int $attendanceMinPercent = 75,
        public int $attendanceWeight = 40,
        public int $failedSubjectWeight = 30,
        public int $feeOverdueWeight = 20,
        public int $pendingAssignmentsWeight = 10,
        public int $highThreshold = 50,
        public int $mediumThreshold = 30,
    ) {}

    public static function fromSettings(?SettingsService $settings = null): self
    {
        $s = $settings ?? app(SettingsService::class);

        return new self(
            attendanceMinPercent: $s->int('attendance.min_percent', (int) config('erp.attendance.min_percent', 75)),
            attendanceWeight: $s->int('risk.attendance', (int) config('erp.risk.attendance', 40)),
            failedSubjectWeight: $s->int('risk.failed_subject', (int) config('erp.risk.failed_subject', 30)),
            feeOverdueWeight: $s->int('risk.fee_overdue', (int) config('erp.risk.fee_overdue', 20)),
            pendingAssignmentsWeight: $s->int('risk.pending_assignments', (int) config('erp.risk.pending_assignments', 10)),
            highThreshold: $s->int('risk.high', (int) config('erp.risk.high', 50)),
            mediumThreshold: $s->int('risk.medium', (int) config('erp.risk.medium', 30)),
        );
    }

    public function calculate(RiskInputs $inputs): RiskResult
    {
        $rawScore = 0;
        $drivers = [];

        if ($inputs->attendancePercent !== null && $inputs->attendancePercent < $this->attendanceMinPercent) {
            $rawScore += $this->attendanceWeight;
            $drivers[] = sprintf('Low attendance (%.1f%% < %d%%)', $inputs->attendancePercent, $this->attendanceMinPercent);
        }

        if ($inputs->failedSubjectsCount > 0) {
            $rawScore += $this->failedSubjectWeight;
            $drivers[] = $inputs->failedSubjectsCount === 1
                ? '1 failed subject'
                : $inputs->failedSubjectsCount.' failed subjects';
        }

        if ($inputs->maxFeeOverdueDays > 30) {
            $rawScore += $this->feeOverdueWeight;
            $drivers[] = 'Fee overdue '.$inputs->maxFeeOverdueDays.'d';
        }

        if ($inputs->pendingAssignmentsCount >= 2) {
            $rawScore += $this->pendingAssignmentsWeight;
            $drivers[] = $inputs->pendingAssignmentsCount.' pending assignments';
        }

        $score = min(100, max(0, $rawScore));

        $level = match (true) {
            $score >= $this->highThreshold => RiskLevel::High,
            $score >= $this->mediumThreshold => RiskLevel::Medium,
            default => RiskLevel::Low,
        };

        return new RiskResult($score, $level, $drivers);
    }
}
