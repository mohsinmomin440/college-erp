<?php

declare(strict_types=1);

namespace App\Contracts;

use Illuminate\Http\UploadedFile;

/**
 * Virus-scan hook for uploaded files (Module 13 / Phase 6B §4.2).
 * Return true when the file is clean, false to reject it.
 */
interface FileScanner
{
    public function scan(UploadedFile $file): bool;
}
