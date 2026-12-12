<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('reports.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">
                ← All reports
            </a>
            <h1 class="mt-1 text-xl font-semibold text-slate-900 dark:text-slate-100">{{ $report->title() }}</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">{{ $report->description() }}</p>
        </div>

        @if ($canExport)
            <div class="flex flex-wrap items-center gap-2">
                <x-ui.button variant="secondary" wire:click="export('xlsx')" loading="export('xlsx')">
                    {{ $willQueue ? 'Queue Excel (.xlsx)' : 'Export Excel' }}
                </x-ui.button>
                <x-ui.button variant="secondary" wire:click="export('pdf')" loading="export('pdf')">
                    {{ $willQueue ? 'Queue PDF' : 'Export PDF' }}
                </x-ui.button>
            </div>
        @endif
    </div>

    @if ($schema !== [])
        <x-ui.card>
            <div class="flex flex-wrap items-end gap-3">
                @foreach ($schema as $name => $def)
                    @if ($def['type'] === 'select')
                        <div class="w-60">
                            <x-form.select :name="'filters.'.$name"
                                           :label="$def['label']"
                                           :options="$def['options'] ?? []"
                                           :placeholder="$def['placeholder'] ?? null"
                                           wire:model.live="filters.{{ $name }}" />
                        </div>
                    @elseif ($def['type'] === 'date')
                        <div class="w-44">
                            <x-form.date :name="'filters.'.$name"
                                         :label="$def['label']"
                                         wire:model.live="filters.{{ $name }}" />
                        </div>
                    @elseif ($def['type'] === 'checkbox')
                        <label class="inline-flex items-center gap-2 pb-2 text-sm text-slate-700 dark:text-slate-300">
                            <input type="checkbox" wire:model.live="filters.{{ $name }}"
                                   class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                            {{ $def['label'] }}
                        </label>
                    @endif
                @endforeach
            </div>
        </x-ui.card>
    @endif

    @if ($summary !== [])
        <div class="grid gap-3 sm:grid-cols-4">
            @foreach ($summary as $label => $value)
                <x-ui.stat-card :label="$label" :value="$value" />
            @endforeach
        </div>
    @endif

    @if ($willQueue && $canExport)
        <p class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800 dark:bg-amber-500/10 dark:text-amber-300">
            This report contains {{ number_format($totalRows) }} rows (above 2,000). Exports run in the background and notify you when ready to download.
        </p>
    @endif

    <x-ui.card :title="'Results ('.number_format($totalRows).')'" :padded="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                <thead class="bg-slate-50 text-left text-xs font-medium uppercase text-slate-500 dark:bg-slate-800/60">
                    <tr>
                        @foreach ($headings as $heading)
                            <th class="px-4 py-3">{{ $heading }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($rows as $row)
                        <tr>
                            @foreach ($row as $cell)
                                <td class="px-4 py-2.5 text-slate-700 dark:text-slate-200">{{ $cell ?? '—' }}</td>
                            @endforeach
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ max(1, count($headings)) }}" class="px-4 py-8 text-center text-sm text-slate-500">
                                No matching records for the current filters.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    {{ $rows->links() }}
</div>
