<div class="grid gap-4 sm:grid-cols-3">
    <x-form.input name="form.name" label="Name" wire:model="form.name" placeholder="Room 101" required />
    <x-form.select name="form.type" label="Type" :options="$types" wire:model="form.type" required />
    <x-form.input name="form.capacity" label="Capacity" type="number" min="1" max="1000" wire:model="form.capacity" required />
</div>
