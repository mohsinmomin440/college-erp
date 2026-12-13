<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\FeeStatus;
use App\Http\Controllers\Api\V1\Concerns\AuthorizesApiStudent;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\StudentFeeResource;
use App\Models\Student;
use App\Models\StudentFee;
use App\Services\Fees\FeeLedgerService;
use App\Support\ApiFormat;
use App\Support\ApiResponse;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class StudentFeeController extends Controller
{
    use AuthorizesApiStudent;

    public function __invoke(Request $request, Student $student, FeeLedgerService $ledger): JsonResponse
    {
        $this->authorizeStudentScope($request, $student, 'viewStudent', [StudentFee::class, $student]);

        $ledger->refreshStudentInvoices($student);

        $invoices = StudentFee::query()
            ->where('student_id', $student->id)
            ->with(['academicYear:id,name', 'structure:id,name', 'installments'])
            ->orderByDesc('academic_year_id')
            ->orderBy('id')
            ->get();

        $gross = Money::zero();
        $concession = Money::zero();
        $net = Money::zero();
        $paid = Money::zero();
        $fineDue = Money::zero();
        $outstanding = Money::zero();

        foreach ($invoices as $invoice) {
            if ($invoice->status === FeeStatus::Cancelled) {
                continue;
            }

            $gross = $gross->add($invoice->gross_paise);
            $concession = $concession->add($invoice->concession_paise);
            $net = $net->add($invoice->net_paise);
            $paid = $paid->add($invoice->paid_paise);
            $fineDue = $fineDue->add($invoice->fineDue());
            $outstanding = $outstanding->add($invoice->outstanding());
        }

        return ApiResponse::success([
            'totals' => [
                'gross' => ApiFormat::money($gross),
                'concession' => ApiFormat::money($concession),
                'net' => ApiFormat::money($net),
                'paid' => ApiFormat::money($paid),
                'fine_due' => ApiFormat::money($fineDue),
                'outstanding' => ApiFormat::money($outstanding),
            ],
            'invoices' => StudentFeeResource::collection($invoices)->resolve($request),
        ]);
    }
}
