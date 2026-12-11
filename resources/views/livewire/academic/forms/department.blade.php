<div class="grid gap-4 sm:grid-cols-3">
    <div class="sm:col-span-2"><x-form.input name="form.name" label="Name" wire:model="form.name" placeholder="Computer Science" required /></div>
    <x-form.input name="form.code" label="Code" wire:model="form.code" placeholder="CS" required hint="Unique, e.g. CS" />
</div>
<p class="text-xs text-slate-500">The HOD is assigned from the staff profile (Staff → member → Make HOD).</p>
