<div class="grid gap-6 lg:grid-cols-3">
    <x-ui.card title="Roles" :description="$user->name.' · '.$user->login_id">
        <form wire:submit="save" class="space-y-3">
            @foreach ($allRoles as $role)
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" value="{{ $role->name }}" wire:model="roles" @disabled($provisioned($role->name)) class="rounded border-slate-300 text-indigo-600">
                    {{ $labels($role->name) }}
                    @if ($provisioned($role->name))<span class="text-xs text-slate-400">(assigned by its own workflow)</span>@endif
                </label>
            @endforeach
            @error('roles.*')<p class="text-sm text-rose-600">{{ $message }}</p>@enderror
            <div class="flex justify-end gap-2 pt-2">
                <x-ui.button variant="secondary" :href="route('staff.show', $user)" wire:navigate>Back</x-ui.button>
                <x-ui.button type="submit" loading="save">Save roles</x-ui.button>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card class="lg:col-span-2" title="Effective permissions" description="Everything this user can do through all of their roles.">
        @if ($effective === [])
            <x-ui.empty-state title="No permissions" description="Assign a role to grant permissions." />
        @else
            <ul class="flex flex-wrap gap-2">
                @foreach ($effective as $permission)
                    <li><x-ui.badge color="indigo">{{ $permission }}</x-ui.badge></li>
                @endforeach
            </ul>
        @endif
    </x-ui.card>
</div>
