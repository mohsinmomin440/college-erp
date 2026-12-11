<x-ui.card title="New staff member" description="An invitation with a set-password link (valid 48 hours) is emailed. No password is ever sent.">
    <form wire:submit="save" class="space-y-6" novalidate>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.input name="form.name" label="Full name" wire:model="form.name" required autocomplete="off" />
            <x-form.input name="form.email" label="Email" type="email" wire:model="form.email" required hint="The invite is sent here." />
            <x-form.input name="form.phone" label="Phone" wire:model="form.phone" inputmode="tel" />
            <x-form.select name="form.type" label="Staff type" :options="$types" wire:model.live="form.type" required :disabled="count($types) === 1" />
            @if ($form->isFaculty())
                <x-form.select name="form.department_id" label="Department" :options="$departments" wire:model="form.department_id" required :disabled="$departmentLocked && count($departments) === 1"
                               :hint="$departments === [] ? 'No departments yet — create one in Academic Setup first.' : null" />
            @endif
            <x-form.input name="form.designation" label="Designation" wire:model="form.designation" required />
            @if ($form->isFaculty())
                <x-form.input name="form.qualification" label="Qualification" wire:model="form.qualification" />
                <x-form.input name="form.experience_years" label="Experience (years)" type="number" min="0" max="60" wire:model="form.experience_years" />
            @endif
            <x-form.date name="form.joining_date" label="Joining date" wire:model="form.joining_date" />
        </div>
        <div class="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white/90 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
            <x-ui.button variant="secondary" :href="route('staff.index')" wire:navigate>Cancel</x-ui.button>
            <x-ui.button type="submit" loading="save">Create &amp; send invite</x-ui.button>
        </div>
    </form>
</x-ui.card>
