<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Fees\GenerateInvoicesAction;
use App\Enums\FeeStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Enums\ReceiptType;
use App\Enums\RoleName;
use App\Enums\StudentStatus;
use App\Models\AcademicYear;
use App\Models\Course;
use App\Models\FeeHead;
use App\Models\FeeStructure;
use App\Models\NumberSequence;
use App\Models\Student;
use App\Models\User;
use App\Services\Core\NumberSequenceService;
use App\Services\Fees\FeeMath;
use App\Services\Fees\FeeSetupService;
use App\Services\Fees\ReceiptService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Non-production demo: one structure per course for the current year (two
 * installments), invoices for every student, and a mix of paid, partial and
 * overdue invoices with accrued fines. Runs once via fast chunked inserts.
 */
class FeeDemoSeeder extends Seeder
{
    public function run(
        FeeSetupService $setup,
        GenerateInvoicesAction $invoices,
        NumberSequenceService $sequences,
    ): void {
        $year = AcademicYear::current();
        $accountant = User::query()->where('email', 'accountant@demo.test')->first() ?? User::role(RoleName::Accountant->value)->first();

        if (app()->isProduction() || $year === null || $accountant === null || FeeStructure::query()->exists()) {
            return;
        }

        $heads = FeeHead::query()->pluck('id', 'name');
        $first = $year->start_date->copy()->addMonth()->startOfMonth();
        $second = $year->start_date->copy()->addMonths(7)->startOfMonth();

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

        $structures = FeeStructure::query()->with(['items', 'installments'])->where('academic_year_id', $year->id)->get()->keyBy('id');
        $students = Student::query()
            ->whereIn('status', [StudentStatus::Active, StudentStatus::Detained])
            ->orderBy('id')
            ->get();

        if ($students->isEmpty() || $structures->isEmpty()) {
            return;
        }

        $today = today();
        $todayStr = $today->toDateString();
        $overdueDueDate = $today->copy()->subDays(20);
        $overdueDueStr = $overdueDueDate->toDateString();
        $paidAt = $today->copy()->setTime(11, 0)->toDateTimeString();
        $nowStr = now()->toDateTimeString();

        $invScope = 'INV/'.$year->name;
        $invSeq = $sequences->current('invoice', $invScope);
        $recScope = 'REC/'.ReceiptService::financialYear($today);
        $recSeq = $sequences->current('receipt', $recScope);

        $invoiceRows = [];
        $plan = [];

        foreach ($students as $n => $student) {
            $structure = $invoices->structureFor($student, $year->id);

            if ($structure === null) {
                continue;
            }

            /** @var FeeStructure $loadedStructure */
            $loadedStructure = $structures->get($structure->id, $structure->loadMissing(['items', 'installments']));
            $gross = $loadedStructure->total()->paise;
            $shares = FeeMath::split(
                $gross,
                $loadedStructure->installments->mapWithKeys(static fn ($t): array => [$t->sequence => $t->percent_bp])->all(),
            );

            $instTemplates = $loadedStructure->installments->sortBy('sequence')->values();
            $inst1Share = $shares[$instTemplates[0]->sequence];
            $inst2Share = $shares[$instTemplates[1]->sequence];
            $bucket = $n % 3; // 0 = Paid, 1 = Partial, 2 = Overdue

            $paidTotal = match ($bucket) {
                0 => $gross,
                1 => $inst1Share,
                default => 0,
            };

            $status = match ($bucket) {
                0 => FeeStatus::Paid,
                1 => FeeStatus::Partial,
                default => FeeStatus::Overdue,
            };

            $invSeq++;
            $invoiceNo = $invScope.'/'.str_pad((string) $invSeq, 6, '0', STR_PAD_LEFT);

            $invoiceRows[] = [
                'student_id' => $student->id,
                'academic_year_id' => $year->id,
                'fee_structure_id' => $loadedStructure->id,
                'invoice_no' => $invoiceNo,
                'gross_paise' => $gross,
                'concession_paise' => 0,
                'net_paise' => $gross,
                'paid_paise' => $paidTotal,
                'status' => $status->value,
                'created_at' => $nowStr,
                'updated_at' => $nowStr,
            ];

            $inst1DueDate = $bucket === 2
                ? $overdueDueStr
                : ($instTemplates[0]->due_date->lt($today) ? $todayStr : $instTemplates[0]->due_date->toDateString());
            $inst2DueDate = $instTemplates[1]->due_date->lt($today) ? $todayStr : $instTemplates[1]->due_date->toDateString();

            $fine1 = $bucket === 2
                ? FeeMath::fine(
                    $loadedStructure->fine_per_day_paise->paise,
                    $loadedStructure->grace_days,
                    $loadedStructure->max_fine_paise->paise,
                    $overdueDueDate,
                    $today,
                )
                : 0;

            $plan[$invoiceNo] = [
                'student_id' => $student->id,
                'items' => $loadedStructure->items,
                'bucket' => $bucket,
                'inst1_amount' => $inst1Share,
                'inst1_due' => $inst1DueDate,
                'inst1_fine' => $fine1,
                'inst2_amount' => $inst2Share,
                'inst2_due' => $inst2DueDate,
                'paid_total' => $paidTotal,
                'payment_index' => $n,
            ];
        }

        if ($invoiceRows === []) {
            return;
        }

        DB::transaction(function () use (
            $invoiceRows,
            $plan,
            $accountant,
            $invScope,
            $invSeq,
            $recScope,
            &$recSeq,
            $paidAt,
            $nowStr,
        ): void {
            $feeStartId = (int) (DB::table('student_fees')->max('id') ?? 0);

            foreach (array_chunk($invoiceRows, 250) as $chunk) {
                DB::table('student_fees')->insert($chunk);
            }

            $insertedFees = DB::table('student_fees')
                ->where('id', '>', $feeStartId)
                ->orderBy('id')
                ->get(['id', 'invoice_no']);

            $feeItemRows = [];
            $installmentRows = [];
            $paymentRows = [];
            $paymentMeta = [];

            foreach ($insertedFees as $feeRow) {
                $p = $plan[$feeRow->invoice_no];

                foreach ($p['items'] as $item) {
                    $feeItemRows[] = [
                        'student_fee_id' => $feeRow->id,
                        'fee_head_id' => $item->fee_head_id,
                        'amount_paise' => $item->amount_paise->paise,
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];
                }

                $bucket = $p['bucket'];
                $inst1Paid = $bucket <= 1 ? $p['inst1_amount'] : 0;
                $inst2Paid = $bucket === 0 ? $p['inst2_amount'] : 0;

                $installmentRows[] = [
                    'student_fee_id' => $feeRow->id,
                    'sequence' => 1,
                    'due_date' => $p['inst1_due'],
                    'amount_paise' => $p['inst1_amount'],
                    'paid_paise' => $inst1Paid,
                    'fine_paise' => $p['inst1_fine'],
                    'fine_paid_paise' => 0,
                    'status' => ($bucket <= 1 ? FeeStatus::Paid : FeeStatus::Overdue)->value,
                    'created_at' => $nowStr,
                    'updated_at' => $nowStr,
                ];

                $installmentRows[] = [
                    'student_fee_id' => $feeRow->id,
                    'sequence' => 2,
                    'due_date' => $p['inst2_due'],
                    'amount_paise' => $p['inst2_amount'],
                    'paid_paise' => $inst2Paid,
                    'fine_paise' => 0,
                    'fine_paid_paise' => 0,
                    'status' => ($bucket === 0 ? FeeStatus::Paid : FeeStatus::Pending)->value,
                    'created_at' => $nowStr,
                    'updated_at' => $nowStr,
                ];

                if ($p['paid_total'] > 0) {
                    $idx = $p['payment_index'];
                    $isCash = ($idx % 2) === 0;
                    $refNo = (string) Str::uuid();

                    $paymentRows[] = [
                        'student_fee_id' => $feeRow->id,
                        'student_id' => $p['student_id'],
                        'mode' => ($isCash ? PaymentMode::Cash : PaymentMode::Upi)->value,
                        'amount_paise' => $p['paid_total'],
                        'refunded_paise' => 0,
                        'status' => PaymentStatus::Captured->value,
                        'reference_no' => $refNo,
                        'instrument_no' => $isCash ? null : 'UPI'.Str::upper(Str::random(10)),
                        'collected_by' => $accountant->id,
                        'paid_at' => $paidAt,
                        'remarks' => 'Demo payment',
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];

                    $paymentMeta[$refNo] = [
                        'student_fee_id' => (int) $feeRow->id,
                        'amount_paise' => $p['paid_total'],
                        'inst1_paid' => $inst1Paid,
                        'inst2_paid' => $inst2Paid,
                    ];
                }
            }

            foreach (array_chunk($feeItemRows, 500) as $chunk) {
                DB::table('student_fee_items')->insert($chunk);
            }

            $instStartId = (int) (DB::table('fee_installments')->max('id') ?? 0);

            foreach (array_chunk($installmentRows, 500) as $chunk) {
                DB::table('fee_installments')->insert($chunk);
            }

            /** @var array<int, array<int, int>> $instIdsByFee */
            $instIdsByFee = [];
            foreach (DB::table('fee_installments')->where('id', '>', $instStartId)->get(['id', 'student_fee_id', 'sequence']) as $instRow) {
                $instIdsByFee[(int) $instRow->student_fee_id][(int) $instRow->sequence] = (int) $instRow->id;
            }

            if ($paymentRows !== []) {
                $paymentStartId = (int) (DB::table('payments')->max('id') ?? 0);

                foreach (array_chunk($paymentRows, 250) as $chunk) {
                    DB::table('payments')->insert($chunk);
                }

                $insertedPayments = DB::table('payments')
                    ->where('id', '>', $paymentStartId)
                    ->orderBy('id')
                    ->get(['id', 'reference_no', 'amount_paise']);

                $allocationRows = [];
                $receiptRows = [];

                foreach ($insertedPayments as $payRow) {
                    $meta = $paymentMeta[$payRow->reference_no];
                    $feeInsts = $instIdsByFee[$meta['student_fee_id']];

                    if ($meta['inst1_paid'] > 0) {
                        $allocationRows[] = [
                            'payment_id' => $payRow->id,
                            'fee_installment_id' => $feeInsts[1],
                            'amount_paise' => $meta['inst1_paid'],
                            'fine_paise' => 0,
                            'created_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ];
                    }

                    if ($meta['inst2_paid'] > 0) {
                        $allocationRows[] = [
                            'payment_id' => $payRow->id,
                            'fee_installment_id' => $feeInsts[2],
                            'amount_paise' => $meta['inst2_paid'],
                            'fine_paise' => 0,
                            'created_at' => $nowStr,
                            'updated_at' => $nowStr,
                        ];
                    }

                    $recSeq++;
                    $receiptRows[] = [
                        'receipt_no' => $recScope.'/'.str_pad((string) $recSeq, 6, '0', STR_PAD_LEFT),
                        'type' => ReceiptType::Payment->value,
                        'payment_id' => $payRow->id,
                        'refund_id' => null,
                        'amount_paise' => $payRow->amount_paise,
                        'issued_at' => $paidAt,
                        'created_at' => $nowStr,
                        'updated_at' => $nowStr,
                    ];
                }

                foreach (array_chunk($allocationRows, 500) as $chunk) {
                    DB::table('payment_allocations')->insert($chunk);
                }

                foreach (array_chunk($receiptRows, 250) as $chunk) {
                    DB::table('receipts')->insert($chunk);
                }
            }

            NumberSequence::query()->updateOrCreate(
                ['key' => 'invoice', 'scope' => $invScope],
                ['last_number' => $invSeq],
            );

            NumberSequence::query()->updateOrCreate(
                ['key' => 'receipt', 'scope' => $recScope],
                ['last_number' => $recSeq],
            );
        });
    }
}
