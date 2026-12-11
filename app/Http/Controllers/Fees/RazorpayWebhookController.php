<?php

declare(strict_types=1);

namespace App\Http\Controllers\Fees;

use App\Exceptions\Domain\FeeException;
use App\Http\Controllers\Controller;
use App\Services\Fees\OnlinePaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST /webhooks/razorpay (roadmap 9.1): no CSRF, rate-limited, signature
 * verified on the raw body, each event processed once.
 */
final class RazorpayWebhookController extends Controller
{
    public function __invoke(Request $request, OnlinePaymentService $online): JsonResponse
    {
        try {
            $result = $online->webhook($request->getContent(), (string) $request->header('X-Razorpay-Signature'), $request->header('X-Razorpay-Event-Id'));
        } catch (FeeException) {
            return response()->json(['status' => 'invalid signature'], 400);
        }

        return response()->json(['status' => $result]);
    }
}
