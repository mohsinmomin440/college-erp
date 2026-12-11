<x-layouts::guest title="Receipt check">
    <div class="space-y-3 text-sm">
        <p class="rounded-lg bg-emerald-50 px-3 py-2 font-medium text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300">✓ This {{ strtolower($receipt->type->label()) }} was issued by {{ $college }}.</p>
        <dl class="grid grid-cols-3 gap-y-2">
            <dt class="text-slate-500">Number</dt><dd class="col-span-2 font-medium">{{ $receipt->receipt_no }}</dd>
            <dt class="text-slate-500">Date</dt><dd class="col-span-2">{{ $receipt->issued_at->format('d-m-Y') }}</dd>
            <dt class="text-slate-500">Student</dt><dd class="col-span-2">{{ $maskedName }}</dd>
            <dt class="text-slate-500">Invoice</dt><dd class="col-span-2">{{ $receipt->payment->invoice->invoice_no }}</dd>
            <dt class="text-slate-500">Amount</dt><dd class="col-span-2 font-medium">{{ $receipt->amount_paise->format() }}</dd>
        </dl>
        @if ($receipt->type === App\Enums\ReceiptType::Payment && $refunded->isPositive())
            <p class="text-amber-700">{{ $refunded->format() }} of this payment was later refunded.</p>
        @endif
    </div>
</x-layouts::guest>
