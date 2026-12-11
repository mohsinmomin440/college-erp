@if (! $row->is_current && $row->is_active)
    <button type="button" wire:click="setCurrent({{ $row->id }})" wire:confirm="Make {{ $row->name }} the current academic year for everyone?" class="rounded-lg px-2 py-1 text-xs font-medium text-emerald-600 hover:bg-emerald-50 dark:hover:bg-slate-800">Set current</button>
@endif
