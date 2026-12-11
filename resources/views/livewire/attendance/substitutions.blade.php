<div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="w-48"><x-form.date name="date" label="Date" wire:model.live="date" /></div>
        <p class="text-sm text-slate-500">The substitute takes attendance for that one lecture; the weekly timetable does not change.</p>
    </div>
    <x-ui.card :padded="false">
        <x-ui.table>
            <x-slot:head>
                <th scope="col" class="px-4 py-3">Period</th><th scope="col" class="px-4 py-3">Lecture</th>
                <th scope="col" class="px-4 py-3">Faculty</th><th scope="col" class="px-4 py-3">Substitute</th>
            </x-slot:head>
            @forelse ($entries as $entry)
                @php($session = $sessions->get($entry->id))
                <tr wire:key="sub-{{ $entry->id }}">
                    <td class="px-4 py-3">{{ $entry->period->name }}<br><span class="text-xs text-slate-500">{{ $entry->period->timeRange() }}</span></td>
                    <td class="px-4 py-3">{{ $entry->allocation->subject->code }} · {{ $entry->division->label() }}{{ $entry->batch ? ' · '.$entry->batch->name : '' }}</td>
                    <td class="px-4 py-3">{{ $entry->faculty->user->name }}</td>
                    <td class="px-4 py-3">
                        @if ($session && $session->marked_by !== $entry->faculty_id)
                            <x-ui.badge color="indigo">{{ $session->marker->user->name }}</x-ui.badge>
                        @elseif ($session?->submitted_at)
                            <span class="text-xs text-slate-500">Attendance taken</span>
                        @else
                            <div class="flex items-center gap-2">
                                <select wire:model="substitute.{{ $entry->id }}" aria-label="Substitute for {{ $entry->allocation->subject->code }}" class="rounded-lg border-0 py-1 text-sm ring-1 ring-slate-300 dark:bg-slate-900 dark:ring-slate-700">
                                    <option value="">Choose…</option>
                                    @foreach ($faculty as $id => $name)
                                        @if ($id !== $entry->faculty_id)<option value="{{ $id }}">{{ $name }}</option>@endif
                                    @endforeach
                                </select>
                                <x-ui.button size="sm" variant="secondary" wire:click="assign({{ $entry->id }})">Assign</x-ui.button>
                            </div>
                            @error("substitute.$entry->id")<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-slate-500">No lectures on this day.</td></tr>
            @endforelse
        </x-ui.table>
    </x-ui.card>
</div>
