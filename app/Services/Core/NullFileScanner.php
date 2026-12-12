<?php

declare(strict_types=1);

namespace App\Services\Core;

use App\Contracts\FileScanner;
use Illuminate\Http\UploadedFile;

/** Default scanner stub: treats every upload as clean (no AV daemon wired; see DECISIONS). */
final class NullFileScanner implements FileScanner
{
    public function scan(UploadedFile $file): bool
    {
        return true;
    }
}
