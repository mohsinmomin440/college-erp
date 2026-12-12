<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Result Reports</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Rank lists, subject-wise pass percentages, averages, and grade distributions.</p>
            @can('reports.view')
                <div class="mt-1 flex flex-wrap gap-3 text-xs font-medium">
                    <a href="{{ route('reports.show', $tab === 'subjects' ? 'exams.subject-analysis' : 'exams.rank-list') }}" wire:navigate class="text-indigo-600 hover:underline dark:text-indigo-400">Export PDF / Reports Hub →</a>
                    <a href="{{ route('reports.show', 'exams.cgpa-distribution') }}" wire:navigate class="text-indigo-600 hover:underline dark:text-indigo-400">CGPA distribution</a>
                </div>
            @endcan
        </div>
        <div class="flex flex-wrap gap-3">
            <div class="w-64">
                <x-form.select name="exam_id" label="Exam" :options="$exams" :placeholder="null" wire:model.live="exam_id" />
            </div>
            @if ($divisions !== [])
                <div class="w-40">
                    <x-form.select name="division_id" label="Division" :options="$divisions" placeholder="All divisions" wire:model.live="division_id" />
                </div>
            @endif
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3 dark:border-slate-800">
        <div class="flex flex-wrap gap-2">
            @foreach ($tabs as $key => $label)
                <button type="button" wire:click="$set('tab', '{{ $key }}')"
                    @class([
                        'rounded-lg px-3 py-1.5 text-sm font-medium transition',
                        'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' => $tab === $key,
                        'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => $tab !== $key,
                    ])>
                    {{ $label }}
                </button>
            @endforeach
        </div>
        @if ($exam)
            @if ($tab === 'ranks')
                <x-ui.button size="sm" variant="secondary" wire:click="exportRanks" loading="exportRanks">Export Excel</x-ui.button>
            @else
                <x-ui.button size="sm" variant="secondary" wire:click="exportSubjectAnalysis" loading="exportSubjectAnalysis">Export Excel</x-ui.button>
            @endif
        @endif
    </div>

    @if (! $exam)
        <x-ui.empty-state title="No result exams available" description="Result reports appear once an External or Supplementary exam exists." />
    @elseif ($tab === 'ranks' && $ranks)
        <x-ui.card title="Rank list / Toppers" :padded="false">
            <x-slot:actions>
                @if ($ranks['provisional'])
                    <x-ui.badge color="amber">Provisional</x-ui.badge>
                @endif
            </x-slot:actions>
            @if ($ranks['rows'] === [])
                <x-ui.empty-state title="No passing students yet" description="Only Pass results appear on the rank list." />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <th scope="col" class="px-4 py-3">Rank</th>
                        <th scope="col" class="px-4 py-3">Enrollment</th>
                        <th scope="col" class="px-4 py-3">Student</th>
                        <th scope="col" class="px-4 py-3">Division</th>
                        <th scope="col" class="px-4 py-3 text-right">Total</th>
                        <th scope="col" class="px-4 py-3 text-right">%</th>
                        <th scope="col" class="px-4 py-3 text-right">SGPA</th>
                    </x-slot:head>
                    @foreach ($ranks['rows'] as $row)
                        <tr>
                            <td class="px-4 py-3 font-semibold">#{{ $row['rank'] }}</td>
                            <td class="px-4 py-3">{{ $row['enrollment_no'] }}</td>
                            <td class="px-4 py-3 font-medium">{{ $row['name'] }}</td>
                            <td class="px-4 py-3">{{ $row['division'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['total_marks'] }} / {{ $row['max_marks'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['percentage'] }}%</td>
                            <td class="px-4 py-3 text-right tabular-nums font-semibold">{{ $row['sgpa'] }}</td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
    @elseif ($tab === 'subjects' && $analysis)
        <x-ui.card title="Subject-wise analysis" :padded="false">
            <x-slot:actions>
                @if ($analysis['provisional'])
                    <x-ui.badge color="amber">Provisional</x-ui.badge>
                @endif
            </x-slot:actions>
            @if ($analysis['rows'] === [])
                <x-ui.empty-state title="No subjects scheduled" description="Schedule subjects on this exam to see subject-wise analytics." />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <th scope="col" class="px-4 py-3">Subject</th>
                        <th scope="col" class="px-4 py-3 text-right">Appeared</th>
                        <th scope="col" class="px-4 py-3 text-right">Absent</th>
                        <th scope="col" class="px-4 py-3 text-right">Passed</th>
                        <th scope="col" class="px-4 py-3 text-right">Pass %</th>
                        <th scope="col" class="px-4 py-3 text-right">Avg</th>
                        <th scope="col" class="px-4 py-3 text-right">Highest</th>
                        <th scope="col" class="px-4 py-3">Grades</th>
                    </x-slot:head>
                    @foreach ($analysis['rows'] as $row)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $row['code'] }} {{ $row['name'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['appeared'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['absent'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['passed'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['pass_percent'] !== null ? $row['pass_percent'].'%' : '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['average'] ?? '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['highest'] ?? '—' }}</td>
                            <td class="px-4 py-3 text-xs text-slate-600">
                                {{ collect($row['grades'])->map(fn ($c, $g) => "{$g}: {$c}")->implode(' · ') ?: '—' }}
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
    @endif
</div>
