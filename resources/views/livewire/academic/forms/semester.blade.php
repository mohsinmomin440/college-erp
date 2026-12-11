<div class="grid gap-4 sm:grid-cols-3">
    <x-form.select name="form.course_id" label="Course" :options="$courses" wire:model="form.course_id" required />
    <x-form.input name="form.number" label="Number" type="number" min="1" max="12" wire:model="form.number" required />
    <x-form.input name="form.name" label="Name" wire:model="form.name" placeholder="Semester 1" required />
</div>
