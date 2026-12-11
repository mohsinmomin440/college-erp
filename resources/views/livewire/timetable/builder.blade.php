<div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="w-full max-w-sm">
            <x-form.select name="division_id" label="Division" :options="$divisions" wire:model.live="division_id" />
        </div>
        <p class="text-sm text-slate-500 dark:text-slate-400">Click + to add a lecture. A faculty member, room, division or batch cannot be in two places in the same period.</p>
    </div>

    @if ($division === null)
        <x-ui.empty-state title="Pick a division" :description="$divisions === [] ? 'No divisions you can manage in this academic year.' : 'Choose a division to see and edit its weekly timetable.'" />
    @else
        @include('livewire.timetable._grid', ['editable' => true, 'showDivision' => false])

        <x-ui.modal :name="$modal" :title="$editingId ? 'Edit lecture' : 'Add lecture'" max-width="xl">
            <form wire:submit="save" class="space-y-4" novalidate>
                @error('form')
                    <div class="rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-300" role="alert">{{ $message }}</div>
                @enderror
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.select name="day_of_week" label="Day" :options="App\Enums\Weekday::options()" wire:model="day_of_week" required />
                    <x-form.select name="period_id" label="Period" :options="$periods->where('is_break', false)->mapWithKeys(fn ($p) => [$p->id => $p->name.' ('.$p->timeRange().')'])->all()" wire:model="period_id" required />
                </div>
                <x-form.select name="subject_allocation_id" label="Subject · faculty" :options="$allocations" wire:model="subject_allocation_id" required
                               :hint="$allocations === [] ? 'No subject allocations for this division. Add them in Academic Setup.' : null" />
                <x-form.select name="room_id" label="Room" :options="$rooms" wire:model="room_id" />
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-form.date name="effective_from" label="Effective from" wire:model="effective_from" hint="Empty = start of the year." />
                    <x-form.date name="effective_to" label="Effective to" wire:model="effective_to" hint="Empty = end of the year." />
                </div>
                <div class="flex justify-between gap-2">
                    <div>
                        @if ($editingId)
                            <x-ui.button variant="danger" wire:click="delete({{ $editingId }})" wire:confirm="Remove this lecture from the timetable? Attendance already taken is kept.">Remove</x-ui.button>
                        @endif
                    </div>
                    <div class="flex gap-2">
                        <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js($modal))">Cancel</x-ui.button>
                        <x-ui.button type="submit" loading="save">Save</x-ui.button>
                    </div>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
