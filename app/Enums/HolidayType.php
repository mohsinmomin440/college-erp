<?php

declare(strict_types=1);

namespace App\Enums;

/** holidays.type. */
enum HolidayType: string
{
    case Public = 'public';
    case College = 'college';
    case Vacation = 'vacation';

    public function label(): string
    {
        return match ($this) {
            self::Public => __('Public holiday'),
            self::College => __('College holiday'),
            self::Vacation => __('Vacation'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Public => 'indigo',
            self::College => 'emerald',
            self::Vacation => 'amber',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return array_column(array_map(fn (self $t): array => [$t->value, $t->label()], self::cases()), 1, 0);
    }
}
