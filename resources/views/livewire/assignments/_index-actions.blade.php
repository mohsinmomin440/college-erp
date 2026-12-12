<div class="flex justify-end gap-2">
    <a href="{{ route('assignments.show', $assignment) }}" wire:navigate
       class="text-sm font-medium text-slate-600 hover:text-indigo-600 dark:text-slate-300">Submissions</a>
    @can('update', $assignment)
        <button type="button" wire:click="edit({{ $assignment->id }})"
                class="text-sm font-medium text-indigo-600 hover:underline">Edit</button>
    @endcan
    @can('delete', $assignment)
        @if (($assignment->submissions_count ?? 0) === 0)
            <button type="button" wire:click="delete({{ $assignment->id }})"
                    wire:confirm="Delete this assignment?"
                    class="text-sm font-medium text-rose-600 hover:underline">Delete</button>
        @endif
    @endcan
</div>
