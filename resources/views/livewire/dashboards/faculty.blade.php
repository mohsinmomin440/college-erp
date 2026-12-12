<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Faculty dashboard</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Today's lectures, assignment grading queue, and attendance overview.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-ui.button size="sm" variant="secondary" :href="route('assignments.index')" wire:navigate>Assignments</x-ui.button>
            <x-ui.button size="sm" :href="route('attendance.index')" wire:navigate>Mark attendance</x-ui.button>
        </div>
    </div>

    @if (! $hasFaculty)
        <x-ui.empty-state title="No faculty profile linked" description="Contact an administrator to complete your faculty profile." />
    @else
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.stat-card label="Today's lectures" :value="(string) $kpis['todayLecturesCount']"
                             :hint="$dayBlocker ?? ($kpis['markedTodayCount'].' marked today')" />
            <x-ui.stat-card label="Marked today" :value="(string) $kpis['markedTodayCount']" />
            <x-ui.stat-card label="Pending grading" :value="(string) $kpis['pendingGradingCount']" />
            <x-ui.stat-card label="Draft / returned mark sheets" :value="(string) $kpis['draftMarkSheetsCount']" />
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-ui.card title="Today's timetable ({{ today()->format('d M Y') }})" :padded="false">
                <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    @forelse ($todayLectures as $lec)
                        @php($session = $lec['session'])
                        <li class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <div>
                                <p class="font-medium text-slate-900 dark:text-slate-100">{{ $lec['label'] }}</p>
                                <p class="text-xs text-slate-500">
                                    {{ $lec['period']->name }} ({{ $lec['period']->timeRange() }})
                                    @if ($lec['entry']?->room) · Room {{ $lec['entry']->room->name }} @endif
                                </p>
                            </div>
                            <div>
                                @if ($session && $session->submitted_at)
                                    <x-ui.badge color="emerald">Submitted</x-ui.badge>
                                @elseif ($session)
                                    <a href="{{ route('attendance.session', $session) }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">Resume →</a>
                                @else
                                    <a href="{{ route('attendance.index') }}" wire:navigate class="text-xs font-medium text-amber-600 hover:underline">Open →</a>
                                @endif
                            </div>
                        </li>
                    @empty
                        <li class="px-4 py-6 text-center text-sm text-slate-500">
                            {{ $dayBlocker ?? 'No lectures scheduled for today.' }}
                        </li>
                    @endforelse
                </ul>
            </x-ui.card>

            <x-ui.card title="Pending assignment grading" :padded="false">
                <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                    @forelse ($ungradedSubmissions as $sub)
                        <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                            <div>
                                <p class="font-medium text-slate-900 dark:text-slate-100">{{ $sub['student_name'] }} ({{ $sub['enrollment_no'] }})</p>
                                <p class="text-xs text-slate-500">{{ $sub['subject_code'] }} · {{ $sub['assignment_title'] }}</p>
                            </div>
                            <div class="flex items-center gap-2">
                                @if ($sub['is_late'])
                                    <x-ui.badge color="amber">Late</x-ui.badge>
                                @endif
                                <a href="{{ route('assignments.show', $sub['assignment_id']) }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">Grade →</a>
                            </div>
                        </li>
                    @empty
                        <li class="px-4 py-6 text-center text-sm text-slate-500">All student submissions are graded.</li>
                    @endforelse
                </ul>
            </x-ui.card>
        </div>

        <div class="grid gap-6 lg:grid-cols-2">
            <x-ui.card title="Subject attendance %">
                <x-ui.chart :chart="$charts['attendanceBySubject']" empty-text="No submitted lectures for your subjects yet." />
            </x-ui.card>
            <x-ui.card title="Submission grading progress">
                <x-ui.chart :chart="$charts['submissionStatus']" empty-text="No assignment submissions yet." />
            </x-ui.card>
        </div>
    @endif

    @include('livewire.dashboards._notices-card', ['notices' => $recentNotices])
</div>
