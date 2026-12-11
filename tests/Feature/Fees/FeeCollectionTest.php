<?php

declare(strict_types=1);

use App\Actions\Fees\GenerateInvoicesAction;
use App\Actions\Fees\RecordPaymentAction;
use App\Enums\FeeStatus;
use App\Enums\PaymentMode;
use App\Enums\RoleName;
use App\Enums\StudentCategory;
use App\Enums\UserStatus;
use App\Events\PaymentRecorded;
use App\Events\StudentAdmitted;
use App\Exceptions\Domain\FeeException;
use App\Jobs\RecalculateFinesJob;
use App\Livewire\Fees\StudentLedger;
use App\Models\FeeInstallment;
use App\Models\FeeStructure;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\StudentFee;
use App\Notifications\PaymentReceivedNotification;
use App\Services\Fees\FeeLedgerService;
use App\Services\Fees\ReceiptService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    $this->f = feeSetup();
    $this->record = app(RecordPaymentAction::class);
    $this->pay = fn (int $paise, ?StudentFee $invoice = null, ?string $reference = null) => $this->record->counter(
        $invoice ?? $this->f->invoice, Money::ofPaise($paise), PaymentMode::Cash, null, $reference ?? (string) Str::uuid(), $this->f->accountant);
    $this->installments = fn () => FeeInstallment::query()->where('student_fee_id', $this->f->invoice->id)->orderBy('sequence')->get();
});

// ── Invoices ───────────────────────────────────────────────────────────────

it('generates an invoice from the structure, split into installments', function (): void {
    $invoice = $this->f->invoice->fresh();
    [$first, $second] = ($this->installments)()->all();

    expect($invoice->invoice_no)->toBe('INV/2026-27/000001')
        ->and($invoice->gross_paise->paise)->toBe(5000000)->and($invoice->net_paise->paise)->toBe(5000000)
        ->and($invoice->status)->toBe(FeeStatus::Pending)
        ->and($first->amount_paise->paise)->toBe(2500000)->and($first->due_date->toDateString())->toBe('2026-07-01')
        ->and($second->amount_paise->paise)->toBe(2500000)->and($second->due_date->toDateString())->toBe('2027-01-01');
});

it('is idempotent and gives each student the most specific structure', function (): void {
    $action = app(GenerateInvoicesAction::class);
    [$a, $b] = $this->f->students->all();
    $b->forceFill(['category' => StudentCategory::Sc])->save();
    $sc = FeeStructure::factory()->withPlan([1000000], ['2026-07-01' => 10000])->create([
        'academic_year_id' => $this->f->year->id, 'course_id' => $this->f->course->id, 'category' => StudentCategory::Sc,
    ]);

    expect($action->forStructure($this->f->structure))->toBe(['created' => 0, 'skipped' => 1]) // only A; B is SC
        ->and($action->forStructure($sc))->toBe(['created' => 1, 'skipped' => 0])
        ->and($action->forStructure($sc))->toBe(['created' => 0, 'skipped' => 1])
        ->and(StudentFee::query()->where('student_id', $b->id)->sole()->fee_structure_id)->toBe($sc->id)
        ->and(StudentFee::query()->count())->toBe(2);
});

it('starts past due dates today and leaves existing invoices alone when the structure changes', function (): void {
    $this->travelTo(Carbon::parse('2026-08-10'));
    $late = app(GenerateInvoicesAction::class)->forStudent($this->f->students->last(), $this->f->structure);

    expect($late->installments->first()->due_date->toDateString())->toBe('2026-08-10');

    $this->f->structure->items()->update(['amount_paise' => 9900000]);
    expect($this->f->invoice->fresh()->gross_paise->paise)->toBe(5000000);
});

// ── Counter collection (mandatory 5) ───────────────────────────────────────

it('allocates fine → oldest installment → next and rejects overpayment (Appendix D, mandatory 5)', function (): void {
    $this->travelTo(Carbon::parse('2026-08-23')); // 53 days late, 3 grace → 50 × ₹10 = ₹500 fine on #1
    Event::fake([PaymentRecorded::class]);

    expect(fn () => ($this->pay)(6000000))->toThrow(FeeException::class, 'outstanding ₹50,500.00');

    $payment = ($this->pay)(2600000);
    [$first, $second] = ($this->installments)()->all();

    expect($first->status)->toBe(FeeStatus::Paid)->and($first->fine_paid_paise->paise)->toBe(50000)
        ->and($second->status)->toBe(FeeStatus::Partial)->and($second->principalDue()->paise)->toBe(2450000)
        ->and(PaymentAllocation::query()->where('payment_id', $payment->id)->orderBy('id')->get(['fee_installment_id', 'amount_paise', 'fine_paise'])
            ->map(fn ($a) => [$a->fee_installment_id, $a->amount_paise->paise, $a->fine_paise->paise])->all())
        ->toBe([[$first->id, 2500000, 50000], [$second->id, 50000, 0]])
        ->and($this->f->invoice->fresh())->status->toBe(FeeStatus::Partial)->paid_paise->paise->toBe(2550000);
    Event::assertDispatched(PaymentRecorded::class);
});

it('treats payment on the due date as on time', function (): void {
    $this->travelTo(Carbon::parse('2026-07-01 18:00'));
    ($this->pay)(2500000);

    expect(($this->installments)()->first())->status->toBe(FeeStatus::Paid)->fine_paise->paise->toBe(0);
});

it('rejects zero, a cancelled invoice and a missing cheque number', function (): void {
    expect(fn () => ($this->pay)(0))->toThrow(FeeException::class, 'more than zero')
        ->and(fn () => $this->record->counter($this->f->invoice, Money::ofPaise(100), PaymentMode::Cheque, ' ', 'ref-1', $this->f->accountant))->toThrow(FeeException::class, 'Cheque')
        ->and(fn () => $this->record->counter($this->f->invoice, Money::ofPaise(100), PaymentMode::Online, null, 'ref-2', $this->f->accountant))->toThrow(FeeException::class, 'gateway');

    $this->f->invoice->forceFill(['status' => FeeStatus::Cancelled])->save();
    expect(fn () => ($this->pay)(100))->toThrow(FeeException::class, 'cancelled');
});

it('records a retried form once (idempotency key)', function (): void {
    $first = ($this->pay)(100000, reference: 'same-key');
    $again = ($this->pay)(100000, reference: 'same-key');

    expect($again->id)->toBe($first->id)->and(Payment::query()->count())->toBe(1)
        ->and($this->f->invoice->fresh()->paid_paise->paise)->toBe(100000);
});

it('keeps totals right for two collections on the same student (mandatory 6)', function (): void {
    $stale = StudentFee::query()->findOrFail($this->f->invoice->id); // both counters opened the page with the same data

    DB::transaction(fn () => ($this->pay)(3000000, $stale));
    DB::transaction(fn () => ($this->pay)(2000000, $stale)); // re-reads the locked row, not the stale model

    expect($this->f->invoice->fresh())->paid_paise->paise->toBe(5000000)->status->toBe(FeeStatus::Paid)
        ->and(fn () => ($this->pay)(100, $stale))->toThrow(FeeException::class, 'Nothing is due');
    expect(Payment::query()->sum('amount_paise'))->toEqual(5000000);
});

// ── Fines (mandatory 8) ────────────────────────────────────────────────────

it('recalculates fines idempotently and stops after payment (mandatory 8)', function (): void {
    $this->travelTo(Carbon::parse('2026-07-14')); // 13 days late → 10 × ₹10
    foreach (range(1, 3) as $run) {
        (new RecalculateFinesJob)->handle(app(FeeLedgerService::class));
    }

    $first = ($this->installments)()->first();
    expect($first->fine_paise->paise)->toBe(10000)->and($first->status)->toBe(FeeStatus::Overdue)
        ->and($this->f->invoice->fresh()->status)->toBe(FeeStatus::Overdue);

    ($this->pay)(2510000); // fine + #1
    $this->travelTo(Carbon::parse('2026-09-30'));
    (new RecalculateFinesJob)->handle(app(FeeLedgerService::class));

    expect(($this->installments)()->first())->fine_paise->paise->toBe(10000)->status->toBe(FeeStatus::Paid);
});

it('caps the fine and lets an Admin waive it with a reason', function (): void {
    $this->travelTo(Carbon::parse('2028-01-01')); // ~550 days late: capped at ₹5,000
    (new RecalculateFinesJob)->handle(app(FeeLedgerService::class));
    $first = ($this->installments)()->first();
    expect($first->fine_paise->paise)->toBe(500000);

    expect(fn () => app(FeeLedgerService::class)->waiveFine($first, 'no', $this->f->admin))->toThrow(FeeException::class, 'reason');
    app(FeeLedgerService::class)->waiveFine($first, 'Hospitalised, certificate seen', $this->f->admin);

    $this->travelTo(Carbon::parse('2028-02-01'));
    (new RecalculateFinesJob)->handle(app(FeeLedgerService::class));
    expect(($this->installments)()->first())->fineDue()->paise->toBe(0)->fine_waived_by->toBe($this->f->admin->id);
});

// ── Receipts & notifications ───────────────────────────────────────────────

it('issues sequential receipts and mails the PDF to the student', function (): void {
    Notification::fake();
    ($this->pay)(100000);
    ($this->pay)(100000);

    expect(Receipt::query()->orderBy('id')->pluck('receipt_no')->all())->toBe(['REC/2026-27/000001', 'REC/2026-27/000002']);
    Notification::assertSentTo($this->f->student->user, PaymentReceivedNotification::class);
});

it('renders the receipt PDF with a QR verification link, for the right people only (403)', function (): void {
    $receipt = ($this->pay)(100000)->receipt()->firstOrFail();
    $this->f->student->user->forceFill(['status' => UserStatus::Active])->save();

    $this->actingAs($this->f->accountant)->get(route('fees.receipt', $receipt))->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->flushSession();
    $this->actingAs($this->f->student->user)->get(route('fees.receipt', $receipt))->assertOk();
    $this->flushSession();
    $other = $this->f->students->last();
    $other->user->forceFill(['status' => UserStatus::Active])->save();
    $this->actingAs($other->user)->get(route('fees.receipt', $receipt))->assertForbidden();
    $this->flushSession();
    $this->actingAs(facultyIn())->get(route('fees.receipt', $receipt))->assertForbidden();

    $url = app(ReceiptService::class)->verifyUrl($receipt);
    $this->get($url)->assertOk()->assertSee('REC/2026-27/000001')->assertSee('₹1,000.00')->assertDontSee($this->f->student->user->name);
    $this->get(route('receipts.verify', $receipt))->assertForbidden(); // unsigned
});

// ── Ledger page ────────────────────────────────────────────────────────────

it('lets the accountant collect from the ledger, once per form', function (): void {
    $component = Livewire::actingAs($this->f->accountant)->test(StudentLedger::class, ['student' => $this->f->student])
        ->assertSee('INV/2026-27/000001')->assertSee('₹50,000.00')
        ->call('startCollect')->assertSet('amount', '50000.00')
        ->set('amount', '60000')->call('collect')->assertHasErrors('amount')
        ->set('amount', '20000')->set('mode', 'upi')->call('collect')->assertHasErrors('amount') // UPI needs a reference
        ->set('instrument_no', 'UPI123')->call('collect')->assertHasNoErrors()->assertDispatched('toast', type: 'success');
    $component->call('collect'); // double click: same idempotency key

    expect(Payment::query()->sole())->amount_paise->paise->toBe(2000000)->instrument_no->toBe('UPI123')->collected_by->toBe($this->f->accountant->id);
});

it('shows the ledger to the student and parent, never to other students or faculty', function (): void {
    $this->f->student->user->forceFill(['status' => UserStatus::Active])->save();

    $this->actingAs($this->f->student->user)->followingRedirects()->get(route('fees.index'))->assertOk()->assertSee('INV/2026-27/000001');
    Livewire::actingAs($this->f->student->user)->test(StudentLedger::class, ['student' => $this->f->student])->call('startCollect')->assertForbidden();
    Livewire::actingAs($this->f->students->last()->user)->test(StudentLedger::class, ['student' => $this->f->student])->assertForbidden();
    Livewire::actingAs(facultyIn())->test(StudentLedger::class, ['student' => $this->f->student])->assertForbidden();
    $this->flushSession();
    $this->actingAs($this->f->accountant)->get(route('fees.index'))->assertRedirect(route('fees.invoices'));
    $this->actingAs($this->f->accountant)->get(route('fees.invoices'))->assertOk()->assertSee('F001');
});

it('generates an invoice when a student is admitted and a structure exists', function (): void {
    $student = Student::factory()->create(['division_id' => $this->f->division->id]);
    StudentAdmitted::dispatch($student);

    expect(StudentFee::query()->where('student_id', $student->id)->value('fee_structure_id'))->toBe($this->f->structure->id);
});

it('refuses collection for roles without fees.collect', function (): void {
    Livewire::actingAs(userWithRole(RoleName::Admin))->test(StudentLedger::class, ['student' => $this->f->student])->assertOk()->call('startCollect')->assertForbidden();
});
