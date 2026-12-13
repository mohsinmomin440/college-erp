<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">{{ __('Parent dashboard') }}</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('Monitor attendance, due fees, assignments, timetable, and published exam results.') }}</p>
        </div>

        @if ($children->isNotEmpty())
            <div class="w-72">
                <x-form.select name="child" :label="__('Selected child')" :placeholder="null"
                               :options="$children->mapWithKeys(fn ($c): array => [$c->id => $c->user->name.' ('.$c->enrollment_no.')'])->all()"
                               wire:model.live="child" />
            </div>
        @endif
    </div>

    @if ($data === null)
        <x-ui.empty-state :title="__('No linked children found')" :description="__('Ask the college office to link your guardian account to a student record.')" />
    @else
        @include('livewire.dashboards._student-overview', ['data' => $data, 'isParent' => true])
    @endif
</div>
