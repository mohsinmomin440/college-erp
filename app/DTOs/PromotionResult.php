<?php

declare(strict_types=1);

namespace App\DTOs;

/**
 * Outcome of PromoteStudentsAction, one row per student of the source division.
 * outcome: promote | detain | pass_out.
 */
final readonly class PromotionResult
{
    /**
     * @param  list<array{student_id: int, enrollment_no: string, name: string, outcome: string}>  $rows
     */
    public function __construct(
        public bool $dryRun,
        public array $rows,
    ) {}

    public function count(string $outcome): int
    {
        return count(array_filter($this->rows, fn (array $r): bool => $r['outcome'] === $outcome));
    }

    /**
     * @return array{dry_run: bool, rows: list<array{student_id: int, enrollment_no: string, name: string, outcome: string}>, promote: int, detain: int, pass_out: int}
     */
    public function toArray(): array
    {
        return [
            'dry_run' => $this->dryRun,
            'rows' => $this->rows,
            'promote' => $this->count('promote'),
            'detain' => $this->count('detain'),
            'pass_out' => $this->count('pass_out'),
        ];
    }
}
