<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\RiskLevel;

/** Result of RiskScoreService::calculate() (score 0..100, level, triggered drivers). */
final readonly class RiskResult
{
    /** @param  list<string>  $drivers */
    public function __construct(
        public int $score,
        public RiskLevel $level,
        public array $drivers,
    ) {}
}
