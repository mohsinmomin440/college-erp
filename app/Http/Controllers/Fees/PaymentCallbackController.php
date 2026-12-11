<?php

declare(strict_types=1);

namespace App\Http\Controllers\Fees;

use App\Exceptions\Domain\FeeException;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\StudentFee;
use App\Services\Fees\OnlinePaymentService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Razorpay checkout success: verify the signature, then capture (Module 9 step 3). */
final class PaymentCallbackController extends Controller
{
    public function __invoke(Request $request, OnlinePaymentService $online): RedirectResponse
    {
        $data = $request->validate([
            'razorpay_order_id' => ['required', 'string', 'max:64'],
            'razorpay_payment_id' => ['required', 'string', 'max:64'],
            'razorpay_signature' => ['required', 'string', 'max:128'],
        ]);

        $payment = Payment::query()->with('student')->where('razorpay_order_id', $data['razorpay_order_id'])->first();
        abort_if($payment === null, 404);
        Gate::authorize('pay', [StudentFee::class, $payment->student]);

        try {
            $payment = $online->confirm($data['razorpay_order_id'], $data['razorpay_payment_id'], $data['razorpay_signature']);
            Toast::success('Payment of '.$payment->amount_paise->format().' received. Your receipt is ready.');
        } catch (FeeException $e) {
            Toast::error($e->getMessage());
        }

        return redirect()->route('fees.student', $payment->student_id);
    }
}
