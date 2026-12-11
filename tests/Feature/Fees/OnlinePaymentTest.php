<?php

declare(strict_types=1);

use App\Actions\Fees\RecordPaymentAction;
use App\Enums\ApprovalStatus;
use App\Enums\FeeStatus;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Enums\UserStatus;
use App\Exceptions\Domain\FeeException;
use App\Exceptions\Domain\PaymentGatewayException;
use App\Jobs\ExpireOnlinePaymentsJob;
use App\Livewire\Fees\PayOnline;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Receipt;
use App\Models\Refund;
use App\Models\WebhookEvent;
use App\Services\Fees\FeeReportService;
use App\Services\Fees\Gateways\FakeGateway;
use App\Services\Fees\Gateways\PaymentGateway;
use App\Services\Fees\Gateways\RazorpayGateway;
use App\Services\Fees\OnlinePaymentService;
use App\Support\Money;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function (): void {
    seedRoles();
    $this->f = feeSetup();
    $this->gateway = new FakeGateway;
    app()->instance(PaymentGateway::class, $this->gateway);
    $this->online = app(OnlinePaymentService::class);
    $this->student = $this->f->student->user;
    $this->student->forceFill(['status' => UserStatus::Active])->save();

    $this->webhook = function (string $event, Payment $payment, string $gatewayId, ?string $eventId = null, ?string $signature = null) {
        $body = json_encode(['event' => $event, 'payload' => ['payment' => ['entity' => [
            'id' => $gatewayId, 'order_id' => $payment->razorpay_order_id, 'amount' => $payment->amount_paise->paise, 'status' => 'captured',
        ]]]]);

        return $this->call('POST', route('webhooks.razorpay'), [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_RAZORPAY_SIGNATURE' => $signature ?? hash_hmac('sha256', (string) $body, FakeGateway::WEBHOOK_SECRET),
            'HTTP_X_RAZORPAY_EVENT_ID' => $eventId ?? 'evt_'.Str::random(8),
        ], (string) $body);
    };
});

it('creates a server-side order for at most the outstanding amount', function (): void {
    Livewire::actingAs($this->student)->test(PayOnline::class, ['invoice' => $this->f->invoice])
        ->assertSet('amount', '50000.00')
        ->set('amount', '60000')->call('pay')->assertHasErrors('amount')
        ->set('amount', '20000')->call('pay')->assertHasNoErrors()
        ->assertDispatched('razorpay-open', fn (string $name, array $params) => $params['options']['amount'] === 2000000
            && $params['options']['order_id'] === 'order_fake1' && $params['options']['key'] === 'rzp_test_fake');

    expect(Payment::query()->sole())->status->toBe(PaymentStatus::Initiated)->mode->toBe(PaymentMode::Online)
        ->and($this->gateway->orders['order_fake1']['amount'])->toBe(2000000);
});

it('captures after a valid callback signature and issues the receipt', function (): void {
    $payment = $this->online->initiate($this->f->invoice, Money::ofPaise(2500000), $this->student);

    $this->actingAs($this->student)->post(route('fees.pay.callback'), [
        'razorpay_order_id' => $payment->razorpay_order_id, 'razorpay_payment_id' => 'pay_1',
        'razorpay_signature' => FakeGateway::sign($payment->razorpay_order_id.'|pay_1'),
    ])->assertRedirect(route('fees.student', $this->f->student));

    expect($payment->fresh())->status->toBe(PaymentStatus::Captured)->razorpay_payment_id->toBe('pay_1')
        ->and($this->f->invoice->fresh()->paid_paise->paise)->toBe(2500000)
        ->and(Receipt::query()->sole()->payment_id)->toBe($payment->id);
});

it('rejects a callback with a bad signature (mandatory 7)', function (): void {
    $payment = $this->online->initiate($this->f->invoice, Money::ofPaise(2500000), $this->student);

    $this->actingAs($this->student)->post(route('fees.pay.callback'), [
        'razorpay_order_id' => $payment->razorpay_order_id, 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => 'forged',
    ])->assertRedirect();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Initiated)
        ->and($this->f->invoice->fresh()->paid_paise->paise)->toBe(0)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(fn () => $this->online->confirm($payment->razorpay_order_id, 'pay_1', FakeGateway::sign('other|pay_1')))->toThrow(FeeException::class);
});

it('processes a duplicate webhook once and rejects a bad webhook signature (mandatory 7)', function (): void {
    $payment = $this->online->initiate($this->f->invoice, Money::ofPaise(2500000), $this->student);

    ($this->webhook)('payment.captured', $payment, 'pay_9', signature: 'bad')->assertStatus(400);
    expect(WebhookEvent::query()->count())->toBe(0);

    ($this->webhook)('payment.captured', $payment, 'pay_9', 'evt_1')->assertOk()->assertJson(['status' => 'processed']);
    ($this->webhook)('payment.captured', $payment, 'pay_9', 'evt_1')->assertOk()->assertJson(['status' => 'duplicate']);

    expect(WebhookEvent::query()->sole()->processed_at)->not->toBeNull()
        ->and(Payment::query()->sole()->status)->toBe(PaymentStatus::Captured)
        ->and(Receipt::query()->count())->toBe(1)
        ->and($this->f->invoice->fresh()->paid_paise->paise)->toBe(2500000);
});

it('makes the second of callback and webhook a no-op, in either order', function (): void {
    $first = $this->online->initiate($this->f->invoice, Money::ofPaise(1000000), $this->student);
    $this->online->confirm($first->razorpay_order_id, 'pay_a', FakeGateway::sign($first->razorpay_order_id.'|pay_a'));
    ($this->webhook)('payment.captured', $first, 'pay_a')->assertOk(); // webhook after callback

    $second = $this->online->initiate($this->f->invoice, Money::ofPaise(1000000), $this->student);
    ($this->webhook)('order.paid', $second, 'pay_b')->assertOk();
    $this->online->confirm($second->razorpay_order_id, 'pay_b', FakeGateway::sign($second->razorpay_order_id.'|pay_b')); // callback after webhook

    expect($this->f->invoice->fresh()->paid_paise->paise)->toBe(2000000)
        ->and(Receipt::query()->count())->toBe(2)
        ->and(PaymentAllocation::query()->count())->toBe(2);
});

it('marks failed payments and closes abandoned orders after checking the gateway', function (): void {
    $failed = $this->online->initiate($this->f->invoice, Money::ofPaise(100000), $this->student);
    ($this->webhook)('payment.failed', $failed, 'pay_f')->assertOk();
    expect($failed->fresh()->status)->toBe(PaymentStatus::Failed);

    $abandoned = $this->online->initiate($this->f->invoice, Money::ofPaise(100000), $this->student);
    $paidLate = $this->online->initiate($this->f->invoice, Money::ofPaise(200000), $this->student);
    $this->gateway->orders[$paidLate->razorpay_order_id] = ['amount' => 200000, 'status' => 'paid', 'payment_id' => 'pay_late'];
    $fresh = $this->online->initiate($this->f->invoice, Money::ofPaise(100000), $this->student);

    $this->travel(31)->minutes();
    $recent = $this->online->initiate($this->f->invoice, Money::ofPaise(100000), $this->student);
    (new ExpireOnlinePaymentsJob)->handle($this->online);

    expect($abandoned->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($paidLate->fresh())->status->toBe(PaymentStatus::Captured)->razorpay_payment_id->toBe('pay_late')
        ->and($fresh->fresh()->status)->toBe(PaymentStatus::Failed)
        ->and($recent->fresh()->status)->toBe(PaymentStatus::Initiated);
});

it('keeps an online overpayment unallocated and raises a refund request', function (): void {
    $payment = $this->online->initiate($this->f->invoice, Money::ofPaise(5000000), $this->student);
    app(RecordPaymentAction::class)->counter($this->f->invoice, Money::ofPaise(1000000), PaymentMode::Cash, null, 'r1', $this->f->accountant);

    ($this->webhook)('payment.captured', $payment, 'pay_over')->assertOk();

    expect($this->f->invoice->fresh())->paid_paise->paise->toBe(5000000)->status->toBe(FeeStatus::Paid)
        ->and(Refund::query()->sole())->amount_paise->paise->toBe(1000000)->status->toBe(ApprovalStatus::Requested)
        ->and(app(FeeReportService::class)->reconciliation(today(), today())['matches'])->toBeTrue();
});

it('says online payment is unavailable without Razorpay keys', function (): void {
    app()->instance(PaymentGateway::class, new RazorpayGateway('', '', ''));

    expect(fn () => app(OnlinePaymentService::class)->initiate($this->f->invoice, Money::ofPaise(100), $this->student))->toThrow(PaymentGatewayException::class, 'not set up');
    Livewire::actingAs($this->student)->test(PayOnline::class, ['invoice' => $this->f->invoice])->assertSee('not set up yet');
});

it('lets only the student or their parent pay', function (): void {
    $other = $this->f->students->last()->user;
    $other->forceFill(['status' => UserStatus::Active])->save();

    Livewire::actingAs($other)->test(PayOnline::class, ['invoice' => $this->f->invoice])->assertForbidden();
    $this->actingAs($this->f->accountant)->get(route('fees.pay', $this->f->invoice))->assertForbidden();
});
