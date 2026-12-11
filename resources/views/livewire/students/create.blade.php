<x-ui.card title="New student" description="Creates the student account (enrollment number, invite email) and links or creates the parent login by phone.">
    <form wire:submit="save" class="space-y-6" novalidate>
        <x-form.select name="form.division_id" label="Division" :options="$divisions" wire:model="form.division_id" required
                       :hint="$divisions === [] ? 'No active divisions in the current academic year.' : null" />
        @include('livewire.students._personal-fields')
        <fieldset class="grid gap-4 sm:grid-cols-2">
            <legend class="mb-2 text-sm font-semibold">Parent / guardian</legend>
            <x-form.input name="form.guardian_name" label="Name" wire:model="form.guardian_name" required />
            <x-form.select name="form.guardian_relation" label="Relation" :options="$relations" wire:model="form.guardian_relation" required />
            <x-form.input name="form.guardian_phone" label="Mobile" wire:model="form.guardian_phone" required hint="Siblings with the same parent mobile share one parent login." />
            <x-form.input name="form.guardian_email" label="Email" type="email" wire:model="form.guardian_email" />
            <x-form.input name="form.guardian_occupation" label="Occupation" wire:model="form.guardian_occupation" />
        </fieldset>
        <div class="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white/90 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
            <x-ui.button variant="secondary" :href="route('students.index')" wire:navigate>Cancel</x-ui.button>
            <x-ui.button type="submit" loading="save">Add student</x-ui.button>
        </div>
    </form>
</x-ui.card>
