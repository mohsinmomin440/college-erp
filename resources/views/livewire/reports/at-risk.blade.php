<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('reports.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">
                ← Reports Hub
            </a>
            <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">At-Risk Students</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">
                Evaluates active and detained students on attendance, published failed subjects, overdue fees (&gt;30d), and pending overdue assignments.
            </p>
        </div>

        @if ($canExport)
            <div class="flex items-center gap-2">
                <x-ui.button variant="secondary" wire:click="export('xlsx')" loading="export('xlsx')">Export Excel</x-ui.button>
                <x-ui.button variant="secondary" wire:click="export('pdf')" loading="export('pdf')">Export PDF</x-ui.button>
            </div>
        @endif
    </div>

    <div class="grid gap-4 sm:grid-cols-4">
        <x-ui.stat-card label="Evaluated" :value="(string) $counts['total']" />
        <x-ui.stat-card label="High risk" :value="(string) $counts['high']" />
        <x-ui.stat-card label="Medium risk" :value="(string) $counts['medium']" />
        <x-ui.stat-card label="Low risk" :value="(string) $counts['low']" />
    </div>

    <x-ui.card>
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-60">
                <x-form.select name="course_id" label="Course" :options="$courses" placeholder="All courses" wire:model.live="course_id" />
            </div>
            <div class="w-60">
                <x-form.select name="division_id" label="Division" :options="$divisions" placeholder="All divisions" wire:model.live="division_id" />
            </div>
            <div class="w-48">
                <x-form.select name="level" label="Risk band" :options="$levels" placeholder="All bands" wire:model.live="level" />
            </div>
        </div>
    </x-ui.card>

    <x-ui.card title="Student risk scores" :padded="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                <thead class="bg-slate-50 text-left text-xs font-medium uppercase text-slate-500 dark:bg-slate-800/60">
                    <tr>
                        <th class="px-4 py-3">Enrollment</th>
                        <th class="px-4 py-3">Student</th>
                        <th class="px-4 py-3">Class</th>
                        <th class="px-4 py-3 text-right">Attendance</th>
                        <th class="px-4 py-3 text-right">Failed</th>
                        <th class="px-4 py-3 text-right">Fee Overdue</th>
                        <th class="px-4 py-3 text-right">Pending Tasks</th>
                        <th class="px-4 py-3 text-right">Score</th>
                        <th class="px-4 py-3">Band</th>
                        <th class="px-4 py-3">Drivers</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($rows as $row)
                        <tr wire:key="risk-{{ $row['student_id'] }}">
                            <td class="px-4 py-3 font-mono text-xs text-slate-600 dark:text-slate-300">{{ $row['enrollment_no'] }}</td>
                            <td class="px-4 py-3 font-medium">
                                <a href="{{ route('students.show', $row['student_id']) }}" wire:navigate
                                   class="text-indigo-600 hover:underline dark:text-indigo-400">
                                    {{ $row['name'] }}
                                </a>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-500">{{ $row['course_code'] }} Sem {{ $row['semester_number'] }} · {{ $row['division_name'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['attendance_percent'] !== null ? number_format($row['attendance_percent'], 1).'%' : '—' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['failed_subjects'] }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['max_fee_overdue_days'] > 0 ? $row['max_fee_overdue_days'].'d' : '0' }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $row['pending_assignments'] }}</td>
                            <td class="px-4 py-3 text-right font-semibold tabular-nums">{{ $row['score'] }}</td>
                            <td class="px-4 py-3">
                                <x-ui.badge :color="$row['level']->color()">{{ $row['level']->label() }}</x-ui.badge>
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-600 dark:text-slate-300">
                                {{ $row['drivers'] !== [] ? implode(' · ', $row['drivers']) : 'None' }}
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="px-4 py-8 text-center text-sm text-slate-500">No students match the selected filters.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>
</div>
