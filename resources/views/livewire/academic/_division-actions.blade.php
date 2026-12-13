<a href="{{ route('academic.batches', ['filters' => ['academic_year_id' => $row->academic_year_id, 'division_id' => $row->id]]) }}" wire:navigate class="rounded-lg px-2 py-1 text-xs font-medium text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800">Batches</a>
@include('livewire.academic._division-assign-batches', ['row' => $row])

