<div
    x-data="{ open: false }"
    x-on:open-modal.window="if ($event.detail === @js($name) || $event.detail?.name === @js($name)) open = true"
    x-on:close-modal.window="if ($event.detail === @js($name) || $event.detail?.name === @js($name)) open = false"
    x-on:keydown.escape.window="open = false"
    x-show="open"
    x-cloak
    class="fixed inset-0 z-50 overflow-y-auto"
    role="dialog"
    aria-modal="true"
    @if ($title) aria-labelledby="modal-{{ $name }}-title" @endif
>
    <div x-show="open" x-transition.opacity class="fixed inset-0 bg-slate-900/50" x-on:click="open = false"></div>
    <div class="flex min-h-full items-end justify-center p-4 sm:items-center">
        <div x-show="open" x-transition x-trap.noscroll="open" {{ $attributes->class(['relative w-full rounded-xl bg-white shadow-xl dark:bg-slate-900', $widthClass()]) }}>
            @if ($title)
                <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4 dark:border-slate-800">
                    <h2 id="modal-{{ $name }}-title" class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $title }}</h2>
                    <button type="button" class="rounded-lg p-1 text-slate-400 hover:text-slate-600" x-on:click="open = false" aria-label="{{ __('Close') }}">✕</button>
                </div>
            @endif
            <div class="px-6 py-4">{{ $slot }}</div>
            @isset($footer)
                <div class="flex justify-end gap-2 border-t border-slate-200 px-6 py-4 dark:border-slate-800">{{ $footer }}</div>
            @endisset
        </div>
    </div>
</div>
