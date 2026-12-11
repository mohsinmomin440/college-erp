<div class="space-y-6">
    <x-ui.card title="Upload file" description="Excel (.xlsx) or CSV with a heading row. Every imported person gets an invitation email.">
        <form wire:submit="import" class="space-y-4" novalidate>
            <x-form.file name="file" label="File" wire:model="file" accept=".xlsx,.csv" required :hint="'Max '.config('erp.import.max_rows').' rows.'" />
            <x-form.select name="mode" label="If some rows are invalid" :options="$modes" :placeholder="null" wire:model="mode" />
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" wire:model="dryRun" class="rounded border-slate-300 text-indigo-600">
                Dry run (check the file, save nothing)
            </label>
            <div class="flex justify-end gap-2">
                <x-ui.button variant="secondary" :href="route('staff.index')" wire:navigate>Back</x-ui.button>
                <x-ui.button type="submit" loading="import">{{ $dryRun ? 'Check file' : 'Import' }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>

    <x-ui.card title="Columns">
        <p class="text-sm text-slate-600 dark:text-slate-300">Heading row (in this order is easiest):</p>
        <code class="mt-2 block overflow-x-auto rounded-lg bg-slate-100 p-3 text-xs dark:bg-slate-800">{{ implode(', ', $headings) }}</code>
        <ul class="mt-3 list-disc space-y-1 pl-5 text-sm text-slate-600 dark:text-slate-300">
            <li><strong>type</strong>: faculty, accountant or admin (only the types you may create).</li>
            <li><strong>department_code</strong>: required for faculty (e.g. CS).</li>
            <li><strong>joining_date</strong>: DD-MM-YYYY or YYYY-MM-DD.</li>
        </ul>
    </x-ui.card>

    @if ($result)
        <x-ui.card title="Result" aria-live="polite">
            <div class="mb-4 flex flex-wrap gap-4 text-sm">
                <span>Rows: <strong>{{ $result['total'] }}</strong></span>
                <span>Imported: <strong class="text-emerald-600">{{ $result['imported'] }}</strong></span>
                <span>With errors: <strong class="text-rose-600">{{ $result['failed'] }}</strong></span>
                @if ($result['dry_run'])<x-ui.badge color="indigo">Dry run</x-ui.badge>@endif
                @if ($result['aborted'])<x-ui.badge color="rose">Nothing saved</x-ui.badge>@endif
            </div>
            @if ($result['errors'] === [])
                <x-ui.empty-state title="No errors" description="Every row is valid." />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <th scope="col" class="px-4 py-3">Row</th>
                        <th scope="col" class="px-4 py-3">Problems</th>
                    </x-slot:head>
                    @foreach ($result['errors'] as $row => $messages)
                        <tr>
                            <td class="px-4 py-3 align-top tabular-nums">{{ $row }}</td>
                            <td class="px-4 py-3"><ul class="list-disc pl-4">@foreach ($messages as $m)<li>{{ $m }}</li>@endforeach</ul></td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
    @endif
</div>
