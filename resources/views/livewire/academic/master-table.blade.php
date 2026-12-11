<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="space-y-1">
            <a href="{{ route('academic.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">← Academic Setup</a>
            <p class="text-sm text-slate-500 dark:text-slate-400">{{ $description }}</p>
        </div>
        @can('create', $modelClass)
            <x-ui.button wire:click="create" loading="create">Add {{ $noun }}</x-ui.button>
        @endcan
    </div>

    @foreach ($warnings ?? [] as $warning)
        <div class="rounded-lg bg-amber-50 px-4 py-2 text-sm text-amber-800 ring-1 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-200" role="status">{{ $warning }}</div>
    @endforeach

    @include('livewire.base.data-table')

    @can('create', $modelClass)
        <x-ui.modal :name="$modal" :title="($editing ? 'Edit ' : 'Add ').$noun" max-width="xl">
            <form wire:submit="save" class="space-y-4" novalidate>
                @include($formView)
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js($modal))">Cancel</x-ui.button>
                    <x-ui.button type="submit" loading="save">{{ $editing ? 'Save changes' : 'Create' }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endcan
</div>
