<?php

declare(strict_types=1);

namespace App\DTOs;

/** Outcome of CloneYearAction (also its dry-run preview). */
final readonly class CloneYearResult
{
    public function __construct(
        public bool $dryRun,
        public int $divisionsCreated,
        public int $divisionsExisting,
        public int $batchesCreated,
        public int $allocationsCreated,
        public int $allocationsExisting,
        public int $allocationsSkipped,
    ) {}

    public function changesAnything(): bool
    {
        return $this->divisionsCreated + $this->batchesCreated + $this->allocationsCreated > 0;
    }
}
