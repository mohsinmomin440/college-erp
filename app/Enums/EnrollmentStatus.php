<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** student_enrollments.status: one row per (student, year, semester). */
enum EnrollmentStatus: string
{
    use HasOptions;

    case Active = 'active';       // the semester the student is in now
    case Promoted = 'promoted';   // finished, moved to the next semester
    case Detained = 'detained';   // not promoted
    case Completed = 'completed'; // last semester finished (passed out)
    case Left = 'left';           // dropped / TC

    public function label(): string
    {
        return match ($this) {
            self::Active => __('Active'),
            self::Promoted => __('Promoted'),
            self::Detained => __('Detained'),
            self::Completed => __('Completed'),
            self::Left => __('Left'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Active => 'emerald',
            self::Promoted, self::Completed => 'indigo',
            self::Detained => 'amber',
            self::Left => 'slate',
        };
    }
}
