<?php

declare(strict_types=1);

namespace App\Services\Fees\Gateways;

/**
 * In-memory gateway for tests (roadmap 11: "payment flow with FakeGateway").
 * Uses the same signature scheme as Razorpay, with fixed test secrets.
 */
final class FakeGateway implements PaymentGateway
{
    public const SECRET = 'fake-key-secret';

    public const WEBHOOK_SECRET = 'fake-webhook-secret';

    /** @var array<string, array{amount: int, status: 'paid'|'attempted'|'created', payment_id: string|null}> */
    public array $orders = [];

    private int $counter = 0;

    public function isConfigured(): bool
    {
        return true;
    }

    public function keyId(): string
    {
        return 'rzp_test_fake';
    }

    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array
    {
        $id = 'order_fake'.(++$this->counter);
        $this->orders[$id] = ['amount' => $amountPaise, 'status' => 'created', 'payment_id' => null];

        return ['id' => $id, 'amount' => $amountPaise];
    }

    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool
    {
        return hash_equals(self::sign($orderId.'|'.$paymentId), $signature);
    }

    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        return hash_equals(hash_hmac('sha256', $payload, self::WEBHOOK_SECRET), $signature);
    }

    public function fetchOrder(string $orderId): array
    {
        $order = $this->orders[$orderId] ?? ['status' => 'created', 'payment_id' => null];

        return ['status' => $order['status'], 'payment_id' => $order['payment_id']];
    }

    /** Test helper: what the checkout would post back. */
    public static function sign(string $data): string
    {
        return hash_hmac('sha256', $data, self::SECRET);
    }
}
