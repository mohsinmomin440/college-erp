<div class="grid gap-4 sm:grid-cols-3">
    <x-form.input name="form.name" label="Name" wire:model="form.name" placeholder="2026-27" required />
    <x-form.date name="form.start_date" label="Starts on" wire:model="form.start_date" required />
    <x-form.date name="form.end_date" label="Ends on" wire:model="form.end_date" required />
</div>
