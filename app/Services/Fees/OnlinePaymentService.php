<?php

declare(strict_types=1);

namespace App\Services\Fees;

use App\Actions\Fees\RecordPaymentAction;
use App\Enums\PaymentMode;
use App\Enums\PaymentStatus;
use App\Exceptions\Domain\FeeException;
use App\Exceptions\Domain\PaymentGatewayException;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Fees\Gateways\PaymentGateway;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Online fees (Module 9, Razorpay):
 *  1. initiate: the server fixes the amount (≤ outstanding), creates the order and an "initiated" payment;
 *  2. callback: the checkout's signature is verified before anything is captured;
 *  3. webhook: the source of truth — signature verified, event id stored once
 *     (webhook_events unique), processed once;
 *  4. abandoned orders are checked with the gateway and closed.
 * Callback and webhook may arrive in either order: the second is a no-op.
 */
final class OnlinePaymentService
{
    public function __construct(
        private readonly PaymentGateway $gateway,
        private readonly FeeLedgerService $ledger,
        private readonly RecordPaymentAction $record,
    ) {}

    public function available(): bool
    {
        return $this->gateway->isConfigured();
    }

    public function keyId(): string
    {
        return $this->gateway->keyId();
    }

    /**
     * @throws FeeException|PaymentGatewayException
     */
    public function initiate(StudentFee $fee, Money $amount, User $actor): Payment
    {
        if (! $this->gateway->isConfigured()) {
            throw new PaymentGatewayException('Online payment is not set up yet. Please pay at the accounts counter.');
        }

        DB::transaction(function () use ($fee, $amount): void {
            $locked = $this->ledger->lock($fee);
            $this->record->assertOpen($locked);
            $this->ledger->recalculateFines($locked);
            $this->ledger->refresh($locked);
            $this->record->assertWithinOutstanding($locked, $amount);
        });

        $reference = (string) Str::uuid();
        $order = $this->gateway->createOrder($amount->paise, Str::limit($reference, 40, ''), ['invoice' => $fee->invoice_no]);

        return Payment::query()->create([
            'student_fee_id' => $fee->id,
            'student_id' => $fee->student_id,
            'mode' => PaymentMode::Online,
            'amount_paise' => $amount,
            'status' => PaymentStatus::Initiated,
            'reference_no' => $reference,
            'razorpay_order_id' => $order['id'],
            'initiated_by' => $actor->id,
        ]);
    }

    /**
     * Checkout success callback. Nothing is captured unless the signature matches.
     *
     * @throws FeeException
     */
    public function confirm(string $orderId, string $paymentId, string $signature): Payment
    {
        $payment = Payment::query()->where('razorpay_order_id', $orderId)->first();

        if ($payment === null || ! $this->gateway->verifyPaymentSignature($orderId, $paymentId, $signature)) {
            Log::channel('payments')->warning('Rejected payment callback: bad signature or unknown order', ['order_id' => $orderId, 'payment_id' => $paymentId]);

            throw new FeeException('The payment could not be verified. If money was deducted, it will be confirmed automatically within a few minutes.');
        }

        return $this->capture($payment, $paymentId, $signature);
    }

    /**
     * Webhook entry. Returns what happened: processed | duplicate | ignored.
     *
     * @throws FeeException on a bad signature (the controller answers 400)
     */
    public function webhook(string $body, string $signature, ?string $eventId): string
    {
        if (! $this->gateway->verifyWebhookSignature($body, $signature)) {
            Log::channel('payments')->warning('Rejected webhook: bad signature');

            throw new FeeException('Invalid webhook signature.');
        }

        /** @var array<string, mixed> $payload */
        $payload = json_decode($body, true) ?: [];
        $event = (string) ($payload['event'] ?? 'unknown');
        $eventId = $eventId !== null && $eventId !== '' ? $eventId : hash('sha256', $body);
        Log::channel('payments')->info('Webhook received', ['event' => $event, 'event_id' => $eventId, 'payload' => $payload]);

        WebhookEvent::query()->insertOrIgnore([
            'provider' => 'razorpay', 'event_id' => $eventId, 'event' => Str::limit($event, 60, ''),
            'payload' => json_encode($payload), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return DB::transaction(function () use ($eventId, $event, $payload): string {
            /** @var WebhookEvent $stored */
            $stored = WebhookEvent::query()->where('provider', 'razorpay')->where('event_id', $eventId)->lockForUpdate()->firstOrFail();

            if ($stored->processed_at !== null) {
                return 'duplicate';
            }

            $entity = (array) data_get($payload, 'payload.payment.entity', []);
            $payment = isset($entity['order_id']) ? Payment::query()->where('razorpay_order_id', (string) $entity['order_id'])->first() : null;
            $result = 'ignored';

            if ($payment !== null && in_array($event, ['payment.captured', 'order.paid'], true)) {
                $this->capture($payment, (string) $entity['id']);
                $result = 'processed';
            } elseif ($payment !== null && $event === 'payment.failed') {
                $this->fail($payment);
                $result = 'processed';
            }

            $stored->forceFill(['processed_at' => now()])->save();

            return $result;
        });
    }

    /** Mark the gateway's money as received: idempotent, safe in any order. */
    public function capture(Payment $payment, string $gatewayPaymentId, ?string $signature = null): Payment
    {
        return DB::transaction(function () use ($payment, $gatewayPaymentId, $signature): Payment {
            $fee = $this->ledger->lock($payment->student_fee_id); // invoice first, then payment: same order everywhere
            /** @var Payment $payment */
            $payment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();

            if (in_array($payment->status, [PaymentStatus::Captured, PaymentStatus::Refunded], true)) {
                return $payment; // the callback or the webhook got here first
            }

            $payment->forceFill([
                'status' => PaymentStatus::Captured,
                'razorpay_payment_id' => $gatewayPaymentId,
                'razorpay_signature' => $signature,
                'paid_at' => now(),
            ])->save();

            $this->ledger->recalculateFines($fee);
            $this->record->settle($fee, $payment, $payment->amount_paise);
            Log::channel('payments')->info('Online payment captured', ['payment' => $payment->id, 'order_id' => $payment->razorpay_order_id]);

            return $payment;
        });
    }

    public function fail(Payment $payment): void
    {
        Payment::query()->whereKey($payment->id)->where('status', PaymentStatus::Initiated)->update(['status' => PaymentStatus::Failed, 'updated_at' => now()]);
    }

    /**
     * Initiated orders older than fees.online_expiry_minutes: captured at the
     * gateway → capture here; otherwise → failed. Returns how many were closed.
     */
    public function expireAbandoned(): int
    {
        $cutoff = now()->subMinutes((int) setting('fees.online_expiry_minutes', 30));
        $closed = 0;

        foreach (Payment::query()->where('status', PaymentStatus::Initiated)->where('created_at', '<', $cutoff)->whereNotNull('razorpay_order_id')->get() as $payment) {
            try {
                $order = $this->gateway->fetchOrder((string) $payment->razorpay_order_id);
            } catch (PaymentGatewayException) {
                continue; // try again next run
            }

            if ($order['status'] === 'paid' && $order['payment_id'] !== null) {
                $this->capture($payment, $order['payment_id']);
            } else {
                $this->fail($payment);
            }

            $closed++;
        }

        return $closed;
    }
}
