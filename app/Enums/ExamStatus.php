<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** exams.status (roadmap Appendix A). */
enum ExamStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case MarksEntry = 'marks_entry';
    case Verification = 'verification';
    case Published = 'published';

    public function label(): string
    {
        return match ($this) {
            self::Draft => __('Draft'),
            self::Scheduled => __('Scheduled'),
            self::MarksEntry => __('Marks entry'),
            self::Verification => __('Verification'),
            self::Published => __('Published'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Draft => 'slate',
            self::Scheduled => 'indigo',
            self::MarksEntry => 'amber',
            self::Verification => 'amber',
            self::Published => 'emerald',
        };
    }

    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::Draft => $next === self::Scheduled,
            self::Scheduled => $next === self::MarksEntry,
            self::MarksEntry => $next === self::Verification,
            self::Verification => $next === self::Published,
            self::Published => false,
        };
    }

    public function isAtLeast(self $minimum): bool
    {
        $order = [
            self::Draft->value => 0,
            self::Scheduled->value => 1,
            self::MarksEntry->value => 2,
            self::Verification->value => 3,
            self::Published->value => 4,
        ];

        return $order[$this->value] >= $order[$minimum->value];
    }
}
