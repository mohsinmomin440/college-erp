<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** exams.type (roadmap Appendix A). */
enum ExamType: string
{
    use HasOptions;

    case Internal = 'internal';
    case External = 'external';
    case Practical = 'practical';
    case Supplementary = 'supplementary';

    public function label(): string
    {
        return match ($this) {
            self::Internal => __('Internal'),
            self::External => __('External'),
            self::Practical => __('Practical'),
            self::Supplementary => __('Supplementary'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Internal => 'indigo',
            self::External => 'emerald',
            self::Practical => 'amber',
            self::Supplementary => 'rose',
        };
    }

    /** Only External and Supplementary carry external marks and compute SGPA results. */
    public function producesResult(): bool
    {
        return $this === self::External || $this === self::Supplementary;
    }
}
