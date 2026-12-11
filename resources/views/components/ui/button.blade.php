@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes()) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class($classes()) }} @if ($loading) wire:loading.attr="disabled" wire:target="{{ $loading }}" @endif>
        @if ($loading)
            <svg wire:loading wire:target="{{ $loading }}" class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true"><circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" class="opacity-25"/><path fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" class="opacity-75"/></svg>
        @endif
        {{ $slot }}
    </button>
@endif
