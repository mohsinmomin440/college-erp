<div class="flex justify-end gap-2">
    <a href="{{ route('materials.download', $material) }}"
       class="text-sm font-medium text-slate-600 hover:text-indigo-600 dark:text-slate-300">Download</a>
    @can('delete', $material)
        <button type="button" wire:click="delete({{ $material->id }})"
                wire:confirm="Delete this study material?"
                class="text-sm font-medium text-rose-600 hover:underline">Delete</button>
    @endcan
</div>
