<x-ui.card title="Personal details" description="Changing the email sends future links to the new address; it must be confirmed again.">
    <form wire:submit="save" class="space-y-6" novalidate>
        @include('livewire.students._personal-fields')
        <div class="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white/90 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
            <x-ui.button variant="secondary" :href="route('students.show', $studentId)" wire:navigate>Cancel</x-ui.button>
            <x-ui.button type="submit" loading="save">Save</x-ui.button>
        </div>
    </form>
</x-ui.card>
