<?php

declare(strict_types=1);

namespace App\Enums;

/** rooms.type. */
enum RoomType: string
{
    case Classroom = 'classroom';
    case Lab = 'lab';
    case Hall = 'hall';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Classroom => __('Classroom'),
            self::Lab => __('Lab'),
            self::Hall => __('Hall'),
            self::Other => __('Other'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Classroom => 'indigo',
            self::Lab => 'emerald',
            self::Hall => 'amber',
            self::Other => 'slate',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return array_column(array_map(fn (self $t): array => [$t->value, $t->label()], self::cases()), 1, 0);
    }
}
