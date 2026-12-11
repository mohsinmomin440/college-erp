<?php

declare(strict_types=1);

namespace App\Services\Fees\Gateways;

use App\Exceptions\Domain\PaymentGatewayException;

/**
 * The online payment provider (Razorpay in production, FakeGateway in tests).
 * Amounts are integer paise; the server decides the amount, never the browser.
 */
interface PaymentGateway
{
    public function isConfigured(): bool;

    /** Public key the checkout needs. */
    public function keyId(): string;

    /**
     * @param  array<string, string>  $notes
     * @return array{id: string, amount: int}
     *
     * @throws PaymentGatewayException
     */
    public function createOrder(int $amountPaise, string $receipt, array $notes = []): array;

    /** HMAC-SHA256 of "order_id|payment_id" with the key secret (checkout callback). */
    public function verifyPaymentSignature(string $orderId, string $paymentId, string $signature): bool;

    /** HMAC-SHA256 of the raw body with the webhook secret. */
    public function verifyWebhookSignature(string $payload, string $signature): bool;

    /**
     * Order state at the gateway, for abandoned-order cleanup.
     *
     * @return array{status: 'paid'|'attempted'|'created', payment_id: string|null}
     *
     * @throws PaymentGatewayException
     */
    public function fetchOrder(string $orderId): array;
}
