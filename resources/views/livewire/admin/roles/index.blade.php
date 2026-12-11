<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500 dark:text-slate-400">Roles are bundles of permissions. System roles cannot be renamed or deleted; the Super Admin bundle is locked.</p>
        <x-ui.button :href="route('admin.roles.create')" wire:navigate>New role</x-ui.button>
    </div>
    @include('livewire.base.data-table')
</div>
