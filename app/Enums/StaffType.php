<?php

declare(strict_types=1);

namespace App\Enums;

/** What kind of staff account Admin/HOD is creating (roadmap 5.3-B). */
enum StaffType: string
{
    case Faculty = 'faculty';
    case Accountant = 'accountant';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Faculty => __('Faculty'),
            self::Accountant => __('Accountant'),
            self::Admin => __('Admin'),
        };
    }

    public function role(): RoleName
    {
        return match ($this) {
            self::Faculty => RoleName::Faculty,
            self::Accountant => RoleName::Accountant,
            self::Admin => RoleName::Admin,
        };
    }

    /** Faculty rows live in `faculties`; everybody else in `staff_profiles`. */
    public function usesFacultyProfile(): bool
    {
        return $this === self::Faculty;
    }

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_column(array_map(fn (self $s): array => [$s->value, $s->label()], self::cases()), 1, 0);
    }
}
