<div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-3">
        @if ($isParent && $children->isNotEmpty())
            <div class="w-72">
                <x-form.select name="student_id" :label="__('Child')" :placeholder="null"
                               :options="$children->mapWithKeys(fn ($c): array => [$c->id => $c->user->name.' ('.$c->enrollment_no.')'])->all()"
                               wire:model.live="student_id" />
            </div>
        @else
            <p class="text-sm text-slate-500 dark:text-slate-400">
                {{ $isParent ? __('Assignments assigned to your child.') : __('View assignments, submit work before the due time, and check grades.') }}
            </p>
        @endif

        <div class="w-44">
            <x-form.select name="status" :label="__('Status')" :placeholder="null"
                           :options="['all' => __('All'), 'due' => __('Due'), 'submitted' => __('Submitted'), 'graded' => __('Graded'), 'overdue' => __('Overdue')]"
                           wire:model.live="status" />
        </div>
    </div>

    @if ($student === null)
        <x-ui.empty-state :title="__('No active student profile')"
                          :description="__('There are no active assignments available for your account.')" />
    @elseif ($items->isEmpty())
        <x-ui.empty-state :title="__('No assignments found')"
                          :description="__('Nothing matches the selected status filter.')" />
    @else
        <div class="space-y-3">
            @foreach ($items as $item)
                @php
                    /** @var \App\Models\Assignment $assignment */
                    $assignment = $item['assignment'];
                    /** @var \App\Models\AssignmentSubmission|null $submission */
                    $submission = $item['submission'];
                    $badge = \App\Livewire\Assignments\MyAssignments::badgeForState($item['state']);
                @endphp
                <x-ui.card wire:key="my-asg-{{ $assignment->id }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $assignment->title }}</h2>
                                <x-ui.badge :color="$badge['color']">{{ $badge['label'] }}</x-ui.badge>
                                @if ($submission?->is_late)
                                    <x-ui.badge color="amber">{{ __('Late') }}</x-ui.badge>
                                @endif
                            </div>
                            <p class="text-xs text-slate-500 dark:text-slate-400">
                                {{ $assignment->allocation->subject->label() }}
                                · {{ __('Faculty:') }} {{ $assignment->allocation->faculty->user->name }}
                                · {{ __('Due:') }} {{ $assignment->due_at->translatedFormat(config('erp.formats.datetime')) }}
                                · {{ __('Max marks:') }} {{ $assignment->max_marks }}
                            </p>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            @if ($assignment->attachment)
                                <x-ui.button size="sm" variant="secondary" :href="route('assignments.attachment', $assignment)">
                                    {{ __('Download brief') }}
                                </x-ui.button>
                            @endif

                            @if ($item['canSubmit'])
                                <x-ui.button size="sm" wire:click="openSubmit({{ $assignment->id }})" loading="openSubmit({{ $assignment->id }})">
                                    {{ $submission ? __('Resubmit') : __('Submit work') }}
                                </x-ui.button>
                            @endif
                        </div>
                    </div>

                    @if ($assignment->description)
                        <div class="mt-3 space-y-2 text-sm text-slate-700 dark:text-slate-300 [&_a]:text-indigo-600 [&_a]:underline [&_li]:ml-5 [&_ul]:list-disc">
                            {!! $assignment->descriptionHtml() !!}
                        </div>
                    @endif

                    @if ($submission)
                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 text-sm dark:border-slate-800 dark:bg-slate-800/50">
                            <div>
                                <p class="font-medium text-slate-900 dark:text-slate-100">
                                    {{ __('Submitted:') }} {{ $submission->upload->original_name }}
                                </p>
                                <p class="text-xs text-slate-500">
                                    {{ __('Uploaded :date', ['date' => $submission->submitted_at->translatedFormat(config('erp.formats.datetime'))]) }}
                                </p>
                            </div>
                            <x-ui.button size="sm" variant="secondary" :href="route('assignments.submission.download', $submission)">
                                {{ __('Download submission') }}
                            </x-ui.button>
                        </div>

                        @if ($submission->isGraded())
                            <div class="mt-3 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm dark:border-emerald-800/60 dark:bg-emerald-500/10">
                                <p class="font-semibold text-emerald-900 dark:text-emerald-200">
                                    {{ __('Marks:') }} {{ $submission->marks }} / {{ $assignment->max_marks }}
                                </p>
                                @if ($submission->feedback)
                                    <p class="mt-1 text-emerald-800 dark:text-emerald-300">{{ $submission->feedback }}</p>
                                @endif
                            </div>
                        @endif
                    @endif
                </x-ui.card>
            @endforeach
        </div>
    @endif

    @unless ($isParent)
        <x-ui.modal :name="\App\Livewire\Assignments\MyAssignments::SUBMIT_MODAL"
                    :title="$submittingAssignment ? __('Submit assignment — :title', ['title' => $submittingAssignment->title]) : __('Submit assignment')"
                    max-width="md">
            <form wire:submit="submitWork" class="space-y-4" novalidate>
                <x-form.file name="submissionFile"
                             :label="__('Submission file (PDF, DOC, DOCX, ZIP, JPG, PNG up to 10 MB)')"
                             wire:model="submissionFile" required />
                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                    <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(\App\Livewire\Assignments\MyAssignments::SUBMIT_MODAL))">{{ __('Cancel') }}</x-ui.button>
                    <x-ui.button type="submit" loading="submitWork">{{ __('Upload submission') }}</x-ui.button>
                </div>
            </form>
        </x-ui.modal>
    @endunless
</div>
