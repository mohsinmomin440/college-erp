<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select name="form.academic_year_id" label="Academic year" :options="$years" wire:model="form.academic_year_id" required />
    <x-form.date name="form.date" label="Date" wire:model="form.date" required />
    <x-form.input name="form.title" label="Title" wire:model="form.title" placeholder="Diwali" required />
    <x-form.select name="form.type" label="Type" :options="$types" wire:model="form.type" required />
</div>
