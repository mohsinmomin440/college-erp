<?php

declare(strict_types=1);

namespace App\Services\Fees;

use App\Enums\ReceiptType;
use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Refund;
use App\Services\Core\NumberSequenceService;
use App\Services\Core\PdfService;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * Numbered receipts (REC/{FY}/000001) and credit notes (CN/{FY}/000001) from
 * NumberSequenceService, gap-free per Indian financial year (April–March).
 * The PDF is rendered from the rows on demand and carries a QR code with a
 * signed public verification link.
 */
final class ReceiptService
{
    public function __construct(
        private readonly NumberSequenceService $sequences,
        private readonly PdfService $pdf,
    ) {}

    /** Call inside the payment's transaction: a rollback also gives the number back. */
    public function issue(Payment $payment): Receipt
    {
        return Receipt::query()->firstOrCreate(
            ['payment_id' => $payment->id, 'type' => ReceiptType::Payment],
            ['receipt_no' => $this->number('REC', $payment->paid_at ?? now()), 'amount_paise' => $payment->amount_paise, 'issued_at' => now()],
        );
    }

    public function creditNote(Refund $refund): Receipt
    {
        return Receipt::query()->create([
            'receipt_no' => $this->number('CN', now()),
            'type' => ReceiptType::CreditNote,
            'payment_id' => $refund->payment_id,
            'refund_id' => $refund->id,
            'amount_paise' => $refund->amount_paise,
            'issued_at' => now(),
        ]);
    }

    /** "2026-27" for dates from April 2026 to March 2027. */
    public static function financialYear(Carbon $date): string
    {
        $start = $date->month >= 4 ? $date->year : $date->year - 1;

        return $start.'-'.substr((string) ($start + 1), -2);
    }

    public function verifyUrl(Receipt $receipt): string
    {
        return URL::signedRoute('receipts.verify', ['receipt' => $receipt->id]);
    }

    public function download(Receipt $receipt): Response
    {
        return $this->pdf->inline('pdf.receipt', $this->data($receipt), $this->fileName($receipt), 'a5');
    }

    public function content(Receipt $receipt): string
    {
        return $this->pdf->render('pdf.receipt', $this->data($receipt), 'a5');
    }

    public function fileName(Receipt $receipt): string
    {
        return str_replace('/', '-', $receipt->receipt_no).'.pdf';
    }

    /** @return array<string, mixed> */
    private function data(Receipt $receipt): array
    {
        // a fresh copy: callers may hold the receipt with partially loaded relations
        $receipt = Receipt::query()->with([
            'payment.student.user:id,name', 'payment.student.course:id,code,name', 'payment.student.division.semester:id,number',
            'payment.invoice.academicYear:id,name', 'payment.collector:id,name', 'refund',
            'payment.allocations' => fn ($q) => $q->whereNull('refund_id')->with('installment:id,sequence,due_date'),
        ])->findOrFail($receipt->id);

        return [
            'receipt' => $receipt,
            'payment' => $receipt->payment,
            'college' => (string) setting('college.name', config('app.name')),
            'qr' => $this->pdf->qrDataUri($this->verifyUrl($receipt), 110),
        ];
    }

    private function number(string $prefix, Carbon $date): string
    {
        $scope = $prefix.'/'.self::financialYear($date);

        return $scope.'/'.str_pad((string) $this->sequences->next('receipt', $scope), 6, '0', STR_PAD_LEFT);
    }
}
