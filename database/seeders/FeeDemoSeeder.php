<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Fees\GenerateInvoicesAction;
use App\Actions\Fees\RecordPaymentAction;
use App\Enums\PaymentMode;
use App\Enums\RoleName;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Fees\FeeSetupService;
use App\Support\Money;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Non-production demo for Phase 4: one structure per course for the current
 * year (two installments), invoices for every student, and a mix of paid,
 * part-paid and unpaid invoices collected by the demo accountant. Runs once.
 */
class FeeDemoSeeder extends Seeder
{
    public function run(FeeSetupService $setup, GenerateInvoicesAction $invoices, RecordPaymentAction $record): void
    {
        $year = AcademicYear::current();
        $accountant = User::query()->where('email', 'accountant@demo.test')->first() ?? User::role(RoleName::Accountant->value)->first();

        if (app()->isProduction() || $year === null || $accountant === null || FeeStructure::query()->exists()) {
            return;
        }

        $heads = FeeHead::query()->pluck('id', 'name');
        $first = $year->start_date->copy()->addMonth()->startOfMonth();          // e.g. 1 July
        $second = $year->start_date->copy()->addMonths(7)->startOfMonth();       // e.g. 1 January

        foreach (Course::query()->orderBy('code')->get() as $i => $course) {
            $tuition = 2500000 + $i * 250000; // ₹25,000, ₹27,500, …
            $setup->save(null, [
                'academic_year_id' => $year->id, 'course_id' => $course->id, 'semester_id' => null, 'category' => null,
                'name' => $course->code.' fees '.$year->name,
                'fine_per_day_paise' => (int) setting('fees.fine_per_day_paise', 1000), 'grace_days' => (int) setting('fees.grace_days', 3),
                'max_fine_paise' => (int) setting('fees.max_fine_paise', 500000), 'is_active' => true,
                'items' => [
                    ['fee_head_id' => (int) $heads['Tuition'], 'amount_paise' => $tuition],
                    ['fee_head_id' => (int) $heads['Exam'], 'amount_paise' => 300000],
                    ['fee_head_id' => (int) $heads['Library'], 'amount_paise' => 100000],
                ],
                'installments' => [['percent_bp' => 5000, 'due_date' => $first->toDateString()], ['percent_bp' => 5000, 'due_date' => $second->toDateString()]],
            ]);
        }

        foreach (FeeStructure::query()->with(['items', 'installments', 'academicYear'])->get() as $structure) {
            $invoices->forStructure($structure);
        }

        // Every third student pays everything, every third pays the first installment, the rest nothing.
        foreach (StudentFee::query()->with('installments')->orderBy('id')->get()->values() as $n => $invoice) {
            $amount = match ($n % 3) {
                0 => $invoice->outstanding(),
                1 => $invoice->installments->first()?->outstanding() ?? Money::zero(),
                default => Money::zero(),
            };

            if ($amount->isPositive()) {
                $record->counter($invoice, $amount, $n % 2 === 0 ? PaymentMode::Cash : PaymentMode::Upi, $n % 2 === 0 ? null : 'UPI'.Str::upper(Str::random(10)),
                    (string) Str::uuid(), $accountant, 'Demo payment');
            }
        }
    }
}
