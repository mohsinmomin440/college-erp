<div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="w-48"><x-form.date name="date" label="Date" wire:model.live="date" /></div>
        <div class="flex flex-wrap gap-2">
            @can('attendance.override')
                <x-ui.button variant="secondary" :href="route('attendance.substitutions')" wire:navigate>Substitutions</x-ui.button>
            @endcan
            <x-ui.button variant="secondary" :href="route('attendance.reports')" wire:navigate>Reports</x-ui.button>
        </div>
    </div>
    @include('livewire.base.data-table')
</div>
