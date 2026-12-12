<div class="space-y-4">
    <div>
        <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">My Mark Sheets</h1>
        <p class="text-sm text-slate-500 dark:text-slate-400">Open a draft or returned sheet to enter marks, import Excel/CSV, and submit to your HOD for verification.</p>
    </div>

    <x-ui.card :padded="false">
        @if ($sheets->isEmpty())
            <x-ui.empty-state title="No mark sheets assigned yet" description="Mark sheets appear here once an exam enters Marks Entry for your allocated subjects." />
        @else
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Exam</th>
                    <th scope="col" class="px-4 py-3">Subject</th>
                    <th scope="col" class="px-4 py-3">Division</th>
                    <th scope="col" class="px-4 py-3">Status</th>
                    <th scope="col" class="px-4 py-3 text-right">Action</th>
                </x-slot:head>
                @foreach ($sheets as $sheet)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ $sheet->exam->name }}</div>
                            <div class="text-xs text-slate-500">{{ $sheet->exam->type->label() }} · {{ $sheet->exam->academicYear->name }}</div>
                        </td>
                        <td class="px-4 py-3">{{ $sheet->subject->label() }}</td>
                        <td class="px-4 py-3">{{ $sheet->division->label() }}</td>
                        <td class="px-4 py-3">
                            <x-ui.badge :color="$sheet->status->color()">{{ $sheet->status->label() }}</x-ui.badge>
                            @if ($sheet->return_comment)
                                <p class="mt-1 text-xs text-rose-600">Note: {{ $sheet->return_comment }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            <x-ui.button size="sm" variant="secondary" :href="route('marks.sheet', $sheet)" wire:navigate>
                                {{ $sheet->status->isEditable() ? 'Enter marks' : 'View' }}
                            </x-ui.button>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>
</div>
