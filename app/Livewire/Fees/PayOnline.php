<?php

declare(strict_types=1);

namespace App\Livewire\Fees;

use App\Exceptions\Domain\DomainException;
use App\Models\StudentFee;
use App\Models\User;
use App\Services\Fees\FeeLedgerService;
use App\Services\Fees\OnlinePaymentService;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Student / parent pays online (Module 9): choose an amount up to what is
 * due → the server creates the gateway order → Razorpay checkout opens →
 * its result is posted to the callback route, which verifies the signature.
 */
final class PayOnline extends Component
{
    #[Locked]
    public int $invoiceId;

    public string $amount = '';

    public function mount(StudentFee $invoice, FeeLedgerService $ledger): void
    {
        $this->authorize('pay', [StudentFee::class, $invoice->student()->firstOrFail()]);
        $this->invoiceId = $invoice->id;

        $fee = DB::transaction(function () use ($ledger, $invoice): StudentFee {
            $fee = $ledger->lock($invoice);
            $ledger->recalculateFines($fee);
            $ledger->refresh($fee);

            return $fee;
        });
        $this->amount = $fee->outstanding()->toDecimal();
    }

    public function pay(OnlinePaymentService $online): void
    {
        $invoice = $this->invoice();
        $this->authorize('pay', [StudentFee::class, $invoice->student]);
        $this->validate(['amount' => ['required', 'regex:/^\d{1,8}(\.\d{1,2})?$/']]);

        try {
            $payment = $online->initiate($invoice, Money::fromRupees($this->amount), $this->actor());
        } catch (DomainException $e) {
            $this->addError('amount', $e->getMessage());

            return;
        }

        $this->dispatch('razorpay-open', options: [
            'key' => $online->keyId(),
            'order_id' => $payment->razorpay_order_id,
            'amount' => $payment->amount_paise->paise,
            'currency' => 'INR',
            'name' => (string) setting('college.name', config('app.name')),
            'description' => 'Fees — '.$invoice->invoice_no,
            'prefill' => ['name' => $invoice->student->user->name, 'email' => (string) $this->actor()->email],
        ]);
    }

    private function invoice(): StudentFee
    {
        return StudentFee::query()->with(['installments', 'student.user:id,name'])->findOrFail($this->invoiceId);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(OnlinePaymentService $online): View
    {
        $invoice = $this->invoice();

        return view('livewire.fees.pay', [
            'invoice' => $invoice,
            'outstanding' => $invoice->outstanding(),
            'available' => $online->available(),
        ])->title(__('Pay fees'));
    }
}
