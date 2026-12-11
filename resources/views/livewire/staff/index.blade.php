<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500 dark:text-slate-400">Faculty, HODs, accountants and office admins. New staff get an email invite to set their own password.</p>
        <div class="flex gap-2">
            @can('create', App\Models\User::class)
                <x-ui.button variant="secondary" :href="route('staff.import')" wire:navigate>Import</x-ui.button>
                <x-ui.button :href="route('staff.create')" wire:navigate>Add staff</x-ui.button>
            @endcan
        </div>
    </div>
    @include('livewire.base.data-table')
</div>
