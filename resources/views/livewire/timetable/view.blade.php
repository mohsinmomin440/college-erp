<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-base font-semibold">{{ $heading }}</h2>
        @if ($workload)
            <p class="text-sm text-slate-600 dark:text-slate-300">Workload: <strong>{{ $workload['lectures'] }}</strong> lectures · <strong>{{ $workload['hours'] }}</strong> hours per week</p>
        @endif
    </div>
    @if ($cells === [])
        <x-ui.empty-state title="No lectures scheduled" description="Nothing in the timetable yet." />
    @else
        @include('livewire.timetable._grid', ['editable' => false])
    @endif
</div>
