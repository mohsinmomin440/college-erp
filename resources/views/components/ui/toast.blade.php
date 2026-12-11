<div
    x-data="{
        toasts: [],
        colors: @js($colors()),
        add(t) { const id = Date.now() + Math.random(); this.toasts.push({ id, ...t }); setTimeout(() => this.remove(id), 4000); },
        remove(id) { this.toasts = this.toasts.filter(t => t.id !== id); },
    }"
    x-init="@js($initial()).forEach(t => add(t))"
    x-on:{{ $event() }}.window="add(Array.isArray($event.detail) ? $event.detail[0] : $event.detail)"
    aria-live="polite"
    class="pointer-events-none fixed inset-x-0 top-4 z-[60] flex flex-col items-center gap-2 px-4 sm:items-end"
>
    <template x-for="t in toasts" :key="t.id">
        <div x-transition :class="colors[t.type] ?? colors.info" class="pointer-events-auto flex w-full max-w-sm items-start gap-3 rounded-lg px-4 py-3 text-sm shadow-lg" role="status">
            <span class="flex-1" x-text="t.message"></span>
            <button type="button" x-on:click="remove(t.id)" class="opacity-70 hover:opacity-100" aria-label="Dismiss">✕</button>
        </div>
    </template>
</div>
