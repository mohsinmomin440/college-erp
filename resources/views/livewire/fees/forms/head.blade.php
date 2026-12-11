<div class="grid gap-4">
    <x-form.input name="form.name" label="Name" wire:model="form.name" placeholder="Tuition" required />
    <label class="flex items-center gap-2 text-sm"><input type="checkbox" wire:model="form.is_refundable" class="rounded border-slate-300 text-indigo-600"> Refundable</label>
</div>
