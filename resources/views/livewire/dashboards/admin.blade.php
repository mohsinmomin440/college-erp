<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Admin dashboard</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Institution-wide enrollment, attendance, finance, approvals, and risk overview.</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <x-ui.button size="sm" variant="secondary" :href="route('reports.index')" wire:navigate>Reports Hub</x-ui.button>
            <x-ui.button size="sm" :href="route('reports.at-risk')" wire:navigate>At-Risk Students</x-ui.button>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-6">
        <x-ui.stat-card label="Active students" :value="number_format($kpis['activeStudents'])" />
        <x-ui.stat-card label="Active faculty" :value="number_format($kpis['activeFaculty'])" />
        <x-ui.stat-card label="Overall attendance"
                         :value="$kpis['overallAttendancePercent'] !== null ? number_format($kpis['overallAttendancePercent'], 1).'%' : '—'" />
        <x-ui.stat-card label="Fee collection"
                         :value="number_format($kpis['feeCollectionRatePercent'], 1).'%'"
                         :hint="\App\Support\Money::ofPaise($kpis['feeCollectedPaise'])->format().' / '.\App\Support\Money::ofPaise($kpis['feeBilledPaise'])->format()" />
        <x-ui.stat-card label="Pending approvals" :value="(string) $kpis['pendingApprovalsCount']" />
        <x-ui.stat-card label="High-risk students" :value="(string) $kpis['highRiskCount']" />
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.card title="Active students by course">
            <x-ui.chart :chart="$charts['studentsByCourse']" empty-text="No courses or enrolled students yet." />
        </x-ui.card>
        <x-ui.card title="Monthly attendance trend (%)">
            <x-ui.chart :chart="$charts['attendanceMonthly']" empty-text="No submitted attendance sessions yet." />
        </x-ui.card>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="lg:col-span-2">
            <x-ui.card title="Monthly net fee collection (₹)">
                <x-ui.chart :chart="$charts['feeMonthly']" empty-text="No captured payments yet." />
            </x-ui.card>
        </div>

        <x-ui.card title="Pending approvals queue" :padded="false">
            <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                <li class="flex items-center justify-between px-4 py-3">
                    <a href="{{ route('admissions.index') }}" wire:navigate class="text-slate-700 hover:text-indigo-600 dark:text-slate-300">Open admissions</a>
                    <x-ui.badge :color="$kpis['pendingAdmissions'] > 0 ? 'amber' : 'slate'">{{ $kpis['pendingAdmissions'] }}</x-ui.badge>
                </li>
                <li class="flex items-center justify-between px-4 py-3">
                    <a href="{{ route('leave.approvals') }}" wire:navigate class="text-slate-700 hover:text-indigo-600 dark:text-slate-300">Leave requests</a>
                    <x-ui.badge :color="$kpis['pendingLeaves'] > 0 ? 'amber' : 'slate'">{{ $kpis['pendingLeaves'] }}</x-ui.badge>
                </li>
                <li class="flex items-center justify-between px-4 py-3">
                    <a href="{{ route('certificates.index') }}" wire:navigate class="text-slate-700 hover:text-indigo-600 dark:text-slate-300">Certificate requests</a>
                    <x-ui.badge :color="$kpis['pendingCertificates'] > 0 ? 'amber' : 'slate'">{{ $kpis['pendingCertificates'] }}</x-ui.badge>
                </li>
                <li class="flex items-center justify-between px-4 py-3">
                    <a href="{{ route('fees.approvals') }}" wire:navigate class="text-slate-700 hover:text-indigo-600 dark:text-slate-300">Refund requests</a>
                    <x-ui.badge :color="$kpis['pendingRefunds'] > 0 ? 'amber' : 'slate'">{{ $kpis['pendingRefunds'] }}</x-ui.badge>
                </li>
                <li class="flex items-center justify-between px-4 py-3">
                    <a href="{{ route('fees.approvals') }}" wire:navigate class="text-slate-700 hover:text-indigo-600 dark:text-slate-300">Concession requests</a>
                    <x-ui.badge :color="$kpis['pendingConcessions'] > 0 ? 'amber' : 'slate'">{{ $kpis['pendingConcessions'] }}</x-ui.badge>
                </li>
            </ul>
        </x-ui.card>
    </div>

    @include('livewire.dashboards._notices-card', ['notices' => $notices])
</div>
