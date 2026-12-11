<?php

declare(strict_types=1);

namespace App\DTOs;

/** Outcome of a bulk import (also returned for dry runs). */
final readonly class ImportResult
{
    /**
     * @param  array<int, list<string>>  $errors  file row number => messages
     */
    public function __construct(
        public int $total,
        public int $imported,
        public array $errors,
        public bool $dryRun,
        public bool $aborted = false,
    ) {}

    public function failed(): int
    {
        return count($this->errors);
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    /** @return array{total: int, imported: int, failed: int, dry_run: bool, aborted: bool, errors: array<int, list<string>>} */
    public function toArray(): array
    {
        return [
            'total' => $this->total,
            'imported' => $this->imported,
            'failed' => $this->failed(),
            'dry_run' => $this->dryRun,
            'aborted' => $this->aborted,
            'errors' => $this->errors,
        ];
    }
}
