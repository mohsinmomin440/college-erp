<div class="grid gap-4 sm:grid-cols-2">
    <x-form.input name="form.min_percent" label="From %" type="number" step="0.01" min="0" max="100" wire:model="form.min_percent" required />
    <x-form.input name="form.max_percent" label="To %" type="number" step="0.01" min="0" max="100" wire:model="form.max_percent" required hint="Inclusive, e.g. 80 – 89.99" />
    <x-form.input name="form.grade" label="Grade" wire:model="form.grade" placeholder="A+" required />
    <x-form.input name="form.grade_point" label="Grade point" type="number" step="0.01" min="0" max="10" wire:model="form.grade_point" required />
</div>
<label class="flex items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
    <input type="checkbox" wire:model="form.is_pass" class="rounded border-slate-300 text-indigo-600"> Passing grade
</label>
