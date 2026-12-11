<x-ui.card :title="'Edit '.$user->name" :description="'Employee code '.$user->login_id">
    <form wire:submit="save" class="space-y-6" novalidate>
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.input name="form.name" label="Full name" wire:model="form.name" required />
            <x-form.input name="form.email" label="Email" type="email" wire:model="form.email" required />
            <x-form.input name="form.phone" label="Phone" wire:model="form.phone" inputmode="tel" />
            @if ($user->faculty)
                @if ($canMoveDepartment)
                    <x-form.select name="form.department_id" label="Department" :options="$departments" wire:model="form.department_id" required />
                @else
                    <div>
                        <p class="mb-1 text-sm font-medium text-slate-700 dark:text-slate-300">Department</p>
                        <p class="py-2 text-sm">{{ $user->faculty->department->label() }}</p>
                    </div>
                @endif
            @endif
            <x-form.input name="form.designation" label="Designation" wire:model="form.designation" required />
            @if ($user->faculty)
                <x-form.input name="form.qualification" label="Qualification" wire:model="form.qualification" />
                <x-form.input name="form.experience_years" label="Experience (years)" type="number" min="0" max="60" wire:model="form.experience_years" />
            @endif
            <x-form.date name="form.joining_date" label="Joining date" wire:model="form.joining_date" />
        </div>
        <div class="sticky bottom-0 flex justify-end gap-2 border-t border-slate-200 bg-white/90 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90">
            <x-ui.button variant="secondary" :href="route('staff.show', $user)" wire:navigate>Back</x-ui.button>
            <x-ui.button type="submit" loading="save">Save</x-ui.button>
        </div>
    </form>
</x-ui.card>
