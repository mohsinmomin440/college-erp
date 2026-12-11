<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Actions\Fees\GenerateInvoicesAction;
use App\Events\StudentAdmitted;
use App\Models\AcademicYear;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Roadmap 5.3-C / 9.1: a newly admitted student gets the current year's
 * invoice when a matching fee structure exists. Without one nothing happens
 * (Accounts can generate it later from the structure).
 */
final class GenerateAdmissionInvoice
{
    public function __construct(private readonly GenerateInvoicesAction $invoices) {}

    public function handle(StudentAdmitted $event): void
    {
        $year = AcademicYear::current();
        $structure = $year !== null ? $this->invoices->structureFor($event->student, $year->id) : null;

        if ($structure === null) {
            return;
        }

        try {
            $this->invoices->forStudent($event->student, $structure);
        } catch (Throwable $e) {
            Log::channel('payments')->error('Admission invoice failed', ['student' => $event->student->id, 'error' => $e->getMessage()]);
        }
    }
}
