@can('update', $structure)
    <div class="flex flex-wrap justify-end gap-1">
        <button type="button" wire:click="preview({{ $structure->id }})" class="rounded-lg px-2 py-1 text-xs font-medium text-emerald-600 hover:bg-emerald-50 dark:hover:bg-slate-800">Generate invoices</button>
        <a href="{{ route('fees.structures.edit', $structure) }}" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:hover:bg-slate-800">Edit</a>
        @if ($structure->invoices_count === 0)
            <button type="button" wire:click="delete({{ $structure->id }})" wire:confirm="Delete this fee structure?" class="rounded-lg px-2 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50 dark:hover:bg-slate-800">Delete</button>
        @endif
    </div>
@else
    <a href="{{ route('fees.structures.edit', $structure) }}" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:hover:bg-slate-800">View</a>
@endcan
