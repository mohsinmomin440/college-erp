<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <a href="{{ route('academic.divisions') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">
            ← {{ __('Divisions') }}
        </a>
        <span class="text-xs text-slate-500 dark:text-slate-400">
            {{ $division->academicYear->name }} · {{ $division->course->department->name }}
        </span>
    </div>

    <x-ui.card :title="$division->label()" :description="__('Each student belongs to at most one batch within this division. Moving a student after batch-lecture attendance exists is allowed and preserves existing attendance records.')">
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @forelse ($batches as $batch)
                <div class="rounded-lg border border-slate-200 px-3 py-2 text-sm dark:border-slate-700">
                    <div class="flex items-center justify-between">
                        <span class="font-medium text-slate-900 dark:text-slate-100">{{ $batch->name }}</span>
                        @unless ($batch->is_active)
                            <x-ui.badge color="slate">{{ __('Inactive') }}</x-ui.badge>
                        @endunless
                    </div>
                    <p class="mt-0.5 text-xs text-slate-500 tabular-nums dark:text-slate-400">
                        {{ $batch->students_count }} {{ __('students') }}
                    </p>
                </div>
            @empty
                <p class="col-span-full text-sm text-amber-700 dark:text-amber-300">
                    {{ __('No batches exist for this division yet. Create batches first on the Batches page.') }}
                </p>
            @endforelse
        </div>
    </x-ui.card>

    @if ($warning !== null)
        <div role="alert" class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-950/50 dark:text-amber-200">
            {{ $warning }}
        </div>
    @endif

    <x-ui.card>
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div class="grid flex-1 gap-3 sm:grid-cols-2 lg:max-w-xl">
                <x-form.input name="search" :label="__('Search student')" :placeholder="__('Name or enrollment no.')" wire:model.live.debounce.300ms="search" />
                <x-form.select name="filterBatch" :label="__('Filter batch')" :options="$filterOptions" wire:model.live="filterBatch" />
            </div>

            <div class="flex flex-wrap items-end gap-2">
                <div class="w-44">
                    <x-form.select name="targetBatchId" :label="__('Assign to batch')" :options="$batchOptions" wire:model="targetBatchId" :placeholder="__('Select batch…')" />
                </div>
                <x-ui.button type="button" wire:click="assignSelected" loading="assignSelected">
                    {{ __('Assign selected') }} ({{ count($selected) }})
                </x-ui.button>
                <x-ui.button type="button" variant="secondary" wire:click="clearSelected" loading="clearSelected" wire:confirm="{{ __('Remove selected students from their batch?') }}">
                    {{ __('Clear batch') }}
                </x-ui.button>
            </div>
        </div>

        <div class="mt-3 flex flex-wrap items-center gap-3 text-xs text-slate-500 dark:text-slate-400">
            <button type="button" wire:click="selectVisible" class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">
                {{ __('Select all visible') }} ({{ $students->count() }})
            </button>
            @if (count($selected) > 0)
                <span>·</span>
                <button type="button" wire:click="clearSelection" class="hover:underline">
                    {{ __('Clear selection') }}
                </button>
            @endif
        </div>

        @if ($students->isEmpty())
            <div class="mt-4">
                <x-ui.empty-state :title="__('No students match this filter')" :description="__('Try clearing your search or switching the batch filter.')" />
            </div>
        @else
            <div class="mt-4 overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
                    <thead class="bg-slate-50 text-left text-xs font-medium tracking-wider text-slate-500 uppercase dark:bg-slate-800/50 dark:text-slate-400">
                        <tr>
                            <th class="w-10 px-3 py-2.5">
                                <span class="sr-only">{{ __('Select') }}</span>
                            </th>
                            <th class="px-3 py-2.5">{{ __('Enrollment No.') }}</th>
                            <th class="px-3 py-2.5">{{ __('Student') }}</th>
                            <th class="px-3 py-2.5">{{ __('Status') }}</th>
                            <th class="px-3 py-2.5">{{ __('Current Batch') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                        @foreach ($students as $student)
                            @php($currentBatch = $student->batches->first())
                            <tr wire:key="student-batch-{{ $student->id }}" class="hover:bg-slate-50 dark:hover:bg-slate-800/40">
                                <td class="px-3 py-2.5">
                                    <input type="checkbox" value="{{ $student->id }}" wire:model.live="selected"
                                           aria-label="{{ __('Select :name', ['name' => $student->user->name]) }}"
                                           class="size-4 rounded border-slate-300 text-indigo-600 focus:ring-indigo-500 dark:border-slate-600 dark:bg-slate-800" />
                                </td>
                                <td class="px-3 py-2.5 font-mono text-xs text-slate-700 dark:text-slate-300">{{ $student->enrollment_no }}</td>
                                <td class="px-3 py-2.5 font-medium text-slate-900 dark:text-slate-100">{{ $student->user->name }}</td>
                                <td class="px-3 py-2.5">
                                    <x-ui.badge :color="$student->status->color()">{{ $student->status->label() }}</x-ui.badge>
                                </td>
                                <td class="px-3 py-2.5">
                                    @if ($currentBatch !== null)
                                        <x-ui.badge color="indigo">{{ $currentBatch->name }}</x-ui.badge>
                                    @else
                                        <span class="text-xs text-slate-400 dark:text-slate-500">{{ __('Unassigned') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-ui.card>
</div>
