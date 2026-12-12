<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500 dark:text-slate-400">Create exams, schedule papers with clash detection, generate hall tickets, and manage mark entry and results.</p>
        @can('create', App\Models\Exam::class)
            <x-ui.button wire:click="create" loading="create">New exam</x-ui.button>
        @endcan
    </div>

    @include('livewire.base.data-table')

    <x-ui.modal :name="$modal" :title="$editing ? 'Edit exam' : 'New exam'" max-width="xl">
        <form wire:submit="save" class="space-y-4" novalidate>
            <div class="grid gap-4 sm:grid-cols-2">
                <x-form.select name="form.academic_year_id" label="Academic year" :options="$years" wire:model="form.academic_year_id" required />
                <x-form.select name="form.semester_id" label="Course & semester" :options="$semesters" wire:model="form.semester_id" required />
                <x-form.input name="form.name" label="Exam name" wire:model="form.name" placeholder="End Semester Exam Nov 2026" required />
                <x-form.select name="form.type" label="Exam type" :options="$types" wire:model="form.type" required />
                <x-form.date name="form.start_date" label="Start date" wire:model="form.start_date" required />
                <x-form.date name="form.end_date" label="End date" wire:model="form.end_date" required />
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js($modal))">Cancel</x-ui.button>
                <x-ui.button type="submit" loading="save">{{ $editing ? 'Save changes' : 'Create exam' }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
