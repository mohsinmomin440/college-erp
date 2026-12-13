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
            self::Attendance => __('Attendance'),
            self::Fees => __('Fees & Finance'),
            self::Exams => __('Exams & Results'),
            self::Admissions => __('Admissions'),
            self::Analytics => __('Student Analytics'),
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
