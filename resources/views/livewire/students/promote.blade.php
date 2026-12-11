<div class="space-y-6">
    <x-ui.card title="Promotion" description="Run at semester end. Tick students who are detained; everyone else moves to the chosen division of the next semester (or is marked passed out after the last semester). Preview first — nothing is saved until you confirm.">
        <div class="grid gap-4 sm:grid-cols-2">
            <x-form.select name="from_division_id" label="From division" :options="$divisions" wire:model.live="from_division_id" required />
            @if ($lastSemester)
                <p class="self-end text-sm text-slate-600 dark:text-slate-300">Last semester: students will be marked <strong>passed out</strong>.</p>
            @elseif ($from_division_id !== '')
                <x-form.select name="to_division_id" label="To division (next semester)" :options="$targets" wire:model.live="to_division_id" required
                               :hint="$targets === [] ? 'Create the next-semester division in Academic Setup first.' : null" />
            @endif
        </div>
    </x-ui.card>

    @if ($from_division_id !== '')
        <x-ui.card title="Students ({{ $students->count() }})" :padded="false">
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Detain</th>
                    <th scope="col" class="px-4 py-3">Enrollment no.</th>
                    <th scope="col" class="px-4 py-3">Name</th>
                    <th scope="col" class="px-4 py-3">Status</th>
                </x-slot:head>
                @forelse ($students as $student)
                    <tr wire:key="p-{{ $student->id }}">
                        <td class="px-4 py-3"><input type="checkbox" value="{{ $student->id }}" wire:model.live="detained" aria-label="Detain {{ $student->user->name }}" class="rounded border-slate-300 text-amber-600"></td>
                        <td class="px-4 py-3 tabular-nums">{{ $student->enrollment_no }}</td>
                        <td class="px-4 py-3">{{ $student->user->name }}</td>
                        <td class="px-4 py-3"><x-ui.badge :color="$student->status->color()">{{ $student->status->label() }}</x-ui.badge></td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-slate-500">No students left in this division.</td></tr>
                @endforelse
            </x-ui.table>
        </x-ui.card>

        <div class="flex justify-end gap-2">
            <x-ui.button variant="secondary" wire:click="preview" loading="preview">Preview</x-ui.button>
            @if ($result && $result['dry_run'])
                <x-ui.button variant="success" wire:click="promote" loading="promote" wire:confirm="Promote these students now?">Confirm promotion</x-ui.button>
            @endif
        </div>
    @endif

    @if ($result)
        <x-ui.card :title="$result['dry_run'] ? 'Preview — nothing saved yet' : 'Promotion done'" aria-live="polite">
            <div class="flex flex-wrap gap-4 text-sm">
                <span>Promote: <strong class="text-emerald-600">{{ $result['promote'] }}</strong></span>
                <span>Passed out: <strong class="text-indigo-600">{{ $result['pass_out'] }}</strong></span>
                <span>Detained: <strong class="text-amber-600">{{ $result['detain'] }}</strong></span>
            </div>
        </x-ui.card>
    @endif
</div>
