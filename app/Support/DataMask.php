<?php

declare(strict_types=1);

namespace App\Support;

use App\Enums\RoleName;
use App\Models\User;

/**
 * Masks personal contact details in list views for roles that do not need full values
 * (Super Admin, Admin, HOD, and Accountant see unmasked values; roadmap §10).
 */
final class DataMask
{
    public static function canSeeFullPersonalData(User $user): bool
    {
        return $user->hasAnyRole([
            RoleName::SuperAdmin->value,
            RoleName::Admin->value,
            RoleName::Hod->value,
            RoleName::Accountant->value,
        ]);
    }

    public static function phone(?string $phone): string
    {
        $trimmed = trim((string) $phone);

        if ($trimmed === '') {
            return '—';
        }

        $len = mb_strlen($trimmed);

        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return mb_substr($trimmed, 0, 2).str_repeat('*', $len - 4).mb_substr($trimmed, -2);
    }

    public static function email(?string $email): string
    {
        $trimmed = trim((string) $email);

        if ($trimmed === '') {
            return '—';
        }

        $atPos = mb_strrpos($trimmed, '@');

        if ($atPos === false) {
            $len = mb_strlen($trimmed);

            return $len <= 2 ? str_repeat('*', $len) : mb_substr($trimmed, 0, 2).'***';
        }

        $local = mb_substr($trimmed, 0, $atPos);
        $domain = mb_substr($trimmed, $atPos + 1);
        $localLen = mb_strlen($local);

        $maskedLocal = match (true) {
            $localLen === 0 => '***',
            $localLen === 1 => '*',
            $localLen === 2 => mb_substr($local, 0, 1).'***',
            default => mb_substr($local, 0, 2).'***',
        };

        return $maskedLocal.'@'.$domain;
    }

    public static function name(?string $name): string
    {
        $trimmed = trim((string) $name);

        if ($trimmed === '') {
            return '—';
        }

        $words = preg_split('/\s+/u', $trimmed, -1, PREG_SPLIT_NO_EMPTY);

        if (! is_array($words)) {
            return '—';
        }

        $masked = array_map(static function (string $word): string {
            $len = mb_strlen($word);

            return $len <= 1 ? '*' : mb_substr($word, 0, 1).'***';
        }, $words);

        return implode(' ', $masked);
    }
}
