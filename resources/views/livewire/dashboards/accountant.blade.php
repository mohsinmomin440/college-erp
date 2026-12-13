<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">{{ __('Accountant dashboard') }}</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('Daily counter collection, receivables, overdue defaulters, and refund queue.') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-ui.button size="sm" variant="secondary" :href="route('fees.reports')" wire:navigate>{{ __('Fee reports') }}</x-ui.button>
            <x-ui.button size="sm" :href="route('fees.invoices')" wire:navigate>{{ __('Collect fee / Invoices') }}</x-ui.button>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-5">
        <x-ui.stat-card :label="__('Collected today')" :value="$kpis['collectedTodayFormatted']" />
        <x-ui.stat-card :label="__('Collected this month')" :value="$kpis['collectedThisMonthFormatted']" />
        <x-ui.stat-card :label="__('Total receivable')" :value="$kpis['totalReceivableFormatted']" />
        <x-ui.stat-card :label="__('Defaulters')" :value="(string) $kpis['defaultersCount']" />
        <x-ui.stat-card :label="__('Pending refunds')" :value="(string) $kpis['pendingRefundsCount']" />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-ui.card :title="__('Monthly net fee collection (₹)')">
                <x-ui.chart :chart="$charts['monthlyTrend']" :empty-text="__('No captured fee payments yet.')" />
            </x-ui.card>
        </div>
        <x-ui.card :title="__('Month collection by mode')">
            <x-ui.chart :chart="$charts['byMode']" :empty-text="__('No payments recorded this month.')" />
        </x-ui.card>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.card :title="__('Recent fee payments')" :padded="false">
            <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                @forelse ($recentPayments as $p)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                        <div>
                            <p class="font-medium text-slate-900 dark:text-slate-100">{{ $p['student_name'] }} ({{ $p['enrollment_no'] }})</p>
                            <p class="text-xs text-slate-500">{{ $p['receipt_no'] }} · {{ $p['mode_label'] }} · {{ $p['paid_at'] }}</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="font-semibold tabular-nums text-emerald-700 dark:text-emerald-300">{{ $p['amount_formatted'] }}</span>
                            @if ($p['receipt_id'])
                                <a href="{{ route('fees.receipt', $p['receipt_id']) }}" target="_blank" class="text-xs font-medium text-indigo-600 hover:underline">{{ __('PDF') }}</a>
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-sm text-slate-500">{{ __('No fee payments captured yet.') }}</li>
                @endforelse
            </ul>
        </x-ui.card>

        <x-ui.card :title="__('Top overdue defaulters')" :padded="false">
            <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                @forelse ($topDefaulters as $d)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                        <div>
                            <a href="{{ route('fees.student', $d['student_id']) }}" wire:navigate class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">
                                {{ $d['student_name'] }} ({{ $d['enrollment_no'] }})
                            </a>
                            <p class="text-xs text-slate-500">{{ $d['course_code'] }} · {{ $d['bucket'] }}</p>
                        </div>
                        <span class="font-semibold tabular-nums text-rose-600 dark:text-rose-400">
                            {{ \App\Support\Money::ofPaise($d['overdue_paise'])->format() }}
                        </span>
                    </li>
                @empty
                    <li class="px-4 py-6 text-center text-sm text-slate-500">{{ __('No overdue fee installments right now.') }}</li>
                @endforelse
            </ul>
        </x-ui.card>
    </div>
</div>
