<div class="mx-auto max-w-lg space-y-4">
    <x-ui.card :title="__('Pay :invoice', ['invoice' => $invoice->invoice_no])" :description="$invoice->student->user->name">
        @if (! $available)
            <p class="text-sm text-slate-600 dark:text-slate-300">{{ __('Online payment is not set up yet. Please pay at the accounts counter.') }}</p>
        @elseif (! $outstanding->isPositive())
            <p class="text-sm text-emerald-700">{{ __('Nothing is due on this invoice.') }}</p>
        @else
            <form wire:submit="pay" class="space-y-4" novalidate>
                <p class="text-sm">{{ __('Due now (including any late fine):') }} <strong>{{ $outstanding->format() }}</strong></p>
                <x-form.input name="amount" :label="__('Amount to pay (₹)')" inputmode="decimal" wire:model="amount" :hint="__('You can pay part of it. The fine is cleared first, then the oldest installment.')" required />
                <x-ui.button type="submit" loading="pay" class="w-full justify-center">{{ __('Pay securely') }}</x-ui.button>
            </form>
        @endif
    </x-ui.card>
    <p class="text-center text-sm"><a href="{{ route('fees.student', $invoice->student_id) }}" wire:navigate class="text-indigo-600 hover:underline">{{ __('Back to fees') }}</a></p>

    <form method="POST" action="{{ route('fees.pay.callback') }}" id="razorpay-result" class="hidden">
        @csrf
        <input type="hidden" name="razorpay_order_id">
        <input type="hidden" name="razorpay_payment_id">
        <input type="hidden" name="razorpay_signature">
    </form>

    @script
    <script>
        $wire.on('razorpay-open', ({ options }) => {
            const open = () => {
                const form = document.getElementById('razorpay-result');
                const checkout = new window.Razorpay({
                    ...options,
                    handler: (result) => {
                        form.razorpay_order_id.value = result.razorpay_order_id;
                        form.razorpay_payment_id.value = result.razorpay_payment_id;
                        form.razorpay_signature.value = result.razorpay_signature;
                        form.submit();
                    },
                });
                checkout.open();
            };
            if (window.Razorpay) { open(); return; }
            const script = document.createElement('script');
            script.src = 'https://checkout.razorpay.com/v1/checkout.js';
            script.onload = open;
            document.head.appendChild(script);
        });
    </script>
    @endscript
</div>
