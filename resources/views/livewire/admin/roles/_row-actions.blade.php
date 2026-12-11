<div class="flex justify-end gap-1">
    <a href="{{ route('admin.roles.edit', $row->id) }}" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:hover:bg-slate-800">{{ $row->name === App\Enums\RoleName::SuperAdmin->value ? 'View' : 'Edit' }}</a>
    @can('delete', $row)
        <button type="button" wire:click="delete({{ $row->id }})" wire:confirm="Delete the role {{ $row->name }}?" class="rounded-lg px-2 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50 dark:hover:bg-slate-800">Delete</button>
    @endcan
</div>
