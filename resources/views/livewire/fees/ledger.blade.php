<div class="space-y-6">
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h2 class="text-lg font-semibold">{{ $student->user->name }}</h2>
            <p class="text-sm text-slate-500">{{ $student->enrollment_no }} · {{ $student->division?->label() ?? $student->course->code }}</p>
        </div>
        <div class="text-right">
            <p class="text-xs uppercase tracking-wide text-slate-500">{{ __('Outstanding (incl. fines)') }}</p>
            <p @class(['text-2xl font-semibold', 'text-rose-600' => $outstanding->isPositive(), 'text-emerald-600' => ! $outstanding->isPositive()])>{{ $outstanding->format() }}</p>
        </div>
    </div>

    <div class="flex flex-wrap gap-2">
        @can('fees.collect')
            @if ($open->isNotEmpty())<x-ui.button wire:click="startCollect" loading="startCollect">{{ __('Collect payment') }}</x-ui.button>@endif
        @endcan
        @canany(['fees.collect', 'fees.concession.approve'])
            <x-ui.button variant="secondary" wire:click="startConcession">{{ __('Request concession') }}</x-ui.button>
        @endcanany
        @if ($canPay && $open->isNotEmpty())
            <x-ui.button :href="route('fees.pay', $open->first())">{{ __('Pay online') }}</x-ui.button>
        @endif
    </div>

    @forelse ($invoices as $invoice)
        <x-ui.card :padded="false" wire:key="invoice-{{ $invoice->id }}">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 px-4 py-3 dark:border-slate-800">
                <div>
                    <p class="font-medium">{{ $invoice->invoice_no }} <span class="text-sm font-normal text-slate-500">· {{ $invoice->academicYear->name }} · {{ $invoice->structure->name }}</span></p>
                    <p class="text-xs text-slate-500">{{ $invoice->items->map(fn ($i) => $i->head->name.' '.$i->amount_paise->format())->implode(' · ') }}</p>
                </div>
                <div class="flex items-center gap-4 text-sm">
                    <span>{{ __('Gross') }} {{ $invoice->gross_paise->format() }}</span>
                    @if ($invoice->concession_paise->isPositive())<span class="text-emerald-600">{{ __('Concession') }} −{{ $invoice->concession_paise->format() }}</span>@endif
                    <span>{{ __('Paid') }} {{ $invoice->paid_paise->format() }}</span>
                    <x-ui.badge :color="$invoice->status->color()">{{ $invoice->status->label() }}</x-ui.badge>
                </div>
            </div>
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-2">#</th><th scope="col" class="px-4 py-2">{{ __('Due date') }}</th>
                    <th scope="col" class="px-4 py-2 text-right">{{ __('Amount') }}</th><th scope="col" class="px-4 py-2 text-right">{{ __('Paid') }}</th>
                    <th scope="col" class="px-4 py-2 text-right">{{ __('Fine due') }}</th><th scope="col" class="px-4 py-2 text-right">{{ __('To pay') }}</th>
                    <th scope="col" class="px-4 py-2">{{ __('Status') }}</th><th scope="col" class="px-4 py-2"></th>
                </x-slot:head>
                @foreach ($invoice->installments as $installment)
                    <tr wire:key="inst-{{ $installment->id }}">
                        <td class="px-4 py-2">{{ $installment->sequence }}</td>
                        <td class="px-4 py-2">{{ $installment->due_date->translatedFormat('d-m-Y') }}</td>
                        <td class="px-4 py-2 text-right">{{ $installment->amount_paise->format() }}</td>
                        <td class="px-4 py-2 text-right">{{ $installment->paid_paise->format() }}</td>
                        <td class="px-4 py-2 text-right">
                            {{ $installment->fineDue()->format() }}
                            @if ($installment->fine_waived_at)<span class="block text-xs text-slate-500" title="{{ $installment->fine_waive_reason }}">{{ __('waived') }}</span>@endif
                        </td>
                        <td class="px-4 py-2 text-right font-medium">{{ $installment->outstanding()->format() }}</td>
                        <td class="px-4 py-2"><x-ui.badge :color="$installment->status->color()">{{ $installment->status->label() }}</x-ui.badge></td>
                        <td class="px-4 py-2 text-right">
                            @can('fees.concession.approve')
                                @if ($installment->fineDue()->isPositive())
                                    <button type="button" wire:click="startWaive({{ $installment->id }})" class="text-xs font-medium text-indigo-600 hover:underline">{{ __('Waive fine') }}</button>
                                @endif
                            @endcan
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>
    @empty
        <x-ui.empty-state :title="__('No invoices yet')" :description="__('Invoices appear once Accounts generates them from a fee structure.')" />
    @endforelse

    <x-ui.card :title="__('Payments')" :padded="false">
        <x-ui.table>
            <x-slot:head>
                <th scope="col" class="px-4 py-2">{{ __('Date') }}</th><th scope="col" class="px-4 py-2">{{ __('Receipt') }}</th><th scope="col" class="px-4 py-2">{{ __('Mode') }}</th>
                <th scope="col" class="px-4 py-2 text-right">{{ __('Amount') }}</th><th scope="col" class="px-4 py-2">{{ __('Status') }}</th><th scope="col" class="px-4 py-2"></th>
            </x-slot:head>
            @forelse ($payments as $payment)
                <tr wire:key="pay-{{ $payment->id }}">
                    <td class="px-4 py-2">{{ $payment->paid_at?->translatedFormat('d-m-Y H:i') ?? $payment->created_at->translatedFormat('d-m-Y H:i') }}</td>
                    <td class="px-4 py-2">
                        @if ($payment->receipt)
                            <a href="{{ route('fees.receipt', $payment->receipt) }}" target="_blank" class="text-indigo-600 hover:underline">{{ $payment->receipt->receipt_no }}</a>
                        @else — @endif
                        @foreach ($payment->refunds as $refund)
                            @if ($refund->creditNote)
                                <br><a href="{{ route('fees.receipt', $refund->creditNote) }}" target="_blank" class="text-xs text-rose-600 hover:underline">{{ $refund->creditNote->receipt_no }} (−{{ $refund->amount_paise->format() }})</a>
                            @elseif ($refund->status === App\Enums\ApprovalStatus::Requested)
                                <br><span class="text-xs text-amber-600">{{ __('Refund of :amount requested', ['amount' => $refund->amount_paise->format()]) }}</span>
                            @endif
                        @endforeach
                    </td>
                    <td class="px-4 py-2">{{ $payment->mode->label() }}{{ $payment->instrument_no ? ' · '.$payment->instrument_no : '' }}<span class="block text-xs text-slate-500">{{ $payment->collector?->name ?? ($payment->mode === App\Enums\PaymentMode::Online ? __('Online') : '') }} · {{ $payment->invoice->invoice_no }}</span></td>
                    <td class="px-4 py-2 text-right">{{ $payment->amount_paise->format() }}@if ($payment->refunded_paise->isPositive())<span class="block text-xs text-rose-600">{{ __('refunded') }} {{ $payment->refunded_paise->format() }}</span>@endif</td>
                    <td class="px-4 py-2"><x-ui.badge :color="$payment->status->color()">{{ $payment->status->label() }}</x-ui.badge></td>
                    <td class="px-4 py-2 text-right">
                        @can('fees.refund.request')
                            @if ($payment->status === App\Enums\PaymentStatus::Captured && $payment->refundable()->isPositive())
                                <button type="button" wire:click="startRefund({{ $payment->id }})" class="text-xs font-medium text-rose-600 hover:underline">{{ __('Request refund') }}</button>
                            @endif
                        @endcan
                    </td>
                </tr>
            @empty
                <tr><td colspan="6" class="px-4 py-6 text-center text-sm text-slate-500">{{ __('No payments yet.') }}</td></tr>
            @endforelse
        </x-ui.table>
    </x-ui.card>

    @if ($concessions->isNotEmpty())
        <x-ui.card :title="__('Concessions')" :padded="false">
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-2">{{ __('Type') }}</th><th scope="col" class="px-4 py-2">{{ __('Value') }}</th><th scope="col" class="px-4 py-2 text-right">{{ __('Applied') }}</th>
                    <th scope="col" class="px-4 py-2">{{ __('Reason') }}</th><th scope="col" class="px-4 py-2">{{ __('Status') }}</th>
                </x-slot:head>
                @foreach ($concessions as $concession)
                    <tr wire:key="con-{{ $concession->id }}">
                        <td class="px-4 py-2">{{ $concession->type->label() }}</td>
                        <td class="px-4 py-2">{{ $concession->describe() }}</td>
                        <td class="px-4 py-2 text-right">{{ $concession->applied_paise->format() }}</td>
                        <td class="px-4 py-2 text-sm">{{ $concession->reason }}@if ($concession->decision_remarks)<span class="block text-xs text-slate-500">{{ $concession->decision_remarks }} — {{ $concession->approver?->name }}</span>@endif</td>
                        <td class="px-4 py-2"><x-ui.badge :color="$concession->status->color()">{{ $concession->status->label() }}</x-ui.badge></td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>
    @endif

    <x-ui.modal :name="App\Livewire\Fees\StudentLedger::COLLECT" :title="__('Collect payment')">
        <form wire:submit="collect" id="collect-form" class="space-y-4" novalidate>
            <x-form.select name="invoice_id" :label="__('Invoice')" :options="$open->mapWithKeys(fn ($f) => [(string) $f->id => $f->invoice_no.' — '.__('due').' '.$f->outstanding()->format()])->all()" wire:model.live="invoice_id" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.input name="amount" :label="__('Amount (₹)')" inputmode="decimal" wire:model="amount" :hint="__('Fine is paid first, then the oldest installment.')" required />
                <x-form.select name="mode" :label="__('Mode')" :options="$modes" wire:model.live="mode" required />
            </div>
            @if ($mode !== 'cash')
                <x-form.input name="instrument_no" :label="__(':mode number / reference', ['mode' => strtoupper($mode)])" wire:model="instrument_no" required />
            @endif
            <x-form.input name="remarks" :label="__('Remarks')" wire:model="remarks" />
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="collect-form" loading="collect">{{ __('Record payment') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :name="App\Livewire\Fees\StudentLedger::CONCESSION" :title="__('Request concession')">
        <form wire:submit="requestConcession" id="concession-form" class="space-y-4" novalidate>
            <x-form.select name="concession_type" :label="__('Type')" :options="$concessionTypes" wire:model="concession_type" required />
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="concession_kind" :label="__('As')" :options="['amount' => __('Amount (₹)'), 'percent' => __('Percent of gross (%)')]" wire:model="concession_kind" required />
                <x-form.input name="concession_value" :label="__('Value')" inputmode="decimal" wire:model="concession_value" required />
            </div>
            <x-form.textarea name="concession_reason" :label="__('Reason')" rows="2" wire:model="concession_reason" required />
            <p class="text-xs text-slate-500">{{ __('Applied to the open invoice once approved, spread over the unpaid installments. With no invoice yet, it is applied when the invoice is generated.') }}</p>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="concession-form" loading="requestConcession">{{ __('Request') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :name="App\Livewire\Fees\StudentLedger::REFUND" :title="__('Request refund')">
        <form wire:submit="requestRefund" id="refund-form" class="space-y-4" novalidate>
            @if ($refundPayment)
                <p class="text-sm">{{ __('Payment :receipt of :amount (:mode).', ['receipt' => $refundPayment->receipt?->receipt_no ?? '', 'amount' => $refundPayment->amount_paise->format(), 'mode' => $refundPayment->mode->label()]) }}</p>
            @endif
            <x-form.input name="refund_amount" :label="__('Amount (₹)')" inputmode="decimal" wire:model="refund_amount" required />
            <x-form.textarea name="refund_reason" :label="__('Reason')" rows="2" wire:model="refund_reason" required />
            <p class="text-xs text-slate-500">{{ __('After an Admin approves, the installments it paid become due again and a credit note is issued.') }}</p>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="refund-form" variant="danger" loading="requestRefund">{{ __('Request') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>

    <x-ui.modal :name="App\Livewire\Fees\StudentLedger::WAIVE" :title="__('Waive fine')">
        <form wire:submit="waive" id="waive-form" class="space-y-4" novalidate>
            <x-form.textarea name="waive_reason" :label="__('Reason')" rows="2" wire:model="waive_reason" required />
            <p class="text-xs text-slate-500">{{ __('The remaining fine is cleared and stops growing for this installment. This is recorded in the audit log.') }}</p>
        </form>
        <x-slot:footer>
            <x-ui.button variant="secondary" x-on:click="open = false">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" form="waive-form" loading="waive">{{ __('Waive') }}</x-ui.button>
        </x-slot:footer>
    </x-ui.modal>
</div>
