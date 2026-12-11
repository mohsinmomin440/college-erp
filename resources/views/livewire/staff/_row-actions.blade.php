@php($status = $row->status)
<div class="flex flex-wrap justify-end gap-1">
    <a href="{{ route('staff.show', $row) }}" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:hover:bg-slate-800">View</a>
    @can('update', $row)
        <a href="{{ route('staff.edit', $row) }}" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">Edit</a>
        @if ($status === App\Enums\UserStatus::Invited)
            <button type="button" wire:click="resendInvite({{ $row->id }})" class="rounded-lg px-2 py-1 text-xs font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">Resend invite</button>
        @endif
        @if ($status === App\Enums\UserStatus::Active || $status === App\Enums\UserStatus::Invited)
            <button type="button" wire:click="deactivate({{ $row->id }})" wire:confirm="Deactivate {{ $row->name }}? They will be logged out everywhere. Nothing is deleted." class="rounded-lg px-2 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50 dark:hover:bg-slate-800">Deactivate</button>
        @else
            <button type="button" wire:click="reactivate({{ $row->id }})" class="rounded-lg px-2 py-1 text-xs font-medium text-emerald-600 hover:bg-emerald-50 dark:hover:bg-slate-800">Reactivate</button>
        @endif
    @endcan
</div>
