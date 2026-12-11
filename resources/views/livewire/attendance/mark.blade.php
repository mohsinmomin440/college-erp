<div class="space-y-6">
    <x-ui.card>
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="text-sm">
                <p class="text-base font-semibold">{{ $session->allocation->subject->code }} {{ $session->allocation->subject->name }}</p>
                <p class="text-slate-600 dark:text-slate-300">{{ $session->division->label() }}{{ $session->batch ? ' · '.$session->batch->name : '' }}</p>
                <p class="text-slate-500">{{ $session->date->format('D, d M Y') }} · {{ $session->period->name }} ({{ $session->period->timeRange() }})
                    · {{ $session->marker->user->name }}{{ $session->marked_by !== $session->allocation->faculty_id ? ' (substitute)' : '' }}{{ $session->is_extra ? ' · extra lecture' : '' }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if ($session->submitted_at)
                    <x-ui.badge color="emerald">Submitted {{ $session->submitted_at->format('d M, H:i') }}</x-ui.badge>
                @else
                    <x-ui.badge color="amber">Not submitted</x-ui.badge>
                @endif
                @unless ($editable)
                    <x-ui.badge color="slate">Locked</x-ui.badge>
                @endunless
            </div>
        </div>
    </x-ui.card>

    @if ($editable)
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex flex-wrap gap-2">
                <x-ui.button size="sm" variant="secondary" wire:click="setAll('present')">All present</x-ui.button>
                <x-ui.button size="sm" variant="secondary" wire:click="setAll('absent')">All absent</x-ui.button>
                <x-ui.button size="sm" variant="secondary" wire:click="invert">Invert</x-ui.button>
            </div>
            <x-ui.button size="sm" variant="secondary" wire:click="toggleQr">{{ $showQr ? 'Hide QR' : 'Show QR for students' }}</x-ui.button>
        </div>

        @if ($qrImage)
            <x-ui.card title="Scan to mark yourself present" description="The code changes every few seconds and works only during this lecture. Students who scan turn Present below; submit when done.">
                <div wire:poll.15s="refreshRoll" class="flex justify-center"><img src="{{ $qrImage }}" alt="Attendance QR code" class="h-64 w-64"></div>
            </x-ui.card>
        @endif
    @endif

    <x-ui.card :title="'Class list ('.count($roster).')'" :padded="false">
        @if ($roster->isEmpty())
            <p class="px-4 py-6 text-center text-sm text-slate-500">No students in this {{ $session->batch ? 'batch' : 'division' }}.</p>
        @else
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Enrollment no.</th>
                    <th scope="col" class="px-4 py-3">Name</th>
                    <th scope="col" class="px-4 py-3">Status</th>
                    @if ($canOverride)<th scope="col" class="px-4 py-3">Change (with reason)</th>@endif
                </x-slot:head>
                @foreach ($roster as $student)
                    @php($current = $statuses[$student->id] ?? 'present')
                    @php($record = $records->get($student->id))
                    <tr wire:key="st-{{ $student->id }}">
                        <td class="px-4 py-2 tabular-nums">{{ $student->enrollment_no }}</td>
                        <td class="px-4 py-2">{{ $student->user->name }}
                            @if ($record?->via_qr)<span class="ml-1 text-xs text-indigo-600">QR</span>@endif
                            @foreach ($record?->overrides ?? [] as $o)
                                <p class="text-xs text-slate-500">{{ $o->old_status->label() }} → {{ $o->new_status->label() }}: {{ $o->reason }} ({{ $o->changer?->name ?? 'system' }})</p>
                            @endforeach
                        </td>
                        <td class="px-4 py-2">
                            @if ($editable)
                                <fieldset class="flex flex-wrap gap-1">
                                    <legend class="sr-only">Attendance of {{ $student->user->name }}</legend>
                                    @foreach ($statusOptions as $option)
                                        <label @class(['cursor-pointer rounded-md px-2 py-1 text-xs font-medium ring-1',
                                            'bg-emerald-600 text-white ring-emerald-600' => $current === $option->value && $option === App\Enums\AttendanceStatus::Present,
                                            'bg-rose-600 text-white ring-rose-600' => $current === $option->value && $option === App\Enums\AttendanceStatus::Absent,
                                            'bg-amber-500 text-white ring-amber-500' => $current === $option->value && $option === App\Enums\AttendanceStatus::Late,
                                            'bg-sky-600 text-white ring-sky-600' => $current === $option->value && $option === App\Enums\AttendanceStatus::Leave,
                                            'ring-slate-300 text-slate-600 dark:ring-slate-700 dark:text-slate-300' => $current !== $option->value])>
                                            <input type="radio" class="sr-only" wire:model.live="statuses.{{ $student->id }}" value="{{ $option->value }}">
                                            <span aria-hidden="true">{{ $option->short() }}</span><span class="sr-only">{{ $option->label() }}</span>
                                        </label>
                                    @endforeach
                                </fieldset>
                            @else
                                @php($shown = App\Enums\AttendanceStatus::tryFrom($current))
                                <x-ui.badge :color="$shown?->color() ?? 'slate'">{{ $shown?->label() ?? '—' }}</x-ui.badge>
                            @endif
                        </td>
                        @if ($canOverride)
                            <td class="px-4 py-2">
                                @if ($record)
                                    <div class="flex items-center gap-2">
                                        <select wire:model="overrideStatus.{{ $record->id }}" aria-label="New status for {{ $student->user->name }}" class="rounded-lg border-0 py-1 text-xs ring-1 ring-slate-300 dark:bg-slate-900 dark:ring-slate-700">
                                            <option value="">—</option>
                                            @foreach ($statusOptions as $option)<option value="{{ $option->value }}">{{ $option->label() }}</option>@endforeach
                                        </select>
                                        <x-ui.button size="sm" variant="secondary" wire:click="override({{ $record->id }})">Apply</x-ui.button>
                                    </div>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>

    @if ($canOverride)
        <x-ui.card title="Reason for changes" description="Required. Saved with every change you apply to this locked attendance.">
            <x-form.textarea name="overrideReason" label="Reason" wire:model="overrideReason" rows="2" />
        </x-ui.card>
    @endif

    @if ($editable)
        <form wire:submit="submit" class="sticky bottom-0 flex flex-wrap items-end justify-end gap-3 border-t border-slate-200 bg-white/90 py-3 backdrop-blur dark:border-slate-800 dark:bg-slate-900/90" novalidate>
            <div class="min-w-64 flex-1"><x-form.input name="topic" label="Topic taught (optional)" wire:model="topic" /></div>
            <x-ui.button type="submit" loading="submit">{{ $session->submitted_at ? 'Save changes' : 'Submit attendance' }}</x-ui.button>
        </form>
    @endif
</div>
