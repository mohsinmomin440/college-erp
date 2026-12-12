<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Verify Mark Sheets</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Review submitted mark sheets in your department. Verify them for result calculation or return them with a comment.</p>
        </div>
        <div class="w-48">
            <x-form.select name="status" label="Status" :options="$statuses" placeholder="All statuses" wire:model.live="status" />
        </div>
    </div>

    <x-ui.card :padded="false">
        @if ($sheets->isEmpty())
            <x-ui.empty-state title="No mark sheets in this queue" description="Submitted mark sheets from your department will appear here." />
        @else
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Exam</th>
                    <th scope="col" class="px-4 py-3">Subject</th>
                    <th scope="col" class="px-4 py-3">Division</th>
                    <th scope="col" class="px-4 py-3">Submitted by</th>
                    <th scope="col" class="px-4 py-3">Status</th>
                    <th scope="col" class="px-4 py-3 text-right">Review</th>
                </x-slot:head>
                @foreach ($sheets as $sheet)
                    <tr>
                        <td class="px-4 py-3 font-medium">{{ $sheet->exam->name }}</td>
                        <td class="px-4 py-3">{{ $sheet->subject->label() }}</td>
                        <td class="px-4 py-3">{{ $sheet->division->label() }}</td>
                        <td class="px-4 py-3 text-sm text-slate-600">{{ $sheet->submitter?->name ?? '—' }}</td>
                        <td class="px-4 py-3"><x-ui.badge :color="$sheet->status->color()">{{ $sheet->status->label() }}</x-ui.badge></td>
                        <td class="px-4 py-3 text-right">
                            <x-ui.button size="sm" variant="secondary" :href="route('marks.sheet', $sheet)" wire:navigate>Review</x-ui.button>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>
</div>
