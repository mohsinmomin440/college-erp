@php($dateFmt = config('erp.formats.date'))
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <a href="{{ route('exams.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">← Exams</a>
            <div class="mt-1 flex flex-wrap items-center gap-2">
                <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">{{ $exam->name }}</h1>
                <x-ui.badge :color="$exam->type->color()">{{ $exam->type->label() }}</x-ui.badge>
                <x-ui.badge :color="$exam->status->color()">{{ $exam->status->label() }}</x-ui.badge>
            </div>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                {{ $exam->semester->course->code }} · {{ $exam->semester->name }} · {{ $exam->academicYear->name }} ·
                {{ $exam->start_date->format($dateFmt) }} – {{ $exam->end_date->format($dateFmt) }}
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if ($exam->status === App\Enums\ExamStatus::Draft)
                <x-ui.button wire:click="advanceStatus('scheduled')" wire:confirm="Lock the schedule and mark this exam as Scheduled?" loading="advanceStatus">Confirm schedule</x-ui.button>
            @elseif ($exam->status === App\Enums\ExamStatus::Scheduled)
                <x-ui.button wire:click="advanceStatus('marks_entry')" wire:confirm="Open marks entry and create mark sheets for all divisions?" loading="advanceStatus">Open marks entry</x-ui.button>
            @elseif ($exam->status === App\Enums\ExamStatus::MarksEntry)
                <x-ui.button wire:click="advanceStatus('verification')" wire:confirm="Move exam to Verification?" loading="advanceStatus">Move to verification</x-ui.button>
            @endif
        </div>
    </div>

    <div class="flex flex-wrap gap-2 border-b border-slate-200 pb-3 dark:border-slate-800">
        @foreach (['schedule' => 'Schedule', 'hall-tickets' => 'Hall tickets', 'mark-sheets' => 'Mark sheets', 'results' => 'Results'] as $key => $label)
            <button type="button" wire:click="$set('tab', '{{ $key }}')"
                @class([
                    'rounded-lg px-3 py-1.5 text-sm font-medium transition',
                    'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' => $tab === $key,
                    'text-slate-600 hover:bg-slate-100 dark:text-slate-300 dark:hover:bg-slate-800' => $tab !== $key,
                ])>
                {{ $label }}
            </button>
        @endforeach
    </div>

    @if ($tab === 'schedule')
        <x-ui.card title="Examination schedule" :description="$exam->status === App\Enums\ExamStatus::Draft ? 'Add papers with date, time, optional room and max marks. Clashes are blocked automatically.' : 'Schedule is locked after Draft.'">
            <x-slot:actions>
                @if ($exam->status === App\Enums\ExamStatus::Draft)
                    <x-ui.button size="sm" wire:click="startSchedule" loading="startSchedule">Add paper</x-ui.button>
                @endif
            </x-slot:actions>

            @if ($schedules->isEmpty())
                <x-ui.empty-state title="No papers scheduled" description="Add subjects to this exam schedule before confirming it." />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <th scope="col" class="px-4 py-3">Date</th>
                        <th scope="col" class="px-4 py-3">Time</th>
                        <th scope="col" class="px-4 py-3">Subject</th>
                        <th scope="col" class="px-4 py-3">Room</th>
                        <th scope="col" class="px-4 py-3 text-right">Max marks</th>
                        @if ($exam->status === App\Enums\ExamStatus::Draft)
                            <th scope="col" class="px-4 py-3 text-right">Actions</th>
                        @endif
                    </x-slot:head>
                    @foreach ($schedules as $row)
                        <tr>
                            <td class="px-4 py-3">{{ $row->date->format($dateFmt) }}</td>
                            <td class="px-4 py-3">{{ $row->timeWindow() }}</td>
                            <td class="px-4 py-3 font-medium">{{ $row->subject->label() }}</td>
                            <td class="px-4 py-3">{{ $row->room?->name ?? '—' }}</td>
                            <td class="px-4 py-3 text-right">{{ $row->max_marks }}</td>
                            @if ($exam->status === App\Enums\ExamStatus::Draft)
                                <td class="px-4 py-3 text-right">
                                    <button type="button" wire:click="startSchedule({{ $row->id }})" class="text-xs font-medium text-indigo-600 hover:underline">Edit</button>
                                    <button type="button" wire:click="deleteSchedule({{ $row->id }})" wire:confirm="Remove this paper?" class="ml-3 text-xs font-medium text-rose-600 hover:underline">Remove</button>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
    @elseif ($tab === 'hall-tickets')
        <x-ui.card title="Hall tickets" description="Generated idempotently for enrolled students. Fee defaulters and short-attendance students are blocked when enabled.">
            <x-slot:actions>
                @if ($exam->status->isAtLeast(App\Enums\ExamStatus::Scheduled))
                    <x-ui.button size="sm" wire:click="generateHallTickets" loading="generateHallTickets">Generate hall tickets</x-ui.button>
                @endif
            </x-slot:actions>

            @if (! $exam->status->isAtLeast(App\Enums\ExamStatus::Scheduled))
                <x-ui.empty-state title="Confirm schedule first" description="Hall tickets can be generated once the exam status is Scheduled or later." />
            @elseif ($tickets->isEmpty())
                <x-ui.empty-state title="No hall tickets generated yet" description="Click Generate hall tickets to issue ticket numbers for eligible students." />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <th scope="col" class="px-4 py-3">Ticket No.</th>
                        <th scope="col" class="px-4 py-3">Enrollment</th>
                        <th scope="col" class="px-4 py-3">Student</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                        <th scope="col" class="px-4 py-3">Details</th>
                        <th scope="col" class="px-4 py-3 text-right">Actions</th>
                    </x-slot:head>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $ticket->ticket_no }}</td>
                            <td class="px-4 py-3">{{ $ticket->student->enrollment_no }}</td>
                            <td class="px-4 py-3">{{ $ticket->student->user->name }}</td>
                            <td class="px-4 py-3">
                                @if ($ticket->isIssued() && $ticket->override_by !== null)
                                    <x-ui.badge color="indigo">Overridden</x-ui.badge>
                                @elseif ($ticket->isIssued())
                                    <x-ui.badge color="emerald">Issued</x-ui.badge>
                                @else
                                    <x-ui.badge color="rose">Blocked</x-ui.badge>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-500">
                                @if ($ticket->override_reason)
                                    Override by {{ $ticket->overriddenBy?->name }}: {{ $ticket->override_reason }}
                                @elseif ($ticket->blocked_reasons)
                                    {{ implode(' ', $ticket->blocked_reasons) }}
                                @else
                                    Issued {{ $ticket->issued_at?->format($dateFmt) }}
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($ticket->isIssued())
                                    <a href="{{ route('exams.hall-tickets.download', $ticket) }}" target="_blank" class="text-xs font-medium text-indigo-600 hover:underline">Download PDF</a>
                                @elseif ($canOverride)
                                    <button type="button" wire:click="startOverride({{ $ticket->id }})" class="text-xs font-medium text-amber-600 hover:underline">Override</button>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
    @elseif ($tab === 'mark-sheets')
        <x-ui.card title="Mark sheets" description="One mark sheet per scheduled subject × division. All sheets must be Verified before computing results.">
            @if ($markSheets->isEmpty())
                <x-ui.empty-state title="No mark sheets created yet" description="Mark sheets are created automatically when the exam transitions to Marks Entry." />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <th scope="col" class="px-4 py-3">Subject</th>
                        <th scope="col" class="px-4 py-3">Division</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                        <th scope="col" class="px-4 py-3">Submitted / Verified</th>
                        <th scope="col" class="px-4 py-3 text-right">Open</th>
                    </x-slot:head>
                    @foreach ($markSheets as $sheet)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $sheet->subject->label() }}</td>
                            <td class="px-4 py-3">{{ $sheet->division->name }}</td>
                            <td class="px-4 py-3">
                                <x-ui.badge :color="$sheet->status->color()">{{ $sheet->status->label() }}</x-ui.badge>
                                @if (($missingCounts[$sheet->id] ?? 0) > 0)
                                    <span class="ml-1 text-xs text-rose-600">({{ $missingCounts[$sheet->id] }} missing)</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-500">
                                @if ($sheet->verified_at)
                                    Verified by {{ $sheet->verifier?->name }} on {{ $sheet->verified_at->format($dateFmt) }}
                                @elseif ($sheet->submitted_at)
                                    Submitted by {{ $sheet->submitter?->name }} on {{ $sheet->submitted_at->format($dateFmt) }}
                                @else
                                    Pending faculty entry
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('marks.sheet', $sheet) }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">View</a>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
    @elseif ($tab === 'results')
        <x-ui.card title="Exam results" description="Compute results while in Verification, review them, and publish (Admin only).">
            <x-slot:actions>
                @if ($exam->type->producesResult() && $exam->status === App\Enums\ExamStatus::Verification)
                    <div class="flex flex-wrap gap-2">
                        <x-ui.button size="sm" variant="secondary" wire:click="computeResults" loading="computeResults">Compute results</x-ui.button>
                        @if ($canPublish)
                            <x-ui.button size="sm" variant="success" x-on:click="$dispatch('open-modal', 'confirm-publish')">Publish results</x-ui.button>
                        @endif
                    </div>
                @endif
            </x-slot:actions>

            @if (! $exam->type->producesResult())
                <x-ui.empty-state title="No SGPA results for {{ $exam->type->label() }} exams" description="Internal and Practical exams record marks only and do not compute SGPA/CGPA results." />
            @elseif ($results->isEmpty())
                <x-ui.empty-state title="Results not computed yet" description="Verify all mark sheets and move the exam to Verification, then click Compute results." />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <th scope="col" class="px-4 py-3">Enrollment</th>
                        <th scope="col" class="px-4 py-3">Student</th>
                        <th scope="col" class="px-4 py-3 text-right">Total</th>
                        <th scope="col" class="px-4 py-3 text-right">%</th>
                        <th scope="col" class="px-4 py-3 text-right">SGPA</th>
                        <th scope="col" class="px-4 py-3">Status</th>
                        <th scope="col" class="px-4 py-3 text-right">Actions</th>
                    </x-slot:head>
                    @foreach ($results as $result)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $result->student->enrollment_no }}</td>
                            <td class="px-4 py-3">
                                <div>{{ $result->student->user->name }}</div>
                                @if ($result->withheld_reason)
                                    <p class="text-xs text-rose-600">Withheld: {{ $result->withheld_reason }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $result->total_marks }} / {{ $result->max_marks }}</td>
                            <td class="px-4 py-3 text-right tabular-nums">{{ $result->percentage }}%</td>
                            <td class="px-4 py-3 text-right tabular-nums font-medium">{{ $result->sgpa ?? '—' }}</td>
                            <td class="px-4 py-3"><x-ui.badge :color="$result->result_status->color()">{{ $result->result_status->label() }}</x-ui.badge></td>
                            <td class="px-4 py-3 text-right space-x-2">
                                @if ($result->isPublishedAndVisible())
                                    <a href="{{ route('results.marksheet', $result) }}" target="_blank" class="text-xs font-medium text-indigo-600 hover:underline">Marksheet PDF</a>
                                @endif
                                @if ($canWithhold)
                                    @if ($result->result_status === $withheldStatus)
                                        <button type="button" wire:click="releaseWithhold({{ $result->id }})" class="text-xs font-medium text-emerald-600 hover:underline">Release</button>
                                    @else
                                        <button type="button" wire:click="startWithhold({{ $result->id }})" class="text-xs font-medium text-amber-600 hover:underline">Withhold</button>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
    @endif

    <x-ui.modal :name="App\Livewire\Exams\ExamShow::SCHEDULE_MODAL" :title="$editingScheduleId ? 'Edit scheduled paper' : 'Schedule paper'" max-width="lg">
        <form wire:submit="saveSchedule" class="space-y-4" novalidate>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <x-form.select name="scheduleForm.subject_id" label="Subject" :options="$subjects" wire:model.live="scheduleForm.subject_id" required />
                </div>
                <x-form.date name="scheduleForm.date" label="Exam date" wire:model="scheduleForm.date" required />
                <x-form.input name="scheduleForm.max_marks" type="number" label="Max marks" wire:model="scheduleForm.max_marks" placeholder="Auto" />
                <x-form.input name="scheduleForm.start_time" type="time" label="Start time" wire:model="scheduleForm.start_time" required />
                <x-form.input name="scheduleForm.end_time" type="time" label="End time" wire:model="scheduleForm.end_time" required />
                <div class="sm:col-span-2">
                    <x-form.select name="scheduleForm.room_id" label="Room (optional)" :options="$rooms" placeholder="No specific room" wire:model="scheduleForm.room_id" />
                </div>
            </div>
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\ExamShow::SCHEDULE_MODAL))">Cancel</x-ui.button>
                <x-ui.button type="submit" loading="saveSchedule">Save paper</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal :name="App\Livewire\Exams\ExamShow::OVERRIDE_MODAL" title="Override hall ticket block" max-width="md">
        <form wire:submit="saveOverride" class="space-y-4" novalidate>
            <x-form.textarea name="overrideReason" label="Reason for override" wire:model="overrideReason" rows="3" required />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\ExamShow::OVERRIDE_MODAL))">Cancel</x-ui.button>
                <x-ui.button type="submit" loading="saveOverride">Issue hall ticket</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal :name="App\Livewire\Exams\ExamShow::WITHHOLD_MODAL" title="Withhold student result" max-width="md">
        <form wire:submit="saveWithhold" class="space-y-4" novalidate>
            <x-form.textarea name="withholdReason" label="Reason for withholding" wire:model="withholdReason" rows="3" required />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\ExamShow::WITHHOLD_MODAL))">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="danger" loading="saveWithhold">Withhold result</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.confirm
        name="confirm-publish"
        title="Publish exam results?"
        message="Publishing locks all mark sheets and results, updates CGPA snapshots, and notifies students and primary parents."
        confirm-label="Publish now"
        variant="success"
        action="publishResults"
    />
</div>
