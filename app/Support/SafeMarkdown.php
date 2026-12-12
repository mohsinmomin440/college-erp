<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Single Markdown renderer (Phase 6A §3.1): strips raw HTML and blocks
 * unsafe link schemes (javascript:, data:, etc.) using Laravel's CommonMark.
 */
final class SafeMarkdown
{
    public static function render(?string $markdown): string
    {
        if ($markdown === null || trim($markdown) === '') {
            return '';
        }

        return Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);
    }
}
