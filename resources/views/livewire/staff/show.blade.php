<div class="grid gap-6 lg:grid-cols-3">
    <x-ui.card class="lg:col-span-2" title="Profile">
        <x-slot:actions>
            <div class="flex flex-wrap gap-2">
                @can('update', $user)
                    <x-ui.button variant="secondary" size="sm" :href="route('staff.edit', $user)" wire:navigate>Edit</x-ui.button>
                @endcan
                @can('manageRoles', $user)
                    <x-ui.button variant="secondary" size="sm" :href="route('admin.users.roles', $user)" wire:navigate>Roles</x-ui.button>
                @endcan
            </div>
        </x-slot:actions>
        <dl class="grid gap-4 text-sm sm:grid-cols-2">
            <div><dt class="text-slate-500">Name</dt><dd class="font-medium">{{ $user->name }}</dd></div>
            <div><dt class="text-slate-500">Employee code / login ID</dt><dd class="font-medium">{{ $user->login_id }}</dd></div>
            <div><dt class="text-slate-500">Email</dt><dd>{{ $user->email ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Phone</dt><dd>{{ $user->phone ?? '—' }}</dd></div>
            <div><dt class="text-slate-500">Status</dt><dd><x-ui.badge :color="$user->status->color()">{{ $user->status->label() }}</x-ui.badge></dd></div>
            <div>
                <dt class="text-slate-500">Roles</dt>
                <dd class="flex flex-wrap gap-1">
                    @forelse ($user->roles as $role)
                        @php($enum = App\Enums\RoleName::tryFrom($role->name))
                        <x-ui.badge :color="$enum?->color() ?? 'slate'">{{ $enum?->label() ?? $role->name }}</x-ui.badge>
                    @empty
                        —
                    @endforelse
                </dd>
            </div>
            @if ($user->faculty)
                <div><dt class="text-slate-500">Department</dt><dd>{{ $user->faculty->department->label() }} @if ($isHod)<x-ui.badge color="amber">HOD</x-ui.badge>@endif</dd></div>
                <div><dt class="text-slate-500">Designation</dt><dd>{{ $user->faculty->designation }}</dd></div>
                <div><dt class="text-slate-500">Qualification</dt><dd>{{ $user->faculty->qualification ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Experience</dt><dd>{{ $user->faculty->experience_years !== null ? $user->faculty->experience_years.' years' : '—' }}</dd></div>
                <div><dt class="text-slate-500">Joined</dt><dd>{{ $user->faculty->joining_date?->format(config('erp.formats.date')) ?? '—' }}</dd></div>
            @elseif ($user->staffProfile)
                <div><dt class="text-slate-500">Designation</dt><dd>{{ $user->staffProfile->designation }}</dd></div>
                <div><dt class="text-slate-500">Joined</dt><dd>{{ $user->staffProfile->joining_date?->format(config('erp.formats.date')) ?? '—' }}</dd></div>
            @endif
            <div><dt class="text-slate-500">Last login</dt><dd>{{ $user->last_login_at?->format(config('erp.formats.datetime')) ?? 'Never' }}</dd></div>
        </dl>
    </x-ui.card>

    @can('update', $user)
        <x-ui.card title="Account actions">
            <div class="flex flex-col gap-2">
                @if ($user->status === App\Enums\UserStatus::Invited)
                    <x-ui.button variant="secondary" wire:click="resendInvite({{ $user->id }})" loading="resendInvite">Resend invite</x-ui.button>
                @endif
                @if ($user->status === App\Enums\UserStatus::Active)
                    <x-ui.button variant="secondary" wire:click="sendPasswordReset({{ $user->id }})" loading="sendPasswordReset">Send password reset link</x-ui.button>
                @endif
                @can('assignHod', $user)
                    @if ($user->faculty && ! $isHod && $user->status === App\Enums\UserStatus::Active)
                        <x-ui.button variant="secondary" wire:click="assignHod({{ $user->id }})" wire:confirm="Make {{ $user->name }} HOD of {{ $user->faculty->department->name }}? The current HOD (if any) loses the role." loading="assignHod">Make HOD of {{ $user->faculty->department->code }}</x-ui.button>
                    @endif
                @endcan
                @if ($user->status === App\Enums\UserStatus::Active || $user->status === App\Enums\UserStatus::Invited)
                    <x-ui.button variant="danger" wire:click="deactivate({{ $user->id }})" wire:confirm="Deactivate {{ $user->name }}? They will be logged out everywhere. Nothing is deleted." loading="deactivate">Deactivate</x-ui.button>
                @else
                    <x-ui.button variant="success" wire:click="reactivate({{ $user->id }})" loading="reactivate">Reactivate</x-ui.button>
                @endif
            </div>
        </x-ui.card>
    @endcan
</div>
