<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">{{ __('Student dashboard') }}</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">
                @if ($data)
                    {{ $data['student']->course->code }} · {{ $data['student']->currentSemester->name }}@if ($data['student']->division) · {{ __('Division') }} {{ $data['student']->division->name }}@endif
                @else
                    {{ __('Attendance, upcoming assignments, fees, timetable, and exam results.') }}
                @endif
            </p>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-ui.button size="sm" variant="secondary" :href="route('attendance.me')" wire:navigate>{{ __('My attendance') }}</x-ui.button>
            <x-ui.button size="sm" :href="route('assignments.me')" wire:navigate>{{ __('My assignments') }}</x-ui.button>
        </div>
    </div>

    @if ($data === null)
        <x-ui.empty-state :title="__('No active student profile')" :description="__('Contact the academic office to complete your student enrollment.')" />
    @else
        @include('livewire.dashboards._student-overview', ['data' => $data, 'isParent' => false])
    @endif
</div>
