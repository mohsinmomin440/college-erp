<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Carbon;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Throwable;

/**
 * Dates from import files: Excel serial numbers, DD-MM-YYYY, DD/MM/YYYY or
 * YYYY-MM-DD → Y-m-d. Anything else is returned unchanged so validation
 * reports it on the row.
 */
final class ImportDate
{
    public static function normalize(mixed $value): mixed
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            if (is_numeric($value)) {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $value))->toDateString();
            }

            foreach (['d-m-Y', 'd/m/Y', 'Y-m-d'] as $format) {
                $date = Carbon::createFromFormat('!'.$format, (string) $value);

                if ($date !== null && $date->format($format) === (string) $value) {
                    return $date->toDateString();
                }
            }
        } catch (Throwable) {
            // fall through: let validation report the bad date
        }

        return $value;
    }
}
