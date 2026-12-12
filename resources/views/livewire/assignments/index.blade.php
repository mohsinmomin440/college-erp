<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500 dark:text-slate-400">
            {{ $canCreate ? 'Create assignments for your allocated subjects and grade student submissions.' : 'Monitor assignments and submission progress across classes.' }}
        </p>
        @if ($canCreate)
            <x-ui.button wire:click="create" loading="create">New assignment</x-ui.button>
        @endif
    </div>

    @include('livewire.base.data-table')

    @if ($canCreate)
        <x-ui.modal :name="$modal" :title="$editing ? 'Edit assignment' : 'New assignment'" max-width="2xl">
            <form wire:submit="save" class="space-y-4" novalidate>
                @if (! $editing)
                    <x-form.select name="form.subject_allocation_id" label="Subject & Division"
                                   :options="$allocationOptions" wire:model="form.subject_allocation_id" required />
                @endif

                <x-form.input name="form.title" label="Title" wire:model="form.title" maxlength="200" required />

                <x-form.textarea name="form.description" label="Instructions (Markdown supported)"
                                 wire:model="form.description" rows="5"
                                 hint="Raw HTML is stripped automatically." />

                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.input type="datetime-local" name="form.due_at" label="Due date & time"
                                  wire:model="form.due_at"
                                  :hint="$form->hasSubmissions ? 'Submissions exist — due date can only be extended.' : ''"
                                  required />
                    <x-form.input type="number" name="form.max_marks" label="Max marks"
                                  wire:model="form.max_marks" min="1" max="1000" required />
                </div>

                <label class="inline-flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                    <input type="checkbox" wire:model="form.allow_late"
                           class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                    Allow one late submission after the due date
                </label>

                <div class="space-y-2">
                    <x-form.file name="form.attachment" label="Brief attachment (optional, PDF/DOC/DOCX/ZIP/JPG/PNG up to 10 MB)"
                                 wire:model="form.attachment" />
                    @if ($form->existingAttachmentName)
                        <div class="flex items-center justify-between rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-600 dark:bg-slate-800 dark:text-slate-300">
                            <span>Current file: {{ $form->existingAttachmentName }}</span>
                            <label class="inline-flex items-center gap-1.5 text-rose-600">
                                <input type="checkbox" wire:model="form.remove_attachment" class="rounded border-slate-300 text-rose-600">
                                Remove
                            </label>
                        </div>
                    @endif
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js($modal))">Cancel</x-ui.button>
                    <x-ui.button type="submit" loading="save">{{ $editing ? 'Save changes' : 'Create assignment' }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
