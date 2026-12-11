<?php

declare(strict_types=1);

use App\Services\Core\SettingsService;
use App\Support\Money;

if (! function_exists('setting')) {
    /** Read an ERP setting: DB override first, then config/erp.php. */
    function setting(string $key, mixed $default = null): mixed
    {
        return app(SettingsService::class)->get($key, $default);
    }
}

if (! function_exists('money')) {
    /** Format integer paise (or Money) as Indian currency, e.g. ₹1,23,456.00. */
    function money(Money|int|null $amount): string
    {
        if ($amount === null) {
            return '—';
        }

        return ($amount instanceof Money ? $amount : Money::ofPaise($amount))->format();
    }
}
