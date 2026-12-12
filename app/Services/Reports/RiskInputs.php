<?php

declare(strict_types=1);

namespace App\Services\Reports;

/** Normalized student risk inputs fed into pure RiskScoreService (Phase 6D §6.3). */
final readonly class RiskInputs
{
    public function __construct(
        public ?float $attendancePercent,
        public int $failedSubjectsCount,
        public int $maxFeeOverdueDays,
        public int $pendingAssignmentsCount,
    ) {}
}
