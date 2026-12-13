<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('assignments.index') }}" wire:navigate class="text-sm font-medium text-indigo-600 hover:underline">
            ← {{ __('Back to assignments') }}
        </a>
        <div class="flex items-center gap-2">
            @if ($assignment->allow_late)
                <x-ui.badge color="indigo">{{ __('Late allowed') }}</x-ui.badge>
            @endif
            <x-ui.badge :color="$assignment->isPastDue() ? 'amber' : 'emerald'">
                {{ $assignment->isPastDue() ? __('Past due') : __('Open') }}
            </x-ui.badge>
        </div>
    </div>

    <x-ui.card>
        <div class="border-b border-slate-200 pb-4 dark:border-slate-800">
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">{{ $assignment->title }}</h1>
            <p class="mt-1 text-sm text-slate-500 dark:text-slate-400">
                {{ $assignment->allocation->subject->label() }} · {{ $assignment->allocation->division->label() }}
                @if ($assignment->allocation->batch) · {{ $assignment->allocation->batch->name }} @endif
                · {{ __('Faculty:') }} {{ $assignment->allocation->faculty->user->name }}
            </p>
            <p class="mt-1 text-xs text-slate-500">
                {{ __('Due:') }} {{ $assignment->due_at->translatedFormat(config('erp.formats.datetime')) }} · {{ __('Max marks:') }} {{ $assignment->max_marks }}
            </p>
        </div>

        @if ($assignment->description)
            <div class="mt-4 space-y-2 text-sm leading-relaxed text-slate-700 dark:text-slate-200 [&_a]:text-indigo-600 [&_a]:underline [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">
                {!! $assignment->descriptionHtml() !!}
            </div>
        @endif

        @if ($assignment->attachment)
            <div class="mt-4 flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 dark:border-slate-800 dark:bg-slate-800/50">
                <div class="text-sm">
                    <p class="font-medium text-slate-900 dark:text-slate-100">{{ $assignment->attachment->original_name }}</p>
                    <p class="text-xs text-slate-500">{{ number_format($assignment->attachment->size / 1024, 1) }} KB</p>
                </div>
                <x-ui.button size="sm" variant="secondary" :href="route('assignments.attachment', $assignment)">{{ __('Download brief') }}</x-ui.button>
            </div>
        @endif
    </x-ui.card>

    <div class="grid gap-4 sm:grid-cols-4">
        <x-ui.stat-card :label="__('Roster')" :value="(string) $roster->count()" />
        <x-ui.stat-card :label="__('Submitted')" :value="(string) $submittedCount" />
        <x-ui.stat-card :label="__('Graded')" :value="(string) $gradedCount" />
        <x-ui.stat-card :label="__('Late')" :value="(string) $lateCount" />
    </div>

    <x-ui.card :title="__('Student submissions')" :padded="false">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                <thead class="bg-slate-50 text-left text-xs font-medium uppercase text-slate-500 dark:bg-slate-800/60">
                    <tr>
                        <th class="px-4 py-3">{{ __('Enrollment') }}</th>
                        <th class="px-4 py-3">{{ __('Student') }}</th>
                        <th class="px-4 py-3">{{ __('Status') }}</th>
                        <th class="px-4 py-3">{{ __('Submitted at') }}</th>
                        <th class="px-4 py-3">{{ __('File') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('Marks') }}</th>
                        <th class="px-4 py-3 text-right">{{ __('Action') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse ($roster as $student)
                        @php($submission = $submissions->get($student->id))
                        <tr wire:key="roster-{{ $student->id }}">
                            <td class="px-4 py-3 font-mono text-xs text-slate-600 dark:text-slate-300">{{ $student->enrollment_no }}</td>
                            <td class="px-4 py-3 font-medium text-slate-900 dark:text-slate-100">{{ $student->user->name }}</td>
                            <td class="px-4 py-3">
                                @if ($submission === null)
                                    <x-ui.badge color="rose">{{ __('Not submitted') }}</x-ui.badge>
                                @elseif ($submission->isGraded())
                                    <x-ui.badge color="emerald">{{ __('Graded') }}</x-ui.badge>
                                @elseif ($submission->is_late)
                                    <x-ui.badge color="amber">{{ __('Late') }}</x-ui.badge>
                                @else
                                    <x-ui.badge color="indigo">{{ __('Submitted') }}</x-ui.badge>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-slate-500">
                                {{ $submission?->submitted_at->translatedFormat(config('erp.formats.datetime')) ?? '—' }}
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @if ($submission)
                                    <a href="{{ route('assignments.submission.download', $submission) }}"
                                       class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">
                                        {{ $submission->upload->original_name }}
                                    </a>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right tabular-nums">
                                @if ($submission && $submission->isGraded())
                                    <span class="font-medium">{{ $submission->marks }} / {{ $assignment->max_marks }}</span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-right">
                                @if ($submission && $canGrade)
                                    <x-ui.button size="sm" variant="secondary"
                                                 wire:click="openGrade({{ $submission->id }})"
                                                 loading="openGrade({{ $submission->id }})">
                                        {{ $submission->isGraded() ? __('Edit grade') : __('Grade') }}
                                    </x-ui.button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-6 text-center text-sm text-slate-500">
                                {{ __("No students enrolled in this assignment's roster.") }}
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-ui.card>

    @if ($canGrade)
        <x-ui.modal :name="\App\Livewire\Assignments\AssignmentShow::GRADE_MODAL"
                    :title="$gradingStudentName ? __('Grade submission — :name', ['name' => $gradingStudentName]) : __('Grade submission')"
                    max-width="md">
            <form wire:submit="saveGrade" class="space-y-4" novalidate>
                <x-form.input name="marks" :label="__('Marks (0 – :max)', ['max' => $assignment->max_marks])"
                              wire:model="marks" :placeholder="__('e.g. 18 or 18.50')" required />
                <x-form.textarea name="feedback" :label="__('Feedback (optional)')" wire:model="feedback" rows="3" maxlength="2000" />
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(\App\Livewire\Assignments\AssignmentShow::GRADE_MODAL))">{{ __('Cancel') }}</x-ui.button>
                    <x-ui.button type="submit" loading="saveGrade">{{ __('Save grade') }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endif
</div>
