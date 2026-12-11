<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select name="form.academic_year_id" label="Academic year" :options="$years" wire:model="form.academic_year_id" required />
    <x-form.select name="form.course_id" label="Course" :options="$courses" wire:model.live="form.course_id" required />
    <x-form.select name="form.semester_id" label="Semester" :options="$semesters" wire:model="form.semester_id" required
                   :hint="$form->course_id === '' ? 'Pick a course first.' : null" />
    <x-form.input name="form.name" label="Division" wire:model="form.name" placeholder="A" required />
    <x-form.input name="form.capacity" label="Capacity (seats)" type="number" min="1" max="500" wire:model="form.capacity" required />
</div>
