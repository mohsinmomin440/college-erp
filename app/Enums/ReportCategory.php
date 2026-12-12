<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** Categories displayed in the unified Reports Hub (Phase 6D §6.1). */
enum ReportCategory: string
{
    use HasOptions;

    case Attendance = 'attendance';
    case Fees = 'fees';
    case Exams = 'exams';
    case Admissions = 'admissions';
    case Analytics = 'analytics';

    public function label(): string
    {
        return match ($this) {
            self::Attendance => 'Attendance',
            self::Fees => 'Fees & Finance',
            self::Exams => 'Exams & Results',
            self::Admissions => 'Admissions',
            self::Analytics => 'Student Analytics',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Attendance => 'amber',
            self::Fees => 'emerald',
            self::Exams => 'indigo',
            self::Admissions => 'sky',
            self::Analytics => 'rose',
        };
    }
}
