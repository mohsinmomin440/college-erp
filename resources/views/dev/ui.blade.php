<x-layouts::app title="UI Kit">
    <div class="space-y-8">
        <x-ui.card title="Buttons" description="x-ui.button — variants and sizes">
            <div class="flex flex-wrap items-center gap-3">
                @foreach (['primary', 'secondary', 'success', 'danger', 'ghost'] as $variant)
                    <x-ui.button :variant="$variant">{{ ucfirst($variant) }}</x-ui.button>
                @endforeach
                <x-ui.button size="sm">Small</x-ui.button>
                <x-ui.button size="lg">Large</x-ui.button>
                <x-ui.button href="#links" variant="secondary">Link button</x-ui.button>
                <x-ui.button disabled>Disabled</x-ui.button>
            </div>
        </x-ui.card>

        <x-ui.card title="Badges" description="x-ui.badge — colour comes from Enum::color()">
            <div class="flex flex-wrap gap-2">
                @foreach ($badgeColors as $color)
                    <x-ui.badge :color="$color">{{ ucfirst($color) }}</x-ui.badge>
                @endforeach
            </div>
        </x-ui.card>

        <section aria-label="Stat cards" class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <x-ui.stat-card label="Students" value="1,248" hint="vs last year" :trend="4.2" />
            <x-ui.stat-card label="Today's attendance" value="86.4%" :trend="-1.3" />
            <x-ui.stat-card label="Fees collected (month)" :value="$sampleMoney->format()" />
            <x-ui.stat-card label="Pending admissions" value="12" hint="needs review" />
        </section>

        <x-ui.card title="Form controls" description="x-form.input / select / textarea / date / file inside a BaseForm (Livewire)">
            <livewire:dev.demo-form />
        </x-ui.card>

        <x-ui.card title="Data table" description="BaseDataTable — search, sort, filter, per-page, bulk select" :padded="true">
            <livewire:dev.demo-table />
        </x-ui.card>

        <x-ui.card title="Static table" description="x-ui.table">
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Head</th>
                    <th scope="col" class="px-4 py-3 text-right">Amount</th>
                </x-slot:head>
                <tr><td class="px-4 py-3">Tuition</td><td class="px-4 py-3 text-right tabular-nums">{{ money(4500000) }}</td></tr>
                <tr><td class="px-4 py-3">Library</td><td class="px-4 py-3 text-right tabular-nums">{{ money(50000) }}</td></tr>
            </x-ui.table>
        </x-ui.card>

        <x-ui.card title="Empty state" description="x-ui.empty-state">
            <x-ui.empty-state title="No students yet" description="Approve an admission or import students to get started.">
                <x-ui.button size="sm">Import students</x-ui.button>
            </x-ui.empty-state>
        </x-ui.card>

        <x-ui.card title="Modal, confirm & toast" description="x-ui.modal, x-ui.confirm, x-ui.toast">
            <div class="flex flex-wrap gap-3">
                <x-ui.button variant="secondary" x-on:click="$dispatch('open-modal', 'demo-modal')">Open modal</x-ui.button>
                <x-ui.button variant="danger" x-on:click="$dispatch('open-modal', 'demo-confirm')">Delete…</x-ui.button>
                @foreach (['success', 'error', 'warning', 'info'] as $type)
                    <x-ui.button variant="ghost" x-on:click="$dispatch('toast', { type: '{{ $type }}', message: '{{ ucfirst($type) }} toast' })">{{ ucfirst($type) }} toast</x-ui.button>
                @endforeach
            </div>
            <x-ui.modal name="demo-modal" title="Demo modal">
                <p class="text-sm text-slate-600 dark:text-slate-300">Keyboard accessible: Esc closes, focus is trapped.</p>
                <x-slot:footer>
                    <x-ui.button x-on:click="$dispatch('close-modal', 'demo-modal')">Done</x-ui.button>
                </x-slot:footer>
            </x-ui.modal>
            <x-ui.confirm name="demo-confirm" title="Delete record?" message="This cannot be undone." confirm-label="Delete" />
        </x-ui.card>
    </div>
</x-layouts::app>
