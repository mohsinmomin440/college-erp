<div class="grid gap-4 sm:grid-cols-3">
    <x-form.input name="form.name" label="Name" wire:model="form.name" placeholder="Lecture 1" required />
    <x-form.input name="form.start_time" label="Starts" type="time" wire:model="form.start_time" required />
    <x-form.input name="form.end_time" label="Ends" type="time" wire:model="form.end_time" required />
</div>
<label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
    <input type="checkbox" wire:model="form.is_break" class="rounded border-slate-300 text-indigo-600"> Break (no lectures can be scheduled)
</label>
