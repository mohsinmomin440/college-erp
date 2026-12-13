<?php

declare(strict_types=1);

namespace App\Enums;

/** subjects.type (roadmap 6.2). */
enum SubjectType: string
{
    case Theory = 'theory';
    case Practical = 'practical';
    case Elective = 'elective';

    public function label(): string
    {
        return match ($this) {
            self::Theory => __('Theory'),
            self::Practical => __('Practical'),
            self::Elective => __('Elective'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Theory => 'indigo',
            self::Practical => 'emerald',
            self::Elective => 'amber',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return array_column(array_map(fn (self $t): array => [$t->value, $t->label()], self::cases()), 1, 0);
    }
}
