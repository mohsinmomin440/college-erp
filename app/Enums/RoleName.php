<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * System roles (roadmap 5.1). Custom roles created in the UI are plain strings.
 * Case order is the default priority for the role switcher.
 */
enum RoleName: string
{
    case SuperAdmin = 'super-admin';
    case Admin = 'admin';
    case Hod = 'hod';
    case Faculty = 'faculty';
    case Accountant = 'accountant';
    case Student = 'student';
    case Parent = 'parent';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => __('Super Admin'),
            self::Admin => __('Admin'),
            self::Hod => __('HOD'),
            self::Faculty => __('Faculty'),
            self::Accountant => __('Accountant'),
            self::Student => __('Student'),
            self::Parent => __('Parent'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::SuperAdmin => 'rose',
            self::Admin => 'indigo',
            self::Hod => 'amber',
            self::Faculty, self::Accountant => 'emerald',
            self::Student, self::Parent => 'slate',
        };
    }

    /** Route name of this role's dashboard. */
    public function dashboardRoute(): string
    {
        return match ($this) {
            self::SuperAdmin, self::Admin => 'admin.dashboard',
            self::Hod => 'hod.dashboard',
            self::Faculty => 'faculty.dashboard',
            self::Accountant => 'accountant.dashboard',
            self::Student => 'student.dashboard',
            self::Parent => 'parent.dashboard',
        };
    }

    public function requiresTwoFactor(): bool
    {
        return in_array($this->value, (array) config('erp.security.two_factor_roles', []), true);
    }

    /** Roles that need a faculty profile before they can be assigned. */
    public function needsFacultyProfile(): bool
    {
        return $this === self::Faculty || $this === self::Hod;
    }

    /** Roles that are provisioned by their own workflow (Phase 2) and cannot be assigned by hand. */
    public function isProvisionedOnly(): bool
    {
        return $this === self::Student || $this === self::Parent;
    }

    public static function isSystem(string $name): bool
    {
        return self::tryFrom($name) !== null;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(fn (self $r): string => $r->value, self::cases());
    }
}
