@php
    $kpis = $data['kpis'];
    $student = $data['student'];
@endphp

@if ($kpis['attendanceAlert'])
    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-900/60 dark:bg-rose-500/10 dark:text-rose-200">
        {!! __('Attendance alert: overall attendance is :percent (minimum required is :min%).', ['percent' => '<strong>'.number_format((float) $kpis['attendancePercent'], 1).'%</strong>', 'min' => $kpis['attendanceMinPercent']]) !!}
    </div>
@endif

<div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <x-ui.stat-card :label="__('Overall attendance')"
                     :value="$kpis['attendancePercent'] !== null ? number_format($kpis['attendancePercent'], 1).'%' : '—'"
                     :hint="__('Min required: :min%', ['min' => $kpis['attendanceMinPercent']])" />
    <x-ui.stat-card :label="__('Pending assignments')"
                     :value="(string) $kpis['openAssignmentsCount']"
                     :hint="$kpis['overdueAssignmentsCount'] > 0 ? __(':count overdue', ['count' => $kpis['overdueAssignmentsCount']]) : __('On track')" />
    <x-ui.stat-card :label="__('Fee balance due')" :value="$kpis['feeDueFormatted']" />
    <x-ui.stat-card :label="__('Latest CGPA / SGPA')"
                     :value="$kpis['latestCgpa'] ?? ($kpis['latestSgpa'] ?? '—')"
                     :hint="$kpis['latestSgpa'] ? __('Latest SGPA: :sgpa', ['sgpa' => $kpis['latestSgpa']]) : __('No published results yet')" />
</div>

<div class="grid gap-6 lg:grid-cols-2">
    <x-ui.card :title="__('Subject attendance %')">
        <x-ui.chart :chart="$data['charts']['subjectAttendance']" :empty-text="__('No submitted attendance records yet.')" />
    </x-ui.card>
    <x-ui.card :title="__('Published SGPA trend')">
        <x-ui.chart :chart="$data['charts']['sgpaTrend']" :empty-text="__('No published exam results yet.')" />
    </x-ui.card>
</div>

<div class="grid gap-6 lg:grid-cols-2">
    <x-ui.card :title="__('Today\'s timetable (:date)', ['date' => today()->translatedFormat('d M Y')])" :padded="false">
        <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
            @forelse ($data['todayTimetable'] as $entry)
                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                    <div>
                        <p class="font-medium text-slate-900 dark:text-slate-100">
                            {{ $entry->allocation->subject->label() }}
                            @if ($entry->batch) · {{ $entry->batch->name }} @endif
                        </p>
                        <p class="text-xs text-slate-500">
                            {{ $entry->period->name }} ({{ $entry->period->timeRange() }}) · {{ $entry->faculty->user->name }}
                            @if ($entry->room) · {{ __('Room') }} {{ $entry->room->name }} @endif
                        </p>
                    </div>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-slate-500">
                    {{ $data['dayBlocker'] ?? __('No classes scheduled today.') }}
                </li>
            @endforelse
        </ul>
    </x-ui.card>

    <x-ui.card :title="__('Open assignments')" :padded="false">
        <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
            @forelse ($data['openAssignments'] as $asg)
                <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                    <div>
                        <p class="font-medium text-slate-900 dark:text-slate-100">{{ $asg->title }}</p>
                        <p class="text-xs text-slate-500">
                            {{ $asg->allocation->subject->code }} · {{ __('Due :date', ['date' => $asg->due_at->translatedFormat(config('erp.formats.datetime'))]) }}
                        </p>
                    </div>
                    <x-ui.badge :color="$asg->isPastDue() ? 'rose' : 'amber'">
                        {{ $asg->isPastDue() ? __('Overdue') : __('Due') }}
                    </x-ui.badge>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-slate-500">{{ __('No pending assignments right now.') }}</li>
            @endforelse
        </ul>
        <div class="flex flex-wrap gap-4 border-t border-slate-100 px-4 py-2.5 text-xs font-medium dark:border-slate-800">
            <a href="{{ $isParent ? route('assignments.me', ['student_id' => $student->id]) : route('assignments.me') }}" wire:navigate class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('View assignments') }} →</a>
            <a href="{{ $isParent ? route('fees.student', $student) : route('fees.index') }}" wire:navigate class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Fee ledger') }} →</a>
            <a href="{{ route('results.me') }}" wire:navigate class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Results') }} →</a>
        </div>
    </x-ui.card>
</div>

@include('livewire.dashboards._notices-card', ['notices' => $data['recentNotices']])
