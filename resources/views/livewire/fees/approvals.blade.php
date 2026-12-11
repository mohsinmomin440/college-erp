<div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <nav class="flex gap-2" aria-label="Approval type">
            @can('fees.concession.approve')
                <button type="button" wire:click="$set('tab', 'concessions')" @class(['rounded-lg px-3 py-1.5 text-sm font-medium', 'bg-indigo-600 text-white' => $tab === 'concessions', 'bg-slate-100 dark:bg-slate-800' => $tab !== 'concessions'])>Concessions</button>
            @endcan
            @can('fees.refund.approve')
                <button type="button" wire:click="$set('tab', 'refunds')" @class(['rounded-lg px-3 py-1.5 text-sm font-medium', 'bg-indigo-600 text-white' => $tab === 'refunds', 'bg-slate-100 dark:bg-slate-800' => $tab !== 'refunds'])>Refunds</button>
            @endcan
        </nav>
        <div class="w-44"><x-form.select name="status" label="Status" :options="$statuses" wire:model.live="status" placeholder="All" /></div>
    </div>

    <x-ui.card :padded="false">
        <x-ui.table>
            <x-slot:head>
                <th scope="col" class="px-4 py-3">Student</th><th scope="col" class="px-4 py-3">Request</th>
                <th scope="col" class="px-4 py-3">Reason</th><th scope="col" class="px-4 py-3">Status</th><th scope="col" class="px-4 py-3">Decision</th>
            </x-slot:head>
            @if ($tab === 'concessions')
                @forelse ($concessions as $c)
                    <tr wire:key="c-{{ $c->id }}" class="align-top">
                        <td class="px-4 py-3"><a href="{{ route('fees.student', $c->student_id) }}" wire:navigate class="text-indigo-600 hover:underline">{{ $c->student->user->name }}</a></td>
                        <td class="px-4 py-3">{{ $c->type->label() }} · {{ $c->describe() }}<span class="block text-xs text-slate-500">{{ $c->invoice?->invoice_no ?? 'next invoice' }} · by {{ $c->requester?->name }}</span></td>
                        <td class="px-4 py-3 text-sm">{{ $c->reason }}</td>
                        <td class="px-4 py-3"><x-ui.badge :color="$c->status->color()">{{ $c->status->label() }}</x-ui.badge>@if ($c->status === App\Enums\ApprovalStatus::Approved)<span class="block text-xs text-slate-500">applied {{ $c->applied_paise->format() }}</span>@endif</td>
                        <td class="px-4 py-3">@include('livewire.fees._decide', ['key' => 'c'.$c->id, 'item' => $c, 'action' => 'decideConcession'])</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-sm text-slate-500">No concession requests.</td></tr>
                @endforelse
            @else
                @forelse ($refunds as $r)
                    <tr wire:key="r-{{ $r->id }}" class="align-top">
                        <td class="px-4 py-3"><a href="{{ route('fees.student', $r->payment->student_id) }}" wire:navigate class="text-indigo-600 hover:underline">{{ $r->payment->student->user->name }}</a></td>
                        <td class="px-4 py-3">{{ $r->amount_paise->format() }} of {{ $r->payment->amount_paise->format() }}
                            <span class="block text-xs text-slate-500">{{ $r->payment->receipt?->receipt_no }} · {{ $r->payment->mode->label() }} · by {{ $r->requester?->name ?? 'system' }}</span>
                            <span class="block text-xs text-slate-500">Refundable heads: {{ $r->payment->invoice->items->filter(fn ($i) => $i->head->is_refundable)->map(fn ($i) => $i->head->name)->implode(', ') ?: 'none' }}</span>
                        </td>
                        <td class="px-4 py-3 text-sm">{{ $r->reason }}</td>
                        <td class="px-4 py-3"><x-ui.badge :color="$r->status->color()">{{ $r->status->label() }}</x-ui.badge></td>
                        <td class="px-4 py-3">@include('livewire.fees._decide', ['key' => 'r'.$r->id, 'item' => $r, 'action' => 'decideRefund'])</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-sm text-slate-500">No refund requests.</td></tr>
                @endforelse
            @endif
        </x-ui.table>
    </x-ui.card>
</div>
