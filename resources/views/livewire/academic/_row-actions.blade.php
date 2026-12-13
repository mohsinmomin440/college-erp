@can('update', $row)
    <div class="flex flex-wrap justify-end gap-1">
        @if ($extraView)
            @include($extraView, ['row' => $row])
        @endif
        <button type="button" wire:click="edit({{ $row->getKey() }})" class="rounded-lg px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:hover:bg-slate-800">Edit</button>
        @if ($hasActiveFlag)
            @if ($row->is_active)
                <button type="button" wire:click="toggleActive({{ $row->getKey() }})" class="rounded-lg px-2 py-1 text-xs font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">Deactivate</button>
            @else
                <button type="button" wire:click="toggleActive({{ $row->getKey() }})" class="rounded-lg px-2 py-1 text-xs font-medium text-emerald-600 hover:bg-emerald-50 dark:hover:bg-slate-800">Activate</button>
            @endif
        @endif
        <button type="button" wire:click="delete({{ $row->getKey() }})" wire:confirm="Delete this {{ $noun }}? This is only allowed while nothing uses it." class="rounded-lg px-2 py-1 text-xs font-medium text-rose-600 hover:bg-rose-50 dark:hover:bg-slate-800">Delete</button>
    </div>
@else
    {{-- HODs cannot edit divisions but may assign batches in their own department. --}}
    @if ($row instanceof \App\Models\Division)
        <div class="flex flex-wrap justify-end gap-1">
            @include('livewire.academic._division-assign-batches', ['row' => $row])
        </div>
    @endif
@endcan
