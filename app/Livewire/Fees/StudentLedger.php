<?php

declare(strict_types=1);

namespace App\Livewire\Fees;

use App\Actions\Fees\RecordPaymentAction;
use App\Enums\ConcessionType;
use App\Enums\FeeStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Exceptions\Domain\DomainException;
use App\Models\AcademicYear;
use App\Models\Concession;
use App\Models\FeeInstallment;
use App\Models\Payment;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Fees\ConcessionService;
use App\Services\Fees\FeeLedgerService;
use App\Services\Fees\OnlinePaymentService;
use App\Services\Fees\RefundService;
use App\Support\Money;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A student's fee ledger (Module 9): invoices with installments and fines,
 * payments with receipts, concessions and refunds. Accounts collect here;
 * the student / parent pay online from here.
 */
final class StudentLedger extends Component
{
    public const COLLECT = 'collect-payment';

    public const CONCESSION = 'request-concession';

    public const REFUND = 'request-refund';

    public const WAIVE = 'waive-fine';

    #[Locked]
    public int $studentId;

    // Collect
    #[Locked]
    public string $reference = '';

    public string $invoice_id = '';

    public string $amount = '';

    public string $mode = 'cash';

    public string $instrument_no = '';

    public string $remarks = '';

    // Concession
    public string $concession_type = '';

    public string $concession_kind = 'amount';

    public string $concession_value = '';

    public string $concession_reason = '';

    // Refund
    #[Locked]
    public ?int $refundPaymentId = null;

    public string $refund_amount = '';

    public string $refund_reason = '';

    // Waive
    #[Locked]
    public ?int $waiveInstallmentId = null;

    public string $waive_reason = '';

    public function mount(Student $student, FeeLedgerService $ledger): void
    {
        $this->authorize('viewStudent', [StudentFee::class, $student]);
        $this->studentId = $student->id;

        // Show today's fines: same idempotent calculation as the nightly job.
        foreach (StudentFee::query()->where('student_id', $student->id)->whereIn('status', [FeeStatus::Pending, FeeStatus::Partial, FeeStatus::Overdue])->pluck('id') as $id) {
            DB::transaction(function () use ($ledger, $id): void {
                $fee = $ledger->lock($id);
                $ledger->recalculateFines($fee);
                $ledger->refresh($fee);
            });
        }
    }

    public function startCollect(?int $invoiceId = null): void
    {
        abort_unless($this->actor()->can('fees.collect'), 403);
        $invoice = $this->invoice($invoiceId ?? (int) $this->openInvoices()->first()?->id);
        $this->resetValidation();
        $this->reference = (string) Str::uuid(); // idempotency key of this attempt
        $this->invoice_id = (string) $invoice->id;
        $this->amount = $invoice->outstanding()->toDecimal();
        $this->mode = PaymentMode::Cash->value;
        $this->instrument_no = '';
        $this->remarks = '';
        $this->dispatch('open-modal', name: self::COLLECT);
    }

    public function updatedInvoiceId(): void
    {
        if ($this->invoice_id !== '') {
            $this->amount = $this->invoice((int) $this->invoice_id)->outstanding()->toDecimal();
        }
    }

    public function collect(RecordPaymentAction $record): void
    {
        abort_unless($this->actor()->can('fees.collect'), 403);
        $v = $this->validate([
            'invoice_id' => ['required', 'integer'],
            'amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'mode' => ['required', Rule::in(array_map(fn (PaymentMode $m): string => $m->value, PaymentMode::counter()))],
            'instrument_no' => ['nullable', 'string', 'max:64'],
            'remarks' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $payment = $record->counter($this->invoice((int) $v['invoice_id']), Money::fromRupees($v['amount']), PaymentMode::from($v['mode']),
                $v['instrument_no'] ?? null, $this->reference, $this->actor(), $v['remarks'] ?? null);
        } catch (DomainException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        $this->dispatch('close-modal', name: self::COLLECT);
        Toast::success($payment->amount_paise->format().' received. Receipt '.$payment->receipt()->value('receipt_no').'.', $this);
    }

    public function startConcession(): void
    {
        abort_unless($this->canRequestConcession(), 403);
        $this->resetValidation();
        $this->reset('concession_type', 'concession_value', 'concession_reason');
        $this->concession_kind = 'amount';
        $this->dispatch('open-modal', name: self::CONCESSION);
    }

    public function requestConcession(ConcessionService $concessions): void
    {
        abort_unless($this->canRequestConcession(), 403);
        $v = $this->validate([
            'concession_type' => ['required', Rule::enum(ConcessionType::class)],
            'concession_kind' => ['required', Rule::in(['amount', 'percent'])],
            'concession_value' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'concession_reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [], ['concession_type' => 'type', 'concession_value' => 'value', 'concession_reason' => 'reason']);

        $invoice = $this->openInvoices()->first();
        $yearId = $invoice !== null ? $invoice->academic_year_id : AcademicYear::current()?->id;
        $value = $this->money($v['concession_value']);

        try {
            abort_if($yearId === null, 422, 'No academic year.');
            $concessions->request($this->student(), $yearId, ConcessionType::from($v['concession_type']),
                $v['concession_kind'] === 'amount' ? $value : null, $v['concession_kind'] === 'percent' ? $value->paise : null,
                $v['concession_reason'], $this->actor(), $invoice);
        } catch (DomainException $e) {
            $this->addError('concession_value', $e->getMessage());

            return;
        }

        $this->dispatch('close-modal', name: self::CONCESSION);
        Toast::success('Concession requested. An Admin will review it.', $this);
    }

    public function startRefund(int $paymentId): void
    {
        abort_unless($this->actor()->can('fees.refund.request'), 403);
        $payment = $this->payment($paymentId);
        $this->resetValidation();
        $this->refundPaymentId = $payment->id;
        $this->refund_amount = $payment->refundable()->toDecimal();
        $this->refund_reason = '';
        $this->dispatch('open-modal', name: self::REFUND);
    }

    public function requestRefund(RefundService $refunds): void
    {
        abort_unless($this->actor()->can('fees.refund.request'), 403);
        $v = $this->validate([
            'refund_amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/'],
            'refund_reason' => ['required', 'string', 'min:5', 'max:500'],
        ], [], ['refund_amount' => 'amount', 'refund_reason' => 'reason']);

        try {
            $refunds->request($this->payment((int) $this->refundPaymentId), Money::fromRupees($v['refund_amount']), $v['refund_reason'], $this->actor());
        } catch (DomainException $e) {
            $this->addError('refund_amount', $e->getMessage());

            return;
        }

        $this->dispatch('close-modal', name: self::REFUND);
        Toast::success('Refund requested. An Admin will review it.', $this);
    }

    public function startWaive(int $installmentId): void
    {
        abort_unless($this->actor()->can('fees.concession.approve'), 403);
        $this->waiveInstallmentId = $this->installment($installmentId)->id;
        $this->waive_reason = '';
        $this->resetValidation();
        $this->dispatch('open-modal', name: self::WAIVE);
    }

    public function waive(FeeLedgerService $ledger): void
    {
        abort_unless($this->actor()->can('fees.concession.approve'), 403);
        $this->validate(['waive_reason' => ['required', 'string', 'min:5', 'max:500']], [], ['waive_reason' => 'reason']);

        try {
            $ledger->waiveFine($this->installment((int) $this->waiveInstallmentId), $this->waive_reason, $this->actor());
        } catch (DomainException $e) {
            $this->addError('waive_reason', $e->getMessage());

            return;
        }

        $this->dispatch('close-modal', name: self::WAIVE);
        Toast::success('Fine waived.', $this);
    }

    private function canRequestConcession(): bool
    {
        return $this->actor()->canAny(['fees.collect', 'fees.concession.approve']);
    }

    private function money(string $value): Money
    {
        try {
            return Money::fromRupees($value);
        } catch (InvalidArgumentException) {
            return Money::zero();
        }
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    private function student(): Student
    {
        return Student::query()->findOrFail($this->studentId);
    }

    private function invoice(int $id): StudentFee
    {
        return StudentFee::query()->with('installments')->where('student_id', $this->studentId)->findOrFail($id);
    }

    private function payment(int $id): Payment
    {
        return Payment::query()->where('student_id', $this->studentId)->findOrFail($id);
    }

    private function installment(int $id): FeeInstallment
    {
        return FeeInstallment::query()->whereHas('invoice', fn ($q) => $q->where('student_id', $this->studentId))->findOrFail($id);
    }

    /** @return Collection<int, StudentFee> */
    private function openInvoices(): Collection
    {
        return StudentFee::query()->with('installments')->where('student_id', $this->studentId)
            ->whereIn('status', [FeeStatus::Pending, FeeStatus::Partial, FeeStatus::Overdue])->orderBy('id')->get();
    }

    public function render(OnlinePaymentService $online): View
    {
        $student = Student::query()->with(['user:id,name', 'course:id,code', 'division.course:id,code', 'division.semester:id,number'])->findOrFail($this->studentId);
        $invoices = StudentFee::query()->with(['installments', 'items.head:id,name', 'structure:id,name', 'academicYear:id,name'])
            ->where('student_id', $student->id)->orderByDesc('academic_year_id')->orderBy('id')->get();
        $payments = Payment::query()->with(['receipt', 'collector:id,name', 'invoice:id,invoice_no', 'refunds.creditNote'])
            ->where('student_id', $student->id)->where('status', '!=', PaymentStatus::Initiated)->latest('id')->get();

        return view('livewire.fees.ledger', [
            'student' => $student,
            'invoices' => $invoices,
            'open' => $invoices->filter(fn (StudentFee $f): bool => in_array($f->status, [FeeStatus::Pending, FeeStatus::Partial, FeeStatus::Overdue], true)),
            'outstanding' => $invoices->reduce(fn (Money $sum, StudentFee $f): Money => $f->status === FeeStatus::Cancelled ? $sum : $sum->add($f->outstanding()), Money::zero()),
            'payments' => $payments,
            'concessions' => Concession::query()->with('approver:id,name')->where('student_id', $student->id)->latest('id')->get(),
            'modes' => collect(PaymentMode::counter())->mapWithKeys(fn (PaymentMode $m): array => [$m->value => $m->label()])->all(),
            'concessionTypes' => ConcessionType::options(),
            'canPay' => $this->actor()->can('pay', [StudentFee::class, $student]) && $online->available(),
            'refundPayment' => $this->refundPaymentId !== null ? $payments->firstWhere('id', $this->refundPaymentId) : null,
        ])->title('Fees — '.$student->user->name);
    }
}
