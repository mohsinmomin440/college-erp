<?php

declare(strict_types=1);

use App\Actions\Fees\GenerateInvoicesAction;
use App\Actions\Fees\RecordPaymentAction;
use App\Enums\ApprovalStatus;
use App\Enums\ConcessionType;
use App\Enums\FeeStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Enums\ReceiptType;
use App\Enums\RoleName;
use App\Exceptions\Domain\FeeException;
use App\Jobs\RecalculateFinesJob;
use App\Jobs\SendFeeRemindersJob;
use App\Livewire\Fees\FeeApprovals;
use App\Livewire\Fees\FeeHeadIndex;
use App\Livewire\Fees\FeeReports;
use App\Livewire\Fees\FeeStructureEditor;
use App\Livewire\Fees\FeeStructureIndex;
use App\Livewire\Fees\StudentLedger;
use App\Models\Concession;
use App\Models\FeeHead;
use App\Models\FeeInstallment;
use App\Models\FeeStructure;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\StudentFee;
use App\Notifications\FeeDueReminderNotification;
use App\Services\Fees\ConcessionService;
use App\Services\Fees\FeeLedgerService;
use App\Services\Fees\FeeReportService;
use App\Services\Fees\RefundService;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    $this->f = feeSetup();
    $this->concessions = app(ConcessionService::class);
    $this->refunds = app(RefundService::class);
    $this->pay = fn (int $paise, string $ref) => app(RecordPaymentAction::class)->counter($this->f->invoice, Money::ofPaise($paise), PaymentMode::Cash, null, $ref, $this->f->accountant);
    $this->installments = fn () => FeeInstallment::query()->where('student_fee_id', $this->f->invoice->id)->orderBy('sequence')->get();
});

// ── Concessions ────────────────────────────────────────────────────────────

it('applies an approved concession after a part payment over what is still due', function (): void {
    ($this->pay)(2500000, 'r1'); // #1 paid
    $concession = $this->concessions->request($this->f->student, $this->f->year->id, ConcessionType::Scholarship, null, 1000, 'Merit scholarship', $this->f->accountant);

    $this->concessions->decide($concession, true, $this->f->admin);
    [$first, $second] = ($this->installments)()->all();

    expect($concession->fresh())->status->toBe(ApprovalStatus::Approved)->applied_paise->paise->toBe(500000)
        ->and($first->amount_paise->paise)->toBe(2500000)
        ->and($second->amount_paise->paise)->toBe(2000000)
        ->and($this->f->invoice->fresh())->concession_paise->paise->toBe(500000)->net_paise->paise->toBe(4500000);
});

it('spreads a concession over unpaid installments and caps it at the principal due', function (): void {
    $big = $this->concessions->request($this->f->student, $this->f->year->id, ConcessionType::Waiver, Money::ofPaise(9000000), null, 'Full waiver case', $this->f->accountant);
    $this->concessions->decide($big, true, $this->f->admin);

    expect($big->fresh()->applied_paise->paise)->toBe(5000000)
        ->and($this->f->invoice->fresh())->status->toBe(FeeStatus::Paid)->net_paise->paise->toBe(0);
});

it('holds an approved concession until the invoice is generated', function (): void {
    $student = $this->f->students->last();
    $c = $this->concessions->request($student, $this->f->year->id, ConcessionType::Sibling, Money::ofPaise(300000), null, 'Sibling studying here', $this->f->accountant);
    $this->concessions->decide($c, true, $this->f->admin);
    expect($c->fresh()->student_fee_id)->toBeNull();

    $invoice = app(GenerateInvoicesAction::class)->forStudent($student, $this->f->structure);
    expect($invoice->fresh()->net_paise->paise)->toBe(4700000)->and($c->fresh()->student_fee_id)->toBe($invoice->id);
});

it('validates concession requests and decisions', function (): void {
    expect(fn () => $this->concessions->request($this->f->student, $this->f->year->id, ConcessionType::Waiver, Money::ofPaise(100), 500, 'both given', $this->f->accountant))->toThrow(FeeException::class, 'either')
        ->and(fn () => $this->concessions->request($this->f->student, $this->f->year->id, ConcessionType::Waiver, null, 10001, 'too much here', $this->f->accountant))->toThrow(FeeException::class, '100%');

    $c = $this->concessions->request($this->f->student, $this->f->year->id, ConcessionType::Waiver, Money::ofPaise(100), null, 'Valid reason', $this->f->accountant);
    expect(fn () => $this->concessions->decide($c, false, $this->f->admin))->toThrow(FeeException::class, 'reason');
    $this->concessions->decide($c, false, $this->f->admin, 'Not eligible');
    expect(fn () => $this->concessions->decide($c->fresh(), true, $this->f->admin))->toThrow(FeeException::class, 'already');
});

it('requests from the ledger and decides on the approvals page (Admin only)', function (): void {
    Livewire::actingAs($this->f->accountant)->test(StudentLedger::class, ['student' => $this->f->student])
        ->call('startConcession')->set('concession_type', 'scholarship')->set('concession_kind', 'percent')
        ->set('concession_value', '10')->set('concession_reason', 'Merit list rank 3')->call('requestConcession')->assertHasNoErrors();
    $c = Concession::query()->sole();
    expect($c->percent_bp)->toBe(1000)->and($c->student_fee_id)->toBe($this->f->invoice->id);

    Livewire::actingAs($this->f->accountant)->test(FeeApprovals::class)->assertForbidden();
    Livewire::actingAs($this->f->admin)->test(FeeApprovals::class)->assertSee('Merit list rank 3')
        ->call('decideConcession', $c->id, true)->assertDispatched('toast', type: 'success');
    expect($this->f->invoice->fresh()->net_paise->paise)->toBe(4500000);
});

// ── Refunds ────────────────────────────────────────────────────────────────

it('refunds by reversing the latest installment first and issues a credit note', function (): void {
    $payment = ($this->pay)(3000000, 'r1'); // #1 full, #2 ₹5,000
    $refund = $this->refunds->request($payment, Money::ofPaise(1000000), 'Student withdrew', $this->f->accountant);

    expect(fn () => $this->refunds->request($payment, Money::ofPaise(2500000), 'Second request', $this->f->accountant))->toThrow(FeeException::class, 'at most ₹20,000.00');

    $this->refunds->decide($refund, true, $this->f->admin);
    [$first, $second] = ($this->installments)()->all();

    expect($second->paid_paise->paise)->toBe(0)->and($first->paid_paise->paise)->toBe(2000000)
        ->and($payment->fresh())->refunded_paise->paise->toBe(1000000)->status->toBe(PaymentStatus::Captured)
        ->and(Receipt::query()->where('type', ReceiptType::CreditNote)->sole()->receipt_no)->toBe('CN/2026-27/000001')
        ->and($this->f->invoice->fresh()->paid_paise->paise)->toBe(2000000)
        ->and(app(FeeReportService::class)->reconciliation(today(), today()))->matches->toBeTrue()->refunded->toBe(1000000);
});

it('marks a fully refunded payment and refuses refund requests on failed payments', function (): void {
    $payment = ($this->pay)(100000, 'r1');
    $this->refunds->decide($this->refunds->request($payment, Money::ofPaise(100000), 'Paid twice', $this->f->accountant), true, $this->f->admin);

    expect($payment->fresh()->status)->toBe(PaymentStatus::Refunded)
        ->and(fn () => $this->refunds->request($payment->fresh(), Money::ofPaise(1), 'again please', $this->f->accountant))->toThrow(FeeException::class);

    $r = $this->refunds->request(($this->pay)(100000, 'r2'), Money::ofPaise(50000), 'Some reason', $this->f->accountant);
    expect(fn () => $this->refunds->decide($r, false, $this->f->admin))->toThrow(FeeException::class, 'reason');
});

it('lets only Accounts request refunds', function (): void {
    $payment = ($this->pay)(100000, 'r1');

    Livewire::actingAs($this->f->accountant)->test(StudentLedger::class, ['student' => $this->f->student])
        ->call('startRefund', $payment->id)->assertSet('refund_amount', '1000.00')
        ->set('refund_reason', 'Excess paid')->call('requestRefund')->assertHasNoErrors();
    Livewire::actingAs($this->f->admin)->test(StudentLedger::class, ['student' => $this->f->student])->call('startRefund', $payment->id)->assertForbidden();
    expect(Refund::query()->count())->toBe(1);
});

// ── Setup pages ────────────────────────────────────────────────────────────

it('builds a structure in the editor with exact rupees and percentages', function (): void {
    $heads = FeeHead::factory()->count(2)->create();

    Livewire::actingAs($this->f->admin)->test(FeeStructureEditor::class)
        ->set('course_id', (string) $this->f->course->id)->set('semester_id', (string) $this->f->semester->id)
        ->set('name', 'Sem 1 fees')
        ->set('items', [['fee_head_id' => (string) $heads[0]->id, 'amount' => '30000.50'], ['fee_head_id' => (string) $heads[1]->id, 'amount' => '5000']])
        ->set('installments', [['percent' => '33.33', 'due_date' => '2026-07-15'], ['percent' => '66.66', 'due_date' => '2026-12-15']])
        ->call('save')->assertHasErrors('form') // 99.99%
        ->set('installments.1.percent', '66.67')->set('installments.1.due_date', '2026-07-01')
        ->call('save')->assertHasErrors('form') // dates out of order
        ->set('installments.1.due_date', '2026-12-15')->call('save')->assertHasNoErrors();

    $structure = FeeStructure::query()->where('name', 'Sem 1 fees')->sole();
    expect($structure->items()->sum('amount_paise'))->toEqual(3500050)
        ->and($structure->installments()->pluck('percent_bp')->all())->toBe([3333, 6667]);

    Livewire::actingAs($this->f->admin)->test(FeeStructureEditor::class)
        ->set('course_id', (string) $this->f->course->id)->set('semester_id', (string) $this->f->semester->id)->set('name', 'Duplicate')
        ->set('items', [['fee_head_id' => (string) $heads[0]->id, 'amount' => '1']])->set('installments', [['percent' => '100', 'due_date' => '2026-07-15']])
        ->call('save')->assertHasErrors('form');
});

it('locks the scope of a structure that has invoices and refuses deleting it', function (): void {
    $structure = $this->f->structure->load(['items', 'installments']);

    Livewire::actingAs($this->f->admin)->test(FeeStructureEditor::class, ['structure' => $structure])
        ->assertSee('Invoices were generated')
        ->set('category', 'sc')->call('save')->assertHasErrors('form')
        ->set('category', '')->set('name', 'Renamed')->call('save')->assertHasNoErrors();
    Livewire::actingAs($this->f->admin)->test(FeeStructureIndex::class)->call('delete', $structure->id)->assertDispatched('toast', type: 'error');
    expect(FeeStructure::query()->find($structure->id))->not->toBeNull();
});

it('previews and generates invoices from the structure list', function (): void {
    Livewire::actingAs($this->f->admin)->test(FeeStructureIndex::class)
        ->assertSee('BCA fees')
        ->call('preview', $this->f->structure->id)->assertSee('will get a new invoice')
        ->call('generate')->assertDispatched('toast', type: 'success');

    expect(StudentFee::query()->count())->toBe(2);
    Livewire::actingAs($this->f->accountant)->test(FeeStructureIndex::class)->assertOk()->call('preview', $this->f->structure->id)->assertForbidden();
});

it('manages fee heads (Admin edits, Accountant views)', function (): void {
    Livewire::actingAs($this->f->admin)->test(FeeHeadIndex::class)->call('create')
        ->set('form.name', 'Transport')->set('form.is_refundable', true)->call('save')->assertHasNoErrors();
    expect(FeeHead::query()->where('name', 'Transport')->sole()->is_refundable)->toBeTrue();

    Livewire::actingAs($this->f->accountant)->test(FeeHeadIndex::class)->assertSee('Transport')->call('create')->assertForbidden();
    $this->actingAs(userWithRole(RoleName::Faculty))->get(route('fees.heads'))->assertForbidden();
});

// ── Reports & reminders ────────────────────────────────────────────────────

it('reports collection, defaulters with aging, head-wise and forecast', function (): void {
    ($this->pay)(1000000, 'r1');
    $this->travelTo(Carbon::parse('2026-08-15')); // #1 overdue 45 days
    app(RecalculateFinesJob::class)->handle(app(FeeLedgerService::class));
    $reports = app(FeeReportService::class);

    expect($reports->collection(Carbon::parse('2026-06-15'), Carbon::parse('2026-06-15')))->paise->toBe(1000000)->count->toBe(1)
        ->and($reports->defaulters()->sole())->days->toBe(45)->bucket->toBe('31–60 days')
        ->and($reports->headWise($this->f->year->id)[0])->billed->toBe(5000000)->collected->toBe(1000000)
        ->and(collect($reports->forecast())->pluck('label')->all())->toBe(['Overdue', 'January 2027']);

    Livewire::actingAs($this->f->accountant)->test(FeeReports::class)
        ->set('tab', 'defaulters')->assertSee('F001')->assertSee('31–60 days')
        ->call('exportDefaulters')->assertFileDownloaded('defaulters-2026-08-15.xlsx');
    Livewire::actingAs($this->f->accountant)->withQueryParams(['from' => '2026-06-15', 'to' => '2026-06-15'])->test(FeeReports::class)
        ->assertSee('₹10,000.00')->call('exportCollection')->assertFileDownloaded();
    Livewire::actingAs($this->f->accountant)->test(FeeReports::class)->set('tab', 'reconciliation')->assertSee('Reconciliation');
    $this->actingAs($this->f->student->user)->get(route('fees.reports'))->assertForbidden();
});

it('reminds 3 days before and on the due date, once a day', function (): void {
    Notification::fake();
    $this->travelTo(Carbon::parse('2026-06-28 08:00'));
    (new SendFeeRemindersJob)->handle();
    (new SendFeeRemindersJob)->handle();
    Notification::assertSentToTimes($this->f->student->user, FeeDueReminderNotification::class, 1);

    $this->travelTo(Carbon::parse('2026-07-01 08:00'));
    (new SendFeeRemindersJob)->handle();
    Notification::assertSentToTimes($this->f->student->user, FeeDueReminderNotification::class, 2);

    ($this->pay)(2500000, 'r1');
    $this->travelTo(Carbon::parse('2026-12-29 08:00')); // #2 in 3 days
    (new SendFeeRemindersJob)->handle();
    Notification::assertSentToTimes($this->f->student->user, FeeDueReminderNotification::class, 3);
});
