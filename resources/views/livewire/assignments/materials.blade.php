<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500 dark:text-slate-400">
            {{ $canUpload ? 'Upload notes, slides, and question banks for subjects you teach.' : 'Browse uploaded study materials across departments.' }}
        </p>
        @if ($canUpload)
            <x-ui.button wire:click="create" loading="create">Upload material</x-ui.button>
        @endif
    </div>

    @include('livewire.base.data-table')

    @if ($canUpload)
        <x-ui.modal :name="$modal" title="Upload study material" max-width="lg">
            <form wire:submit="save" class="space-y-4" novalidate>
                <x-form.select name="form.subject_id" label="Subject"
                               :options="$uploadSubjectOptions" wire:model="form.subject_id" required />
                <x-form.input name="form.title" label="Title" wire:model="form.title" maxlength="200" required />
                <x-form.textarea name="form.description" label="Description (optional)" wire:model="form.description" rows="3" maxlength="2000" />
                <x-form.file name="form.file" label="File (PDF, DOC, DOCX, PPT, PPTX, ZIP up to 20 MB)" wire:model="form.file" required />

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js($modal))">Cancel</x-ui.button>
                    <x-ui.button type="submit" loading="save">Upload</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
