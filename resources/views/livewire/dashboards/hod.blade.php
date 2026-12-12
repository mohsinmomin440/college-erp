<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">HOD dashboard</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Department attendance, exam verification queue, faculty compliance, and risk flags.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-ui.button size="sm" variant="secondary" :href="route('marks.verify')" wire:navigate>Verify marks</x-ui.button>
            <x-ui.button size="sm" :href="route('reports.at-risk')" wire:navigate>Department At-Risk</x-ui.button>
        </div>
    </div>

    @if (! $hasDepartment)
        <x-ui.empty-state title="No department assigned" description="Ask an administrator to assign your faculty account as Head of a Department." />
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
            <x-ui.stat-card label="Dept students" :value="number_format($kpis['departmentStudents'])" />
            <x-ui.stat-card label="Dept faculty" :value="number_format($kpis['departmentFaculty'])" />
            <x-ui.stat-card label="Dept attendance"
                             :value="$kpis['departmentAttendancePercent'] !== null ? number_format($kpis['departmentAttendancePercent'], 1).'%' : '—'" />
            <x-ui.stat-card label="Shortage students" :value="(string) $kpis['shortageStudentsCount']" />
            <x-ui.stat-card label="High-risk students" :value="(string) $kpis['atRiskHighCount']" />
            <x-ui.stat-card label="Pending mark sheets" :value="(string) $kpis['pendingMarkVerificationsCount']"
                             :hint="$kpis['pendingLeavesCount'].' pending leaves'" />
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-ui.card title="Attendance by division (%)">
                <x-ui.chart :chart="$charts['attendanceByDivision']" empty-text="No submitted sessions yet in your department." />
            </x-ui.card>
            <x-ui.card title="Published CGPA distribution">
                <x-ui.chart :chart="$charts['cgpaDistribution']" empty-text="No published CGPA snapshots yet." />
            </x-ui.card>
        </div>

        <x-ui.card title="Faculty marking compliance watch (this month)" :padded="false">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                    <thead class="bg-slate-50 text-left text-xs font-medium uppercase text-slate-500 dark:bg-slate-800/60">
                        <tr>
                            <th class="px-4 py-3">Code</th>
                            <th class="px-4 py-3">Faculty</th>
                            <th class="px-4 py-3 text-right">Scheduled</th>
                            <th class="px-4 py-3 text-right">Submitted</th>
                            <th class="px-4 py-3 text-right">Compliance %</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                        @forelse ($complianceWatch as $row)
                            <tr>
                                <td class="px-4 py-2.5 font-mono text-xs text-slate-600 dark:text-slate-300">{{ $row['employee_code'] }}</td>
                                <td class="px-4 py-2.5 font-medium text-slate-900 dark:text-slate-100">{{ $row['faculty_name'] }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums">{{ $row['scheduled'] }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums">{{ $row['submitted'] }}</td>
                                <td class="px-4 py-2.5 text-right tabular-nums">
                                    {{ $row['percent'] !== null ? number_format($row['percent'], 1).'%' : '—' }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-6 text-center text-sm text-slate-500">No timetabled lectures scheduled this month yet.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-ui.card>
    @endif

    @include('livewire.dashboards._notices-card', ['notices' => $notices])
</div>
