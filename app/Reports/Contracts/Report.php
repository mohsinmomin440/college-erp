<?php

declare(strict_types=1);

namespace App\Reports\Contracts;

use App\Enums\ReportCategory;
use App\Models\User;

/**
 * Contract for every report listed in the unified Reports Hub (Phase 6D §6.1).
 * Reports delegate SQL/computation to domain services and return normalized tabular rows.
 */
interface Report
{
    public function key(): string;

    public function title(): string;

    public function description(): string;

    public function category(): ReportCategory;

    /** Legacy module route (e.g. 'attendance.reports') when applicable, or null. */
    public function legacyRoute(): ?string;

    /** Whether $user is allowed to view and run this report. */
    public function allowedFor(User $user): bool;

    /**
     * Filter control definitions keyed by parameter name.
     *
     * @return array<string, array{type: 'select'|'date'|'checkbox', label: string, options?: array<int|string, string>, placeholder?: string, default?: string|bool}>
     */
    public function filterSchema(User $actor): array;

    /**
     * Normalized output ready for UI table preview, Excel export, and PDF export.
     *
     * @param  array<string, mixed>  $filters
     * @return array{headings: list<string>, rows: list<list<string|int|float|null>>, summary?: array<string, string>}
     */
    public function build(array $filters, User $actor): array;
}
