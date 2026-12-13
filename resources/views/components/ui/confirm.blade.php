<x-ui.modal :name="$name" :title="$title === 'Are you sure?' ? __('Are you sure?') : $title" max-width="md">
    <p class="text-sm text-slate-600 dark:text-slate-300">{{ $message === 'This action cannot be undone.' ? __('This action cannot be undone.') : $message }}</p>
    <x-slot:footer>
        <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js($name))">{{ __('Cancel') }}</x-ui.button>
        @if ($action)
            <x-ui.button :variant="$variant" wire:click="{{ $action }}" x-on:click="$dispatch('close-modal', @js($name))">{{ $confirmLabel === 'Confirm' ? __('Confirm') : $confirmLabel }}</x-ui.button>
        @else
            <x-ui.button :variant="$variant" x-on:click="$dispatch('close-modal', @js($name)); $dispatch('confirmed', @js($name))">{{ $confirmLabel === 'Confirm' ? __('Confirm') : $confirmLabel }}</x-ui.button>
        @endif
    </x-slot:footer>
</x-ui.modal>
