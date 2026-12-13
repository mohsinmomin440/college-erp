<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h2 class="text-base font-semibold">{{ $heading }}</h2>
        @if ($workload)
            <p class="text-sm text-slate-600 dark:text-slate-300">{!! __('Workload: :lectures lectures · :hours hours per week', ['lectures' => '<strong>'.$workload['lectures'].'</strong>', 'hours' => '<strong>'.$workload['hours'].'</strong>']) !!}</p>
        @endif
    </div>
    @if ($cells === [])
        <x-ui.empty-state :title="__('No lectures scheduled')" :description="__('Nothing in the timetable yet.')" />
    @else
        @include('livewire.timetable._grid', ['editable' => false])
    @endif
</div>
