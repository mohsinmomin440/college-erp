<a href="{{ route('academic.batches', ['filters' => ['academic_year_id' => $row->academic_year_id, 'division_id' => $row->id]]) }}" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">Batches</a>
@can('assignBatches', $row)
    <a href="{{ route('academic.divisions.batches', $row) }}" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-indigo-600 hover:bg-indigo-50 dark:text-indigo-400 dark:hover:bg-indigo-950/40">{{ __('Assign batches') }}</a>
@endcan

