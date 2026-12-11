<?php

declare(strict_types=1);

namespace App\Services\Fees\Gateways;

use App\Exceptions\Domain\PaymentGatewayException;
use Razorpay\Api\Api;
use Razorpay\Api\Order;
use Throwable;

/** Razorpay (test mode in development) via the official SDK; signatures are checked locally. */
final class RazorpayGateway implements PaymentGateway
{
    public function __construct(
        private readonly string $key,
        private readonly string $secret,
        private readonly string $webhookSecret,
    ) {}

    public function isConfigured(): bool
    {
        return $this->key !== '' && $this->secret !== '';
    }

    public function keyId(): string
    {
        return $this->key;
    }

    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array
    {
        try {
            $this->api();
            $order = (new Order)->create(['amount' => $amountPaise, 'currency' => 'INR', 'receipt' => $receipt, 'notes' => $notes]);

            return ['id' => (string) $order['id'], 'amount' => (int) $order['amount']];
        } catch (Throwable $e) {
            report($e);

            throw new PaymentGatewayException('The payment gateway is not reachable right now. Please try again.');
        }
    }

    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        return $this->secret !== '' && hash_equals(hash_hmac('sha256', $orderId.'|'.$paymentId, $this->secret), $signature);
    }

    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        return $this->webhookSecret !== '' && hash_equals(hash_hmac('sha256', $payload, $this->webhookSecret), $signature);
    }

    public function fetchOrder(string $orderId): array
    {
        try {
            $this->api();
            $order = (new Order)->fetch($orderId);
            $status = (string) $order['status'];
            $paymentId = null;

            if ($status === 'paid') {
                foreach ($order->payments()['items'] ?? [] as $payment) {
                    if (($payment['status'] ?? null) === 'captured') {
                        $paymentId = (string) $payment['id'];
                    }
                }
            }

            return ['status' => in_array($status, ['paid', 'attempted'], true) ? $status : 'created', 'payment_id' => $paymentId];
        } catch (Throwable $e) {
            report($e);

            throw new PaymentGatewayException('Could not check the order with the payment gateway.');
        }
    }

    /** Configures the SDK (it keeps the key statically) and checks it is set up. */
    private function api(): Api
    {
        if (! $this->isConfigured()) {
            throw new PaymentGatewayException('Online payment is not set up yet. Please pay at the accounts counter.');
        }

        return new Api($this->key, $this->secret);
    }
}
