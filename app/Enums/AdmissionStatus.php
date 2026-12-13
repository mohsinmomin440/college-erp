<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** admissions.status (Appendix A). Approved and Rejected are final. */
enum AdmissionStatus: string
{
    use HasOptions;

    case Submitted = 'submitted';
    case UnderReview = 'under_review';
    case DocumentsPending = 'documents_pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Waitlisted = 'waitlisted';

    public function label(): string
    {
        return match ($this) {
            self::Submitted => __('Submitted'),
            self::UnderReview => __('Under review'),
            self::DocumentsPending => __('Documents pending'),
            self::Approved => __('Approved'),
            self::Rejected => __('Rejected'),
            self::Waitlisted => __('Waitlisted'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Submitted => 'indigo',
            self::UnderReview, self::DocumentsPending, self::Waitlisted => 'amber',
            self::Approved => 'emerald',
            self::Rejected => 'rose',
        };
    }

    public function isFinal(): bool
    {
        return $this === self::Approved || $this === self::Rejected;
    }

    /** Statuses a reviewer may move an open application to (approval has its own action). */
    public function canMoveTo(self $next): bool
    {
        return ! $this->isFinal()
            && $next !== $this
            && in_array($next, [self::UnderReview, self::DocumentsPending, self::Waitlisted, self::Rejected], true);
    }

    /** @return list<self> */
    public static function open(): array
    {
        return [self::Submitted, self::UnderReview, self::DocumentsPending, self::Waitlisted];
    }
}
