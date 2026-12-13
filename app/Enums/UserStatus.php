<?php

declare(strict_types=1);

namespace App\Enums;

enum UserStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Inactive = 'inactive';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Invited => __('Invited'),
            self::Active => __('Active'),
            self::Inactive => __('Inactive'),
            self::Suspended => __('Suspended'),
        };
    }

    /** Badge colour (x-ui.badge). */
    public function color(): string
    {
        return match ($this) {
            self::Invited => 'amber',
            self::Active => 'emerald',
            self::Inactive => 'slate',
            self::Suspended => 'rose',
        };
    }

    public function canLogin(): bool
    {
        return $this === self::Active;
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return array_column(array_map(fn (self $s): array => [$s->value, $s->label()], self::cases()), 1, 0);
    }
}
