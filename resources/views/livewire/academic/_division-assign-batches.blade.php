@can('assignBatches', $row)
    <a href="{{ route('academic.divisions.batches', $row) }}" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:text-indigo-400 dark:hover:bg-indigo-950/40">{{ __('Assign batches') }}</a>
@endcan
