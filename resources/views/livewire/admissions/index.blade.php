<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500 dark:text-slate-400">Applications from the public form. Verify every document, then approve into a division — the student and parent accounts are created on approval.</p>
        <x-ui.button variant="secondary" :href="route('admissions.apply')" target="_blank">Public form ↗</x-ui.button>
    </div>
    @include('livewire.base.data-table')
</div>
