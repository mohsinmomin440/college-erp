<?php

declare(strict_types=1);

namespace App\Http\Controllers\Fees;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use App\Services\Fees\ReceiptService;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/** Receipt / credit note PDF: Accounts and Admin, the student, and their parents only. */
final class ReceiptController extends Controller
{
    public function __invoke(Receipt $receipt, ReceiptService $receipts): Response
    {
        $receipt->loadMissing('payment.student');
        Gate::authorize('view', $receipt);

        return $receipts->download($receipt);
    }
}
