<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <nav class="flex gap-2" aria-label="Report">
            @foreach ($tabs as $name)
                <button type="button" wire:click="$set('tab', '{{ $name }}')" @class(['rounded-lg px-3 py-1.5 text-sm font-medium',
                    'bg-indigo-600 text-white' => $tab === $name, 'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => $tab !== $name])
                    @if ($tab === $name) aria-current="page" @endif>{{ ['division' => 'Division sheet', 'shortage' => 'Shortage list', 'compliance' => 'Marking compliance'][$name] }}</button>
            @endforeach
        </nav>

        @can('reports.view')
            <div class="flex flex-wrap items-center gap-3 text-xs font-medium">
                <a href="{{ route('reports.show', 'attendance.subject-wise') }}" wire:navigate class="text-indigo-600 hover:underline dark:text-indigo-400">Subject-wise summary</a>
                <a href="{{ route('reports.show', 'attendance.month-wise') }}" wire:navigate class="text-indigo-600 hover:underline dark:text-indigo-400">Month-wise trend</a>
                @can('reports.export')
                    <a href="{{ route('reports.show', $tab === 'compliance' ? 'attendance.compliance' : 'attendance.shortages') }}" wire:navigate class="text-indigo-600 hover:underline dark:text-indigo-400">PDF / Excel Hub →</a>
                @endcan
            </div>
        @endcan
    </div>

    <div class="flex flex-wrap items-end gap-3">
        @if ($tab !== 'compliance')
            <div class="w-72"><x-form.select name="division_id" label="Division" :options="$divisions" wire:model.live="division_id" :placeholder="$tab === 'shortage' ? 'All divisions' : 'Choose…'" /></div>
        @endif
        <div class="w-40"><x-form.date name="from" label="From" wire:model.live="from" /></div>
        <div class="w-40"><x-form.date name="to" label="To" wire:model.live="to" /></div>
    </div>

    @if ($tab === 'division')
        @isset($sheet)
            <x-ui.card :padded="false">
                <x-ui.table>
                    <x-slot:head>
                        <th scope="col" class="px-3 py-3">Student</th>
                        @foreach ($sheet['subjects'] as $subject)<th scope="col" class="px-3 py-3 text-right" title="{{ $subject->name }}">{{ $subject->code }}</th>@endforeach
                        <th scope="col" class="px-3 py-3 text-right">Overall</th>
                    </x-slot:head>
                    @forelse ($sheet['students'] as $row)
                        <tr>
                            <td class="px-3 py-2"><span class="tabular-nums">{{ $row['student']->enrollment_no }}</span> {{ $row['student']->user->name }}</td>
                            @foreach ($sheet['subjects'] as $subject)
                                @php($p = $row['cells'][$subject->id] ?? null)
                                <td class="px-3 py-2 text-right">@include('livewire.attendance._percent', ['percent' => $p, 'band' => $reports->band($p)])</td>
                            @endforeach
                            <td class="px-3 py-2 text-right">@include('livewire.attendance._percent', ['percent' => $row['overall'], 'band' => $row['band']])</td>
                        </tr>
                    @empty
                        <tr><td colspan="{{ $sheet['subjects']->count() + 2 }}" class="px-4 py-6 text-center text-sm text-slate-500">No students in this division.</td></tr>
                    @endforelse
                </x-ui.table>
            </x-ui.card>
        @else
            <x-ui.empty-state title="Pick a division" description="Subject-wise attendance % of every student in the division." />
        @endisset
    @elseif ($tab === 'shortage')
        <p class="text-sm text-slate-500">Below {{ $minimum }}% is a shortage (red); below {{ $minimum + $buffer }}% is a warning (amber).</p>
        <x-ui.card :padded="false">
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Student</th><th scope="col" class="px-4 py-3">Division</th>
                    <th scope="col" class="px-4 py-3">Subject</th><th scope="col" class="px-4 py-3 text-right">Attended / held</th><th scope="col" class="px-4 py-3 text-right">%</th>
                </x-slot:head>
                @forelse ($shortages as $row)
                    @php($student = $students->get($row['student_id']))
                    <tr>
                        <td class="px-4 py-2"><a href="{{ route('attendance.student', $row['student_id']) }}" wire:navigate class="text-indigo-600 hover:underline">{{ $student?->enrollment_no }}</a> {{ $student?->user->name }}</td>
                        <td class="px-4 py-2">{{ $student?->division?->label() }}</td>
                        <td class="px-4 py-2">{{ $subjects->get($row['subject_id'])?->code }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $row['attended'] }} / {{ $row['held'] }}</td>
                        <td class="px-4 py-2 text-right">@include('livewire.attendance._percent', $row)</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-sm text-slate-500">No student is below {{ $minimum + $buffer }}% in this period.</td></tr>
                @endforelse
            </x-ui.table>
        </x-ui.card>
    @else
        <x-ui.card :padded="false">
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Faculty</th><th scope="col" class="px-4 py-3 text-right">Lectures in timetable</th>
                    <th scope="col" class="px-4 py-3 text-right">Attendance submitted</th><th scope="col" class="px-4 py-3 text-right">%</th>
                </x-slot:head>
                @forelse ($compliance as $row)
                    <tr>
                        <td class="px-4 py-2">{{ $row['faculty']->user->name }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $row['scheduled'] }}</td>
                        <td class="px-4 py-2 text-right tabular-nums">{{ $row['submitted'] }}</td>
                        <td class="px-4 py-2 text-right">@include('livewire.attendance._percent', ['percent' => $row['percent'], 'band' => $reports->band($row['percent'])])</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-slate-500">No timetabled lectures in this period.</td></tr>
                @endforelse
            </x-ui.table>
        </x-ui.card>
    @endif
</div>
