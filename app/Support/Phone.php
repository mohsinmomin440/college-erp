<?php

declare(strict_types=1);

namespace App\Support;

/**
 * One phone format everywhere, so "98765 43210" and "9876543210" are the same
 * parent (roadmap 5.3-D: parents are keyed by phone). Keeps a leading "+".
 */
final class Phone
{
    public const RULE = 'regex:/^\+?[0-9][0-9\s\-]{8,18}$/';

    public static function normalize(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        return (str_starts_with(trim($phone), '+') ? '+' : '').$digits;
    }
}
