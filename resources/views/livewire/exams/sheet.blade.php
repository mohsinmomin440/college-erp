<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            @if ($canEnter)
                <a href="{{ route('marks.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">← My Mark Sheets</a>
            @elseif ($canVerify)
                <a href="{{ route('marks.verify') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">← Verify Marks</a>
            @endif
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">{{ $sheet->subject->label() }} — {{ $sheet->division->label() }}</h1>
                <x-ui.badge :color="$sheet->status->color()">{{ $sheet->status->label() }}</x-ui.badge>
            </div>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                {{ $sheet->exam->name }} ({{ $sheet->exam->type->label() }}) ·
                Internal max {{ $sheet->subject->internal_max }}@if ($hasExternal) · External max {{ $sheet->subject->external_max }}@endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <x-ui.button size="sm" variant="secondary" wire:click="downloadTemplate" loading="downloadTemplate">Download template</x-ui.button>
            @if ($editable)
                <x-ui.button size="sm" variant="secondary" :href="route('marks.import', $sheet)" wire:navigate>Import Excel/CSV</x-ui.button>
                <x-ui.button size="sm" wire:click="submitSheet" wire:confirm="Submit this mark sheet to the HOD for verification?" loading="submitSheet">Submit for verification</x-ui.button>
            @endif
            @if ($canVerify && $sheet->status === App\Enums\MarkStatus::Submitted)
                <x-ui.button size="sm" variant="success" wire:click="verifySheet" wire:confirm="Verify all marks on this sheet?" loading="verifySheet">Verify</x-ui.button>
                <x-ui.button size="sm" variant="danger" wire:click="startReturn" loading="startReturn">Return</x-ui.button>
            @endif
            @if ($canReopen)
                <x-ui.button size="sm" variant="secondary" wire:click="startReopen" loading="startReopen">Reopen</x-ui.button>
            @endif
        </div>
    </div>

    @if ($sheet->return_comment)
        <div class="rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800 ring-1 ring-rose-600/20 dark:bg-rose-500/10 dark:text-rose-200">
            <strong>Returned by HOD:</strong> {{ $sheet->return_comment }}
        </div>
    @endif

    @if ($sheet->reopen_reason)
        <div class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-200">
            <strong>Reopened ({{ $sheet->reopen_reason }}):</strong> Subsequent edits are recorded in the revision history.
        </div>
    @endif

    @if ($missingIds !== [] && ! $sheet->status->isEditable())
        <div class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 ring-1 ring-amber-600/20 dark:bg-amber-500/10 dark:text-amber-200">
            <strong>{{ count($missingIds) }} student(s) missing marks</strong> (possibly added to the division after submission). Reopen the sheet to enter their marks before publishing.
        </div>
    @endif

    <x-ui.card :padded="false">
        @if ($roster->isEmpty())
            <x-ui.empty-state title="No students on roster" description="There are no eligible students enrolled for this mark sheet." />
        @else
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Enrollment</th>
                    <th scope="col" class="px-4 py-3">Student</th>
                    <th scope="col" class="px-4 py-3">Internal (max {{ $sheet->subject->internal_max }})</th>
                    @if ($hasExternal)
                        <th scope="col" class="px-4 py-3">External (max {{ $sheet->subject->external_max }})</th>
                        <th scope="col" class="px-4 py-3">Absent</th>
                    @endif
                    <th scope="col" class="px-4 py-3">Status</th>
                </x-slot:head>
                @foreach ($roster as $student)
                    @php($isMissing = in_array($student->id, $missingIds, true))
                    <tr wire:key="student-{{ $student->id }}">
                        <td class="px-4 py-3 font-medium">{{ $student->enrollment_no }}</td>
                        <td class="px-4 py-3">
                            <div>{{ $student->user->name }}</div>
                            @if (isset($rowErrors[$student->id]))
                                <p class="mt-1 text-xs text-rose-600">{{ $rowErrors[$student->id] }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            @if ($editable)
                                <input type="text" inputmode="decimal"
                                    wire:model.live.debounce.400ms="rows.{{ $student->id }}.internal"
                                    class="w-24 rounded-lg border border-slate-300 px-2.5 py-1.5 text-sm dark:border-slate-700 dark:bg-slate-800"
                                    placeholder="0–{{ $sheet->subject->internal_max }}">
                            @else
                                {{ $rows[$student->id]['internal'] !== '' ? $rows[$student->id]['internal'] : '—' }}
                            @endif
                        </td>
                        @if ($hasExternal)
                            <td class="px-4 py-3">
                                @if ($editable)
                                    <input type="text" inputmode="decimal"
                                        wire:model.live.debounce.400ms="rows.{{ $student->id }}.external"
                                        @disabled($rows[$student->id]['is_absent'] ?? false)
                                        class="w-24 rounded-lg border border-slate-300 px-2.5 py-1.5 text-sm disabled:bg-slate-100 dark:border-slate-700 dark:bg-slate-800 dark:disabled:bg-slate-900"
                                        placeholder="{{ ($rows[$student->id]['is_absent'] ?? false) ? 'AB' : '0–'.$sheet->subject->external_max }}">
                                @else
                                    {{ ($rows[$student->id]['is_absent'] ?? false) ? 'AB' : ($rows[$student->id]['external'] !== '' ? $rows[$student->id]['external'] : '—') }}
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($editable)
                                    <label class="inline-flex items-center gap-2 text-xs">
                                        <input type="checkbox" wire:model.live="rows.{{ $student->id }}.is_absent" class="rounded border-slate-300 text-indigo-600">
                                        Absent
                                    </label>
                                @else
                                    {{ ($rows[$student->id]['is_absent'] ?? false) ? 'Yes' : 'No' }}
                                @endif
                            </td>
                        @endif
                        <td class="px-4 py-3">
                            @if ($isMissing)
                                <x-ui.badge color="rose">Missing</x-ui.badge>
                            @elseif ($rows[$student->id]['is_absent'] ?? false)
                                <x-ui.badge color="slate">Absent</x-ui.badge>
                            @else
                                <x-ui.badge color="emerald">Entered</x-ui.badge>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>

    @if ($revisions->isNotEmpty())
        <x-ui.card title="Mark revision history" :padded="false">
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Student</th>
                    <th scope="col" class="px-4 py-3">Old</th>
                    <th scope="col" class="px-4 py-3">New</th>
                    <th scope="col" class="px-4 py-3">Reason</th>
                    <th scope="col" class="px-4 py-3">Changed by</th>
                </x-slot:head>
                @foreach ($revisions as $rev)
                    <tr>
                        <td class="px-4 py-3">{{ $rev->mark->student->user->name }}</td>
                        <td class="px-4 py-3 text-xs">{{ json_encode($rev->old_values) }}</td>
                        <td class="px-4 py-3 text-xs">{{ json_encode($rev->new_values) }}</td>
                        <td class="px-4 py-3 text-xs">{{ $rev->reason }}</td>
                        <td class="px-4 py-3 text-xs">{{ $rev->changer?->name ?? '—' }}</td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>
    @endif

    <x-ui.modal :name="App\Livewire\Exams\MarkSheetEditor::RETURN_MODAL" title="Return mark sheet" max-width="md">
        <form wire:submit="confirmReturn" class="space-y-4" novalidate>
            <x-form.textarea name="returnComment" label="Comment for faculty" wire:model="returnComment" rows="3" required />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\MarkSheetEditor::RETURN_MODAL))">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="danger" loading="confirmReturn">Return sheet</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal :name="App\Livewire\Exams\MarkSheetEditor::REOPEN_MODAL" title="Reopen verified mark sheet" max-width="md">
        <form wire:submit="confirmReopen" class="space-y-4" novalidate>
            <x-form.textarea name="reopenReason" label="Reason for reopening" wire:model="reopenReason" rows="3" required />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\MarkSheetEditor::REOPEN_MODAL))">Cancel</x-ui.button>
                <x-ui.button type="submit" loading="confirmReopen">Reopen sheet</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
