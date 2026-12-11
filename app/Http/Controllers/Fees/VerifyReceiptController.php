<?php

declare(strict_types=1);

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use Illuminate\Contracts\View\View;

/**
 * Public page behind the receipt's QR code. The link is signed, so receipt
 * ids cannot be guessed; it shows only what the paper receipt already shows,
 * with the name masked.
 */
final class VerifyReceiptController extends Controller
{
    public function __invoke(Receipt $receipt): View
    {
        $receipt->loadMissing(['payment.student.user:id,name', 'payment.invoice:id,invoice_no']);
        $name = $receipt->payment->student->user->name;

        return view('fees.verify', [
            'receipt' => $receipt,
            'maskedName' => collect(explode(' ', $name))->map(fn (string $p): string => mb_substr($p, 0, 1).str_repeat('•', max(0, mb_strlen($p) - 1)))->implode(' '),
            'refunded' => $receipt->payment->refunded_paise,
            'college' => (string) setting('college.name', config('app.name')),
        ]);
    }
}
