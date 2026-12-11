<div class="grid gap-4 sm:grid-cols-2">
    <x-form.select name="form.division_id" label="Division" :options="$divisions" wire:model.live="form.division_id" required
                   :hint="$divisions === [] ? 'No divisions in the selected year.' : null" />
    <x-form.select name="form.subject_id" label="Subject" :options="$subjects" wire:model="form.subject_id" required
                   :hint="$form->division_id === '' ? 'Pick a division first.' : ($subjects === [] ? 'This semester has no active subjects.' : null)" />
    <x-form.select name="form.batch_id" label="Batch" :options="$batches" placeholder="Whole division" wire:model="form.batch_id"
                   hint="Pick a batch for practicals taught to one sub-group." />
    <x-form.select name="form.faculty_id" label="Faculty" :options="$faculty" wire:model="form.faculty_id" required />
</div>
