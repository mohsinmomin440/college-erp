<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\AuthorizesApiStudent;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\ReceiptResource;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\StudentFee;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ReceiptController extends Controller
{
    use AuthorizesApiStudent;

    public function index(Request $request, Student $student): JsonResponse
    {
        $this->authorizeStudentScope($request, $student, 'viewStudent', [StudentFee::class, $student]);

        $paginator = Receipt::query()
            ->whereHas('payment', fn ($q) => $q->where('student_id', $student->id))
            ->with([
                'payment:id,student_fee_id,student_id,mode,status,reference_no,instrument_no,paid_at',
                'payment.invoice:id,invoice_no',
                'refund:id,amount_paise,reason,status',
            ])
            ->orderByDesc('issued_at')
            ->orderByDesc('id')
            ->paginate(ApiResponse::perPage($request));

        return ApiResponse::paginated($paginator, ReceiptResource::class);
    }

    public function show(Request $request, Receipt $receipt): JsonResponse
    {
        $receipt->loadMissing([
            'payment:id,student_fee_id,student_id,mode,status,reference_no,instrument_no,paid_at',
            'payment.student',
            'payment.invoice:id,invoice_no',
            'refund:id,amount_paise,reason,status',
        ]);

        $this->authorizeStudentScope($request, $receipt->payment->student, 'view', $receipt);

        return ApiResponse::success(ReceiptResource::make($receipt)->resolve($request));
    }
}
