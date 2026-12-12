<div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-44">
                <x-form.date name="fromDate" label="From date" wire:model.live="fromDate" />
            </div>
            <div class="w-44">
                <x-form.date name="toDate" label="To date" wire:model.live="toDate" />
            </div>
            @if ($fromDate !== '' || $toDate !== '')
                <x-ui.button size="sm" variant="secondary" wire:click="clearDates">All dates</x-ui.button>
            @endif
        </div>
        <p class="text-xs text-slate-500">Defaults to the last 7 days; newest entries first.</p>
    </div>

    @include('livewire.base.data-table')

    <x-ui.modal :name="$modal" title="Audit entry details" max-width="2xl">
        @if ($selectedActivity)
            <div class="space-y-4 text-sm">
                <dl class="grid gap-3 rounded-lg bg-slate-50 p-3 text-xs sm:grid-cols-2 dark:bg-slate-800/60">
                    <div>
                        <dt class="font-medium text-slate-500">Timestamp</dt>
                        <dd class="mt-0.5 text-slate-900 dark:text-slate-100">{{ $selectedActivity->created_at?->format(config('erp.formats.datetime')) }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-500">User</dt>
                        <dd class="mt-0.5 text-slate-900 dark:text-slate-100">{{ \App\Livewire\System\AuditLogIndex::causerLabel($selectedActivity) }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-500">Subject</dt>
                        <dd class="mt-0.5 font-mono text-slate-900 dark:text-slate-100">{{ \App\Livewire\System\AuditLogIndex::subjectLabel($selectedActivity) }}</dd>
                    </div>
                    <div>
                        <dt class="font-medium text-slate-500">Event / Log</dt>
                        <dd class="mt-0.5 text-slate-900 dark:text-slate-100">{{ $selectedActivity->event ?? '—' }} ({{ $selectedActivity->log_name ?? 'default' }})</dd>
                    </div>
                    <div class="sm:col-span-2">
                        <dt class="font-medium text-slate-500">Description</dt>
                        <dd class="mt-0.5 text-slate-900 dark:text-slate-100">{{ $selectedActivity->description }}</dd>
                    </div>
                </dl>

                @if ($selectedDiff['rows'] !== [])
                    <div>
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Field changes (Old → New)</h3>
                        <div class="overflow-x-auto rounded-lg border border-slate-200 dark:border-slate-700">
                            <table class="min-w-full divide-y divide-slate-200 text-xs dark:divide-slate-700">
                                <thead class="bg-slate-50 text-left font-medium text-slate-500 dark:bg-slate-800">
                                    <tr>
                                        <th class="px-3 py-2">Field</th>
                                        <th class="px-3 py-2">Old</th>
                                        <th class="px-3 py-2">New</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                    @foreach ($selectedDiff['rows'] as $row)
                                        <tr>
                                            <td class="px-3 py-2 font-mono font-medium text-slate-700 dark:text-slate-200">{{ $row['field'] }}</td>
                                            <td class="px-3 py-2 font-mono text-rose-700 dark:text-rose-300">{{ $row['old'] }}</td>
                                            <td class="px-3 py-2 font-mono text-emerald-700 dark:text-emerald-300">{{ $row['new'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endif

                @if ($selectedDiff['extra'] !== [])
                    <div>
                        <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Additional properties</h3>
                        <dl class="divide-y divide-slate-100 rounded-lg border border-slate-200 text-xs dark:divide-slate-800 dark:border-slate-700">
                            @foreach ($selectedDiff['extra'] as $key => $val)
                                <div class="flex justify-between gap-4 px-3 py-2">
                                    <dt class="font-mono font-medium text-slate-600 dark:text-slate-300">{{ $key }}</dt>
                                    <dd class="font-mono text-slate-900 dark:text-slate-100">{{ $val }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @endif

                <div class="flex justify-end border-t border-slate-200 pt-3 dark:border-slate-800">
                    <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js($modal))">Close</x-ui.button>
                </div>
            </div>
        @endif
    </x-ui.modal>
</div>
