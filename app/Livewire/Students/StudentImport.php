<?php

declare(strict_types=1);

namespace App\Livewire\Students;

use App\Imports\BaseImport;
use App\Imports\StudentImport as StudentImportDefinition;
use App\Livewire\Base\BaseImportPage;
use App\Models\Student;
use App\Models\User;
use App\Support\Validation\StudentRules;

/** Bulk student import (Module 5) into divisions of the current academic year. */
final class StudentImport extends BaseImportPage
{
    protected function authorizeImport(): void
    {
        $this->authorize('manage', Student::class);
    }

    protected function definition(User $actor): BaseImport
    {
        return app(StudentImportDefinition::class);
    }

    protected function headings(): array
    {
        return StudentImportDefinition::HEADINGS;
    }

    protected function notes(): array
    {
        return [
            '<strong>course_code</strong> + <strong>semester</strong> (number) + <strong>division</strong> (name) pick an active division of the current academic year, e.g. BCA, 1, A.',
            '<strong>dob</strong>: DD-MM-YYYY or YYYY-MM-DD. <strong>gender</strong>: male, female, other. <strong>category</strong>: general, obc, sc, st, ews.',
            '<strong>blood_group</strong> (optional): '.implode(', ', StudentRules::BLOOD_GROUPS).'.',
            '<strong>guardian_relation</strong>: father, mother, guardian or other. Rows with the same <strong>guardian_phone</strong> share one parent login.',
            'Enrollment numbers are given automatically. Division capacity is checked on every row.',
        ];
    }

    protected function backRoute(): string
    {
        return 'students.index';
    }

    protected function pageTitle(): string
    {
        return 'Import students';
    }

    protected function description(): string
    {
        return 'Excel (.xlsx) or CSV with a heading row. Students with an email get an invitation.';
    }

    protected function successMessage(int $imported): string
    {
        return "Imported {$imported} student(s).";
    }
}
