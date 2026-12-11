<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500 dark:text-slate-400">Students join through an approved admission, the form below or an Excel import.</p>
        @can('create', App\Models\Student::class)
            <div class="flex gap-2">
                @if (Route::has('students.import'))
                    <x-ui.button variant="secondary" :href="route('students.import')" wire:navigate>Import</x-ui.button>
                @endif
                @if (Route::has('students.promote'))
                    <x-ui.button variant="secondary" :href="route('students.promote')" wire:navigate>Promote</x-ui.button>
                @endif
                <x-ui.button :href="route('students.create')" wire:navigate>Add student</x-ui.button>
            </div>
        @endcan
    </div>
    @include('livewire.base.data-table')
</div>
