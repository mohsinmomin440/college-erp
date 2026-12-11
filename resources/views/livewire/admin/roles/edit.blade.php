<form wire:submit="save" class="space-y-6" novalidate>
    <x-ui.card :title="$role ? 'Role details' : 'New role'" :description="$locked ? 'The Super Admin role always has every administrative permission. It cannot be changed.' : null">
        <div class="max-w-md">
            <x-form.input name="form.name" label="Name" wire:model="form.name" required :disabled="$isSystem || $locked" :hint="$isSystem ? 'System roles cannot be renamed.' : 'Stored as a slug, e.g. exam-cell.'" />
        </div>
    </x-ui.card>

    <x-ui.card title="Permissions">
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
            @foreach ($groups as $group => $permissions)
                <fieldset>
                    <legend class="mb-2 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $group }}</legend>
                    <div class="space-y-2">
                        @foreach ($permissions as $permission => $description)
                            <label class="flex items-start gap-2 text-sm">
                                <input type="checkbox" value="{{ $permission }}" wire:model="form.permissions" @disabled($locked) class="mt-0.5 rounded border-slate-300 text-indigo-600">
                                <span>{{ $description }} <span class="block text-xs text-slate-400">{{ $permission }}</span></span>
                            </label>
                        @endforeach
                    </div>
                </fieldset>
            @endforeach
        </div>
        @error('form.permissions.*')<p class="mt-2 text-sm text-rose-600">{{ $message }}</p>@enderror
    </x-ui.card>

    <div class="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white/90 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
        <x-ui.button variant="secondary" :href="route('admin.roles.index')" wire:navigate>Back</x-ui.button>
        @unless ($locked)
            <x-ui.button type="submit" loading="save">Save</x-ui.button>
        @endunless
    </div>
</form>
