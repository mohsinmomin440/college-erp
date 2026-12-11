<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select name="form.division_id" label="Division" :options="$divisions" wire:model="form.division_id" required
                   :hint="$divisions === [] ? 'No divisions in the selected year.' : null" />
    <x-form.input name="form.name" label="Batch" wire:model="form.name" placeholder="A1" required />
</div>
