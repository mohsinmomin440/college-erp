<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Imports\BaseImport;
use App\Imports\StaffImport as StaffImportDefinition;
use App\Livewire\Base\BaseImportPage;
use App\Models\User;

/** Bulk staff import with row errors, dry run and all-or-nothing/partial modes (Module 4). */
final class StaffImport extends BaseImportPage
{
    protected function authorizeImport(): void
    {
        $this->authorize('create', User::class);
    }

    protected function definition(User $actor): BaseImport
    {
        return app()->make(StaffImportDefinition::class, ['actor' => $actor]);
    }

    protected function headings(): array
    {
        return StaffImportDefinition::HEADINGS;
    }

    protected function notes(): array
    {
        return [
            '<strong>type</strong>: faculty, accountant or admin (only the types you may create).',
            '<strong>department_code</strong>: required for faculty (e.g. CS).',
            '<strong>joining_date</strong>: DD-MM-YYYY or YYYY-MM-DD.',
        ];
    }

    protected function backRoute(): string
    {
        return 'staff.index';
    }

    protected function pageTitle(): string
    {
        return 'Import staff';
    }

    protected function description(): string
    {
        return 'Excel (.xlsx) or CSV with a heading row. Every imported person gets an invitation email.';
    }

    protected function successMessage(int $imported): string
    {
        return "Imported {$imported} staff member(s). Invitations are on their way.";
    }
}
