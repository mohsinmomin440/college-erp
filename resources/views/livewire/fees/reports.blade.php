@php($money = fn (int $paise) => App\Support\Money::ofPaise($paise)->format())
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <nav class="flex flex-wrap gap-2" aria-label="Report">
            @foreach ($tabs as $key => $label)
                <button type="button" wire:click="$set('tab', '{{ $key }}')" @class(['rounded-lg px-3 py-1.5 text-sm font-medium', 'bg-indigo-600 text-white' => $tab === $key, 'bg-slate-100 dark:bg-slate-800' => $tab !== $key])>{{ $label }}</button>
            @endforeach
        </nav>

        @can('reports.view')
            <div class="flex items-center gap-3 text-xs font-medium">
                @php($hubKey = match ($tab) {
                    'defaulters' => 'fees.defaulters',
                    'heads' => 'fees.head-wise',
                    'forecast' => 'fees.forecast',
                    'reconciliation' => 'fees.reconciliation',
                    default => 'fees.collection',
                })
                <a href="{{ route('reports.show', $hubKey) }}" wire:navigate class="text-indigo-600 hover:underline dark:text-indigo-400">PDF / Hub export →</a>
                <a href="{{ route('reports.index') }}" wire:navigate class="text-slate-600 hover:text-indigo-600 dark:text-slate-300">Reports Hub</a>
            </div>
        @endcan
    </div>

    @if (in_array($tab, ['collection', 'reconciliation'], true))
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-44"><x-form.date name="from" label="From" wire:model.live="from" /></div>
            <div class="w-44"><x-form.date name="to" label="To" wire:model.live="to" /></div>
            @if ($tab === 'collection')<x-ui.button variant="secondary" wire:click="exportCollection">Export Excel</x-ui.button>@endif
        </div>
    @elseif ($tab === 'defaulters')
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-44"><x-form.select name="course_id" label="Course" :options="$courses" wire:model.live="course_id" placeholder="All" /></div>
            <x-ui.button variant="secondary" wire:click="exportDefaulters">Export Excel</x-ui.button>
        </div>
    @endif

    @if ($collection)
        <div class="grid gap-4 sm:grid-cols-3">
            <x-ui.card><p class="text-xs text-slate-500">Received</p><p class="text-xl font-semibold">{{ $money($collection['paise']) }}</p><p class="text-xs text-slate-500">{{ $collection['count'] }} payment(s)</p></x-ui.card>
            <x-ui.card><p class="text-xs text-slate-500">Refunded</p><p class="text-xl font-semibold text-rose-600">{{ $money($collection['refunded']) }}</p></x-ui.card>
            <x-ui.card><p class="text-xs text-slate-500">Net</p><p class="text-xl font-semibold">{{ $money($collection['net']) }}</p></x-ui.card>
        </div>
        <div class="grid gap-4 lg:grid-cols-2">
            <x-ui.card title="By mode" :padded="false">
                <x-ui.table>
                    <x-slot:head><th scope="col" class="px-4 py-2">Mode</th><th scope="col" class="px-4 py-2 text-right">Payments</th><th scope="col" class="px-4 py-2 text-right">Amount</th></x-slot:head>
                    @forelse ($collection['byMode'] as $row)
                        <tr><td class="px-4 py-2">{{ $row['mode']->label() }}</td><td class="px-4 py-2 text-right">{{ $row['count'] }}</td><td class="px-4 py-2 text-right">{{ $money($row['paise']) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="px-4 py-6 text-center text-sm text-slate-500">Nothing received in this period.</td></tr>
                    @endforelse
                </x-ui.table>
            </x-ui.card>
            <x-ui.card title="By collector" :padded="false">
                <x-ui.table>
                    <x-slot:head><th scope="col" class="px-4 py-2">Collected by</th><th scope="col" class="px-4 py-2 text-right">Payments</th><th scope="col" class="px-4 py-2 text-right">Amount</th></x-slot:head>
                    @foreach ($collection['byCollector'] as $row)
                        <tr><td class="px-4 py-2">{{ $row['name'] }}</td><td class="px-4 py-2 text-right">{{ $row['count'] }}</td><td class="px-4 py-2 text-right">{{ $money($row['paise']) }}</td></tr>
                    @endforeach
                </x-ui.table>
            </x-ui.card>
        </div>
    @endif

    @if ($defaulters)
        <x-ui.card :title="$defaulters->count().' defaulter(s)'" :description="'Overdue total '.$money($defaulters->sum('overdue'))" :padded="false">
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-2">Student</th><th scope="col" class="px-4 py-2">Invoice</th><th scope="col" class="px-4 py-2 text-right">Overdue</th>
                    <th scope="col" class="px-4 py-2 text-right">Total due</th><th scope="col" class="px-4 py-2">Since</th><th scope="col" class="px-4 py-2">Aging</th>
                </x-slot:head>
                @forelse ($defaulters as $row)
                    <tr>
                        <td class="px-4 py-2"><a href="{{ route('fees.student', $row['invoice']->student_id) }}" wire:navigate class="text-indigo-600 hover:underline">{{ $row['invoice']->student->user->name }}</a><span class="block text-xs text-slate-500">{{ $row['invoice']->student->enrollment_no }} · {{ $row['invoice']->student->course->code }}</span></td>
                        <td class="px-4 py-2">{{ $row['invoice']->invoice_no }}</td>
                        <td class="px-4 py-2 text-right">{{ $money($row['overdue']) }}</td>
                        <td class="px-4 py-2 text-right">{{ $money($row['outstanding']) }}</td>
                        <td class="px-4 py-2">{{ $row['since']->format('d-m-Y') }} ({{ $row['days'] }} d)</td>
                        <td class="px-4 py-2"><x-ui.badge :color="$row['days'] > 60 ? 'rose' : ($row['days'] > 30 ? 'amber' : 'sky')">{{ $row['bucket'] }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-sm text-slate-500">No overdue fees.</td></tr>
                @endforelse
            </x-ui.table>
        </x-ui.card>
    @elseif ($tab === 'defaulters')
        <x-ui.empty-state title="No overdue fees" description="Nobody has an overdue installment." />
    @endif

    @if ($heads !== null)
        <x-ui.card title="Head-wise (this academic year)" description="An invoice's paid principal is shared over its heads in proportion to their amounts." :padded="false">
            <x-ui.table>
                <x-slot:head><th scope="col" class="px-4 py-2">Head</th><th scope="col" class="px-4 py-2 text-right">Billed</th><th scope="col" class="px-4 py-2 text-right">Collected</th><th scope="col" class="px-4 py-2 text-right">Pending</th></x-slot:head>
                @forelse ($heads as $row)
                    <tr><td class="px-4 py-2">{{ $row['head'] }}</td><td class="px-4 py-2 text-right">{{ $money($row['billed']) }}</td><td class="px-4 py-2 text-right">{{ $money($row['collected']) }}</td><td class="px-4 py-2 text-right">{{ $money($row['billed'] - $row['collected']) }}</td></tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-slate-500">No invoices this year.</td></tr>
                @endforelse
            </x-ui.table>
        </x-ui.card>
    @endif

    @if ($forecast !== null)
        <x-ui.card title="Installment forecast" description="Principal still to come in, by due month." :padded="false">
            <x-ui.table>
                <x-slot:head><th scope="col" class="px-4 py-2">Month</th><th scope="col" class="px-4 py-2 text-right">Installments</th><th scope="col" class="px-4 py-2 text-right">Amount</th></x-slot:head>
                @forelse ($forecast as $row)
                    <tr><td class="px-4 py-2">{{ $row['label'] }}</td><td class="px-4 py-2 text-right">{{ $row['count'] }}</td><td class="px-4 py-2 text-right">{{ $money($row['paise']) }}</td></tr>
                @empty
                    <tr><td colspan="3" class="px-4 py-6 text-center text-sm text-slate-500">Nothing pending.</td></tr>
                @endforelse
            </x-ui.table>
        </x-ui.card>
    @endif

    @if ($reconciliation)
        <x-ui.card title="Reconciliation">
            <p @class(['mb-4 rounded-lg px-3 py-2 text-sm font-medium', 'bg-emerald-50 text-emerald-800' => $reconciliation['matches'], 'bg-rose-50 text-rose-800' => ! $reconciliation['matches']])>
                {{ $reconciliation['matches'] ? '✓ Payments, receipts and allocations match.' : '✕ Something does not match — see below.' }}
            </p>
            <dl class="grid grid-cols-2 gap-y-2 text-sm sm:grid-cols-4">
                <dt class="text-slate-500">Payments ({{ $reconciliation['count'] }})</dt><dd>{{ $money($reconciliation['payments']) }}</dd>
                <dt class="text-slate-500">Receipts</dt><dd>{{ $money($reconciliation['receipts']) }}</dd>
                <dt class="text-slate-500">Allocated</dt><dd>{{ $money($reconciliation['allocated']) }}</dd>
                <dt class="text-slate-500">Refunded</dt><dd>{{ $money($reconciliation['refunded']) }}</dd>
                <dt class="text-slate-500">Not allocated</dt><dd>{{ $money($reconciliation['unallocated']) }}</dd>
                <dt class="text-slate-500">Open online orders</dt><dd>{{ $reconciliation['initiated'] }}</dd>
                <dt class="text-slate-500">Failed online</dt><dd>{{ $reconciliation['failed'] }}</dd>
            </dl>
            @if ($reconciliation['issues'] !== [])
                <ul class="mt-4 list-disc space-y-1 pl-5 text-sm text-rose-700">
                    @foreach ($reconciliation['issues'] as $issue)<li>{{ $issue }}</li>@endforeach
                </ul>
            @endif
        </x-ui.card>
    @endif
</div>
