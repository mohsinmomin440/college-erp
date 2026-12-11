<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select name="form.course_id" label="Course" :options="$courses" wire:model.live="form.course_id" required />
    <x-form.select name="form.semester_id" label="Semester" :options="$semesters" wire:model="form.semester_id" required
                   :hint="$form->course_id === '' ? 'Pick a course first.' : null" />
    <x-form.input name="form.code" label="Code" wire:model="form.code" placeholder="CS-301" required />
    <x-form.select name="form.type" label="Type" :options="$types" wire:model="form.type" required />
    <div class="sm:col-span-2"><x-form.input name="form.name" label="Name" wire:model="form.name" placeholder="Data Structures" required /></div>
    <x-form.input name="form.credits" label="Credits" type="number" min="0" max="20" wire:model="form.credits" required />
</div>
<fieldset class="grid gap-4 sm:grid-cols-3">
    <legend class="mb-2 text-sm font-medium text-slate-700 dark:text-slate-300">Marks (maximum / passing)</legend>
    <x-form.input name="form.internal_max" label="Internal max" type="number" min="0" wire:model="form.internal_max" required />
    <x-form.input name="form.external_max" label="External max" type="number" min="0" wire:model="form.external_max" required />
    <div></div>
    <x-form.input name="form.internal_pass" label="Internal pass" type="number" min="0" wire:model="form.internal_pass" required />
    <x-form.input name="form.external_pass" label="External pass" type="number" min="0" wire:model="form.external_pass" required />
    <x-form.input name="form.total_pass" label="Total pass" type="number" min="0" wire:model="form.total_pass" required />
</fieldset>
