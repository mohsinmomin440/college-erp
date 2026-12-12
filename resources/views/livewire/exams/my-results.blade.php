@php($dateFmt = config('erp.formats.date'))
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Results & Hall Tickets</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Published examination results, marksheet PDFs, revaluation requests, and issued hall tickets.</p>
        </div>
        @if ($students->count() > 1)
            <div class="w-64">
                <x-form.select name="student_id" label="Student" :options="$students->mapWithKeys(fn ($s) => [$s->id => $s->label()])->all()" :placeholder="null" wire:model.live="student_id" />
            </div>
        @endif
    </div>

    @if ($selected === null)
        <x-ui.empty-state title="No student record linked" description="No student profile is associated with your account." />
    @else
        <x-ui.card title="Published results" :description="$selected->label()">
            @if ($results->isEmpty())
                <x-ui.empty-state title="No published results yet" description="Results will appear here once the administration publishes them." />
            @else
                <div class="space-y-4">
                    @foreach ($results as $result)
                        @php($snapshot = $snapshots->get($result->semester_id))
                        @php($withinWindow = $result->published_at !== null && now()->lte($result->published_at->copy()->addDays($windowDays)))
                        <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $result->exam->name }}</h2>
                                        <x-ui.badge :color="$result->result_status->color()">{{ $result->result_status->label() }}</x-ui.badge>
                                    </div>
                                    <p class="text-xs text-slate-500">
                                        {{ $result->semester->name }} · {{ $result->exam->academicYear->name }} ·
                                        Total {{ $result->total_marks }}/{{ $result->max_marks }} ({{ $result->percentage }}%) ·
                                        SGPA <strong>{{ $result->sgpa ?? '—' }}</strong> ·
                                        CGPA <strong>{{ $snapshot?->cgpa ?? '—' }}</strong>
                                    </p>
                                </div>
                                <x-ui.button size="sm" variant="secondary" :href="route('results.marksheet', $result)" target="_blank">Marksheet PDF</x-ui.button>
                            </div>

                            <div class="mt-3 overflow-x-auto">
                                <table class="min-w-full divide-y divide-slate-200 text-xs dark:divide-slate-800">
                                    <thead>
                                        <tr class="text-left text-slate-500">
                                            <th class="py-2 pr-3">Subject</th>
                                            <th class="py-2 pr-3 text-right">Internal</th>
                                            <th class="py-2 pr-3 text-right">External</th>
                                            <th class="py-2 pr-3 text-right">Total</th>
                                            <th class="py-2 pr-3 text-right">Grade</th>
                                            <th class="py-2 pr-3 text-right">Points</th>
                                            <th class="py-2 text-right">Revaluation</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                                        @foreach ($result->subjects as $sub)
                                            @php($key = $result->exam_id.':'.$sub->subject_id)
                                            @php($rev = $revaluations->get($key))
                                            <tr>
                                                <td class="py-2 pr-3 font-medium">{{ $sub->subject->label() }}</td>
                                                <td class="py-2 pr-3 text-right">{{ $sub->internal ?? '—' }}</td>
                                                <td class="py-2 pr-3 text-right">{{ $sub->is_absent ? 'AB' : ($sub->external ?? '—') }}</td>
                                                <td class="py-2 pr-3 text-right">{{ $sub->total }}/{{ $sub->max_total }}</td>
                                                <td class="py-2 pr-3 text-right font-semibold">{{ $sub->grade }}</td>
                                                <td class="py-2 pr-3 text-right">{{ $sub->grade_point }}</td>
                                                <td class="py-2 text-right">
                                                    @if ($rev)
                                                        <x-ui.badge :color="$rev->status->color()">{{ $rev->status->label() }}</x-ui.badge>
                                                    @elseif ($withinWindow && isset($examinedKeys[$key]))
                                                        <button type="button" wire:click="startRevaluation({{ $result->id }}, {{ $sub->subject_id }})" class="font-medium text-indigo-600 hover:underline">Request</button>
                                                    @else
                                                        <span class="text-slate-400">—</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </x-ui.card>

        <x-ui.card title="Issued hall tickets" :padded="false">
            @if ($tickets->isEmpty())
                <x-ui.empty-state title="No issued hall tickets" description="Your issued hall tickets will appear here once released." />
            @else
                <x-ui.table>
                    <x-slot:head>
                        <th scope="col" class="px-4 py-3">Ticket No.</th>
                        <th scope="col" class="px-4 py-3">Exam</th>
                        <th scope="col" class="px-4 py-3">Issued On</th>
                        <th scope="col" class="px-4 py-3 text-right">PDF</th>
                    </x-slot:head>
                    @foreach ($tickets as $ticket)
                        <tr>
                            <td class="px-4 py-3 font-medium">{{ $ticket->ticket_no }}</td>
                            <td class="px-4 py-3">{{ $ticket->exam->name }} ({{ $ticket->exam->semester->name }})</td>
                            <td class="px-4 py-3">{{ $ticket->issued_at?->format($dateFmt) }}</td>
                            <td class="px-4 py-3 text-right">
                                <x-ui.button size="sm" variant="secondary" :href="route('exams.hall-tickets.download', $ticket)" target="_blank">Download PDF</x-ui.button>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.card>
    @endif

    <x-ui.modal :name="App\Livewire\Exams\MyResults::REVAL_MODAL" title="Request revaluation" max-width="md">
        <form wire:submit="submitRevaluation" class="space-y-4" novalidate>
            <x-form.textarea name="revalReason" label="Reason for revaluation" wire:model="revalReason" rows="3" required />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\MyResults::REVAL_MODAL))">Cancel</x-ui.button>
                <x-ui.button type="submit" loading="submitRevaluation">Submit request</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
