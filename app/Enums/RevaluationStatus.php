<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** revaluation_requests.status. */
enum RevaluationStatus: string
{
    use HasOptions;

    case Requested = 'requested';
    case Rejected = 'rejected';
    case Completed = 'completed';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Requested',
            self::Rejected => 'Rejected',
            self::Completed => 'Completed',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Requested => 'amber',
            self::Rejected => 'rose',
            self::Completed => 'emerald',
        };
    }
}
