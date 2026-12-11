<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{{ $receipt->type->label() }} {{ $receipt->receipt_no }}</title>
<style>
    @page { margin: 24pt; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9pt; color: #0f172a; }
    h1 { font-size: 13pt; margin: 0; }
    .muted { color: #64748b; }
    .title { margin: 10pt 0 6pt; font-size: 11pt; font-weight: bold; color: {{ $receipt->type === App\Enums\ReceiptType::CreditNote ? '#be123c' : '#4338ca' }}; }
    table { width: 100%; border-collapse: collapse; }
    .info td { padding: 2pt 0; vertical-align: top; }
    .lines th { text-align: left; border-bottom: 0.75pt solid #cbd5e1; padding: 4pt 2pt; font-size: 8pt; color: #475569; }
    .lines td { padding: 4pt 2pt; border-bottom: 0.5pt solid #e2e8f0; }
    .right { text-align: right; }
    .total td { font-weight: bold; border-top: 0.75pt solid #0f172a; padding-top: 5pt; }
    .foot { margin-top: 14pt; font-size: 7.5pt; color: #64748b; }
</style>
</head>
<body>
    <table>
        <tr>
            <td><h1>{{ $college }}</h1><div class="muted">Fee {{ strtolower($receipt->type->label()) }}</div></td>
            <td class="right" style="width: 120pt;"><img src="{{ $qr }}" alt="" style="width: 80pt; height: 80pt;"><div class="muted" style="font-size: 6.5pt;">Scan to verify</div></td>
        </tr>
    </table>

    <div class="title">{{ $receipt->type->label() }} {{ $receipt->receipt_no }}</div>
    <table class="info">
        <tr><td class="muted" style="width: 90pt;">Date</td><td>{{ $receipt->issued_at->format('d-m-Y H:i') }}</td></tr>
        <tr><td class="muted">Student</td><td>{{ $payment->student->user->name }} ({{ $payment->student->enrollment_no }})</td></tr>
        <tr><td class="muted">Course</td><td>{{ $payment->student->course->code }} — {{ $payment->student->course->name }}@if ($payment->student->division) · Sem {{ $payment->student->division->semester->number }}@endif</td></tr>
        <tr><td class="muted">Invoice</td><td>{{ $payment->invoice->invoice_no }} ({{ $payment->invoice->academicYear->name }})</td></tr>
        <tr><td class="muted">Mode</td><td>{{ $payment->mode->label() }}@if ($payment->instrument_no) · {{ $payment->instrument_no }}@endif @if ($payment->razorpay_payment_id) · {{ $payment->razorpay_payment_id }}@endif</td></tr>
        @if ($receipt->refund)
            <tr><td class="muted">Against</td><td>Payment of {{ $payment->amount_paise->format() }} on {{ $payment->paid_at?->format('d-m-Y') }}</td></tr>
            <tr><td class="muted">Reason</td><td>{{ $receipt->refund->reason }}</td></tr>
        @endif
    </table>

    @if (! $receipt->refund)
        <table class="lines" style="margin-top: 10pt;">
            <thead><tr><th>Installment</th><th>Due date</th><th class="right">Fine</th><th class="right">Principal</th><th class="right">Total</th></tr></thead>
            <tbody>
                @foreach ($payment->allocations as $allocation)
                    <tr>
                        <td>#{{ $allocation->installment->sequence }}</td>
                        <td>{{ $allocation->installment->due_date->format('d-m-Y') }}</td>
                        <td class="right">{{ $allocation->fine_paise->format() }}</td>
                        <td class="right">{{ $allocation->amount_paise->format() }}</td>
                        <td class="right">{{ $allocation->amount_paise->add($allocation->fine_paise)->format() }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <table style="margin-top: 6pt;">
        <tr class="total"><td>{{ $receipt->refund ? 'Amount refunded' : 'Amount received' }}</td><td class="right">{{ $receipt->amount_paise->format() }}</td></tr>
    </table>

    <div class="foot">
        @if ($payment->collector)Received by {{ $payment->collector->name }}. @endif
        This is a computer-generated document and needs no signature. Scan the QR code to check it is genuine.
    </div>
</body>
</html>
