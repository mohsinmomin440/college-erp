<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Student at-risk band from RiskScoreService (Phase 6D §6.3). */
enum RiskLevel: string
{
    use HasOptions;

    case High = 'high';
    case Medium = 'medium';
    case Low = 'low';

    public function label(): string
    {
        return match ($this) {
            self::High => __('High'),
            self::Medium => __('Medium'),
            self::Low => __('Low'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::High => 'rose',
            self::Medium => 'amber',
            self::Low => 'emerald',
        };
    }
}
