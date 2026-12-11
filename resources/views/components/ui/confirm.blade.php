<x-ui.modal :name="$name" :title="$title" max-width="md">
    <p class="text-sm text-slate-600 dark:text-slate-300">{{ $message }}</p>
    <x-slot:footer>
        <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js($name))">Cancel</x-ui.button>
        @if ($action)
            <x-ui.button :variant="$variant" wire:click="{{ $action }}" x-on:click="$dispatch('close-modal', @js($name))">{{ $confirmLabel }}</x-ui.button>
        @else
            <x-ui.button :variant="$variant" x-on:click="$dispatch('close-modal', @js($name)); $dispatch('confirmed', @js($name))">{{ $confirmLabel }}</x-ui.button>
        @endif
    </x-slot:footer>
</x-ui.modal>
