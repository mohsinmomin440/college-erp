<?php

declare(strict_types=1);

namespace App\Enums\Concerns;

/**
 * value => label pairs for selects and table filters. The enum defines label().
 */
trait HasOptions
{
    /** @return array<int|string, string> value => label (int keys for int-backed enums) */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[(string) $case->value] = $case->label();
        }

        return $options;
    }
}
