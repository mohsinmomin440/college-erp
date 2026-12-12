<div class="inline-flex items-center gap-2">
    <a href="{{ route('exams.show', $exam) }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">Manage</a>
    @if ($exam->status === App\Enums\ExamStatus::Draft)
        <button type="button" wire:click="edit({{ $exam->id }})" class="text-xs font-medium text-slate-600 hover:text-slate-900 dark:text-slate-300">Edit</button>
        @if ($exam->schedules_count === 0)
            <button type="button" wire:click="delete({{ $exam->id }})" wire:confirm="Delete this draft exam?" class="text-xs font-medium text-rose-600 hover:underline">Delete</button>
        @endif
    @endif
</div>
