<?php

declare(strict_types=1);

namespace App\Enums;

/** Bulk import behaviour when some rows are invalid (Module 4 edge case). */
enum ImportMode: string
{
    case AllOrNothing = 'all_or_nothing';
    case Partial = 'partial';

    public function label(): string
    {
        return match ($this) {
            self::AllOrNothing => __('All or nothing (import nothing if any row fails)'),
            self::Partial => __('Partial (import valid rows, report the rest)'),
        };
    }
}
