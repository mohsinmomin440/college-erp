<div class="flex justify-end gap-2">
    <a href="{{ route('notices.show', $notice) }}" wire:navigate class="text-sm font-medium text-slate-600 hover:text-indigo-600 dark:text-slate-300">{{ __('View') }}</a>
    @can('update', $notice)
        <button type="button" wire:click="edit({{ $notice->id }})" class="text-sm font-medium text-indigo-600 hover:underline">{{ __('Edit') }}</button>
    @endcan
    @can('delete', $notice)
        <button type="button" wire:click="delete({{ $notice->id }})" wire:confirm="{{ __('Delete this notice?') }}" class="text-sm font-medium text-rose-600 hover:underline">{{ __('Delete') }}</button>
    @endcan
</div>
