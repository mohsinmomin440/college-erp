<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select name="form.department_id" label="Department" :options="$departments" wire:model="form.department_id" required />
    <x-form.input name="form.code" label="Code" wire:model="form.code" placeholder="BCA" required />
    <div class="sm:col-span-2"><x-form.input name="form.name" label="Name" wire:model="form.name" placeholder="Bachelor of Computer Applications" required /></div>
    <x-form.input name="form.duration_years" label="Duration (years)" type="number" min="1" max="6" wire:model="form.duration_years" required />
    <x-form.input name="form.total_semesters" label="Semesters" type="number" min="1" max="12" wire:model="form.total_semesters" required
                  hint="Semesters 1…N are created for you. Lowering it removes unused extra semesters." />
    <x-form.input name="form.credits_required" label="Credits required" type="number" min="1" wire:model="form.credits_required" />
</div>
