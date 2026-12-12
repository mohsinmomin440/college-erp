<?php

declare(strict_types=1);

namespace App\Support;

use BackedEnum;
use Carbon\CarbonInterface;

/**
 * Consistent JSON formatting helpers for V1 API Resources.
 */
final class ApiFormat
{
    private const TIMEZONE = 'Asia/Kolkata';

    public static function dateTime(?CarbonInterface $value): ?string
    {
        return $value?->copy()->setTimezone(self::TIMEZONE)->toIso8601String();
    }

    public static function date(?CarbonInterface $value): ?string
    {
        return $value?->toDateString();
    }

    /** @return array{value: int|string, label: string}|null */
    public static function enum(?BackedEnum $enum): ?array
    {
        if ($enum === null) {
            return null;
        }

        return [
            'value' => $enum->value,
            'label' => method_exists($enum, 'label') ? (string) $enum->label() : $enum->name,
        ];
    }

    /** @return array{amount_paise: int, amount: string}|null */
    public static function money(?Money $money): ?array
    {
        if ($money === null) {
            return null;
        }

        return [
            'amount_paise' => $money->paise,
            'amount' => $money->format(),
        ];
    }
}
