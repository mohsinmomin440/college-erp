@php($date = config('erp.formats.date'))
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        @can('viewAny', App\Models\Student::class)
            <a href="{{ route('students.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">← {{ __('Students') }}</a>
        @endcan
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.badge :color="$student->status->color()">{{ $student->status->label() }}</x-ui.badge>
            @if (auth()->user()->canAny(['attendance.view', 'attendance.mark', 'attendance.override']))
                <x-ui.button size="sm" variant="secondary" :href="route('attendance.student', $student)" wire:navigate>{{ __('Attendance') }}</x-ui.button>
                <x-ui.button size="sm" variant="secondary" :href="route('timetable.view', ['mode' => 'student', 'id' => $student->id])" wire:navigate>{{ __('Timetable') }}</x-ui.button>
            @endif
            @can('fees.view')
                <x-ui.button size="sm" variant="secondary" :href="route('fees.student', $student)" wire:navigate>{{ __('Fees') }}</x-ui.button>
            @endcan
            @if (auth()->user()->hasAnyRole(['student', 'parent']) && auth()->user()->can('results.view'))
                <x-ui.button size="sm" variant="secondary" :href="route('results.me', ['student_id' => $student->id])" wire:navigate>{{ __('Results') }}</x-ui.button>
            @elseif ($publishedResults->isNotEmpty())
                <x-ui.button size="sm" variant="secondary" href="#student-results">{{ __('Results') }}</x-ui.button>
            @endif
            @if (auth()->user()->canAny(['certificates.approve', 'certificates.request']))
                <x-ui.button size="sm" variant="secondary" :href="route('certificates.index', auth()->user()->can('certificates.approve') ? ['student' => $student->id] : [])" wire:navigate>{{ __('Certificates') }}</x-ui.button>
            @endif
            @if (Route::has('students.id-card'))
                <x-ui.button size="sm" variant="secondary" :href="route('students.id-card', $student)" target="_blank">{{ __('ID card (PDF)') }}</x-ui.button>
            @endif
            @can('exportData', $student)
                <x-ui.button size="sm" variant="secondary" :href="route('students.export', $student)">{{ __('Export data (ZIP)') }}</x-ui.button>
            @endcan
            @can('update', $student)
                <x-ui.button size="sm" variant="secondary" :href="route('students.edit', $student)" wire:navigate>{{ __('Edit') }}</x-ui.button>
                @if ($invited && $student->user->email)
                    <x-ui.button size="sm" variant="secondary" wire:click="resendInvite" loading="resendInvite">{{ __('Resend invite') }}</x-ui.button>
                @endif
            @endcan
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-ui.card class="lg:col-span-2">
            <div class="flex flex-wrap gap-6">
                @if ($student->photo)
                    <img src="{{ route('students.photo', $student) }}" alt="{{ __('Photo of :name', ['name' => $student->user->name]) }}" class="h-32 w-28 rounded-lg object-cover ring-1 ring-slate-200">
                @endif
                <dl class="grid flex-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    @foreach ([
                        __('Enrollment no.') => $student->enrollment_no, __('Name') => $student->user->name,
                        __('Course') => $student->course->label(), __('Semester · Division') => $student->currentSemester->name.' · '.($student->division?->name ?? '—'),
                        __('Batches') => $student->batches->pluck('name')->implode(', ') ?: '—', __('Admitted in') => $student->academicYear->name,
                        __('Email') => $student->user->email ?? '—', __('Mobile') => $student->phone ?? '—',
                        __('Date of birth') => $student->dob->translatedFormat($date), __('Gender') => $student->gender->label(),
                        __('Category') => $student->category->label(), __('Blood group') => $student->blood_group ?? '—',
                        __('Address') => $student->address_line.', '.$student->city.', '.$student->state.' '.$student->pincode,
                        __('Login') => $student->user->status->label().($student->admission ? ' · '.__('application :no', ['no' => $student->admission->application_no]) : ''),
                    ] as $label => $value)
                        <div><dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt><dd class="font-medium">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </x-ui.card>

        <x-ui.card :title="__('Parents / guardians')">
            <ul class="space-y-3 text-sm">
                @forelse ($student->guardians as $guardian)
                    <li>
                        <p class="font-medium">{{ $guardian->name }} <span class="text-slate-500">({{ $guardian->relation->label() }}{{ $guardian->pivot->is_primary ? ', '.__('primary') : '' }})</span></p>
                        <p class="text-slate-600 dark:text-slate-300">{{ $guardian->phone }}{{ $guardian->email ? ' · '.$guardian->email : '' }}</p>
                        <p class="text-xs text-slate-500">{{ __('Parent login:') }} {{ $guardian->user?->status->label() ?? __('none') }}</p>
                    </li>
                @empty
                    <li class="text-slate-500">{{ __('No guardian linked.') }}</li>
                @endforelse
            </ul>
        </x-ui.card>
    </div>

    <x-ui.card :title="__('Academic history')" :padded="false">
        <x-ui.table>
            <x-slot:head>
                <th scope="col" class="px-4 py-3">{{ __('Year') }}</th><th scope="col" class="px-4 py-3">{{ __('Semester') }}</th>
                <th scope="col" class="px-4 py-3">{{ __('Division') }}</th><th scope="col" class="px-4 py-3">{{ __('Status') }}</th>
            </x-slot:head>
            @foreach ($student->enrollments as $enrollment)
                <tr>
                    <td class="px-4 py-3">{{ $enrollment->academicYear->name }}</td>
                    <td class="px-4 py-3">{{ $enrollment->semester->name }}</td>
                    <td class="px-4 py-3">{{ $enrollment->division->name }}</td>
                    <td class="px-4 py-3"><x-ui.badge :color="$enrollment->status->color()">{{ $enrollment->status->label() }}</x-ui.badge></td>
                </tr>
            @endforeach
        </x-ui.table>
    </x-ui.card>

    @if ($publishedResults->isNotEmpty())
        <x-ui.card id="student-results" :title="__('Published exam results')" :padded="false">
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">{{ __('Exam') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('Semester') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('SGPA') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('Status') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('Marksheet') }}</th>
                </x-slot:head>
                @foreach ($publishedResults as $result)
                    <tr>
                        <td class="px-4 py-3 font-medium">{{ $result->exam->name }}</td>
                        <td class="px-4 py-3">{{ $result->semester->name }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $result->sgpa ?? '—' }}</td>
                        <td class="px-4 py-3"><x-ui.badge :color="$result->result_status->color()">{{ $result->result_status->label() }}</x-ui.badge></td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('results.marksheet', $result) }}" target="_blank" class="text-xs font-medium text-indigo-600 hover:underline">{{ __('PDF') }}</a>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>
    @endif

    @can('update', $student)
        <div class="grid gap-6 lg:grid-cols-2">
            @if ($student->status === App\Enums\StudentStatus::Active || $student->status === App\Enums\StudentStatus::Detained)
                <x-ui.card :title="__('Change division')" :description="__('Only within the same semester and year. Batch memberships are cleared.')">
                    <form wire:submit="moveDivision" class="flex flex-wrap items-end gap-3" novalidate>
                        <div class="min-w-48 flex-1"><x-form.select name="division_id" :label="__('Division')" :options="$divisions" wire:model="division_id" required /></div>
                        <x-ui.button type="submit" variant="secondary" loading="moveDivision">{{ __('Move') }}</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            <x-ui.card :title="__('Enrollment status')">
                @if ($student->status === App\Enums\StudentStatus::Active)
                    <x-ui.button variant="danger" wire:click="changeStatus('dropped')" wire:confirm="{{ __('Mark :name as dropped? Their login is deactivated; nothing is deleted.', ['name' => $student->user->name]) }}">{{ __('Mark as dropped') }}</x-ui.button>
                @elseif ($student->status === App\Enums\StudentStatus::Dropped)
                    <x-ui.button variant="success" wire:click="changeStatus('active')">{{ __('Re-admit') }}</x-ui.button>
                @else
                    <p class="text-sm text-slate-500">{{ __(':status — changed through promotion.', ['status' => $student->status->label()]) }}</p>
                @endif
            </x-ui.card>
        </div>
    @endcan
</div>
