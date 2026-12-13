<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** leave_requests.status (roadmap Appendix A). */
enum LeaveStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Pending'),
            self::Approved => __('Approved'),
            self::Rejected => __('Rejected'),
            self::Cancelled => __('Cancelled'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Approved => 'emerald',
            self::Rejected => 'rose',
            self::Cancelled => 'slate',
        };
    }

    /** Pending and approved requests block overlapping new ones. */
    public function isActive(): bool
    {
        return $this === self::Pending || $this === self::Approved;
    }

    /** @return list<self> */
    public static function active(): array
    {
        return [self::Pending, self::Approved];
    }
}
