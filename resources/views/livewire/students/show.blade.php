@php($date = config('erp.formats.date'))
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        @can('viewAny', App\Models\Student::class)
            <a href="{{ route('students.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">← Students</a>
        @endcan
        <div class="flex flex-wrap items-center gap-2">
            <x-ui.badge :color="$student->status->color()">{{ $student->status->label() }}</x-ui.badge>
            @if (auth()->user()->canAny(['attendance.view', 'attendance.mark', 'attendance.override']))
                <x-ui.button size="sm" variant="secondary" :href="route('attendance.student', $student)" wire:navigate>Attendance</x-ui.button>
                <x-ui.button size="sm" variant="secondary" :href="route('timetable.view', ['mode' => 'student', 'id' => $student->id])" wire:navigate>Timetable</x-ui.button>
            @endif
            @can('fees.view')
                <x-ui.button size="sm" variant="secondary" :href="route('fees.student', $student)" wire:navigate>Fees</x-ui.button>
            @endcan
            @if (auth()->user()->hasAnyRole(['student', 'parent']) && auth()->user()->can('results.view'))
                <x-ui.button size="sm" variant="secondary" :href="route('results.me', ['student_id' => $student->id])" wire:navigate>Results</x-ui.button>
            @elseif ($publishedResults->isNotEmpty())
                <x-ui.button size="sm" variant="secondary" href="#student-results">Results</x-ui.button>
            @endif
            @if (auth()->user()->canAny(['certificates.approve', 'certificates.request']))
                <x-ui.button size="sm" variant="secondary" :href="route('certificates.index', auth()->user()->can('certificates.approve') ? ['student' => $student->id] : [])" wire:navigate>Certificates</x-ui.button>
            @endif
            @if (Route::has('students.id-card'))
                <x-ui.button size="sm" variant="secondary" :href="route('students.id-card', $student)" target="_blank">ID card (PDF)</x-ui.button>
            @endif
            @can('exportData', $student)
                <x-ui.button size="sm" variant="secondary" :href="route('students.export', $student)">Export data (ZIP)</x-ui.button>
            @endcan
            @can('update', $student)
                <x-ui.button size="sm" variant="secondary" :href="route('students.edit', $student)" wire:navigate>Edit</x-ui.button>
                @if ($invited && $student->user->email)
                    <x-ui.button size="sm" variant="secondary" wire:click="resendInvite" loading="resendInvite">Resend invite</x-ui.button>
                @endif
            @endcan
        </div>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-ui.card class="lg:col-span-2">
            <div class="flex flex-wrap gap-6">
                @if ($student->photo)
                    <img src="{{ route('students.photo', $student) }}" alt="Photo of {{ $student->user->name }}" class="h-32 w-28 rounded-lg object-cover ring-1 ring-slate-200">
                @endif
                <dl class="grid flex-1 gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                    @foreach ([
                        'Enrollment no.' => $student->enrollment_no, 'Name' => $student->user->name,
                        'Course' => $student->course->label(), 'Semester · Division' => $student->currentSemester->name.' · '.($student->division?->name ?? '—'),
                        'Batches' => $student->batches->pluck('name')->implode(', ') ?: '—', 'Admitted in' => $student->academicYear->name,
                        'Email' => $student->user->email ?? '—', 'Mobile' => $student->phone ?? '—',
                        'Date of birth' => $student->dob->format($date), 'Gender' => $student->gender->label(),
                        'Category' => $student->category->label(), 'Blood group' => $student->blood_group ?? '—',
                        'Address' => $student->address_line.', '.$student->city.', '.$student->state.' '.$student->pincode,
                        'Login' => $student->user->status->label().($student->admission ? ' · application '.$student->admission->application_no : ''),
                    ] as $label => $value)
                        <div><dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt><dd class="font-medium">{{ $value }}</dd></div>
                    @endforeach
                </dl>
            </div>
        </x-ui.card>

        <x-ui.card title="Parents / guardians">
            <ul class="space-y-3 text-sm">
                @forelse ($student->guardians as $guardian)
                    <li>
                        <p class="font-medium">{{ $guardian->name }} <span class="text-slate-500">({{ $guardian->relation->label() }}{{ $guardian->pivot->is_primary ? ', primary' : '' }})</span></p>
                        <p class="text-slate-600 dark:text-slate-300">{{ $guardian->phone }}{{ $guardian->email ? ' · '.$guardian->email : '' }}</p>
                        <p class="text-xs text-slate-500">Parent login: {{ $guardian->user?->status->label() ?? 'none' }}</p>
                    </li>
                @empty
                    <li class="text-slate-500">No guardian linked.</li>
                @endforelse
            </ul>
        </x-ui.card>
    </div>

    <x-ui.card title="Academic history" :padded="false">
        <x-ui.table>
            <x-slot:head>
                <th scope="col" class="px-4 py-3">Year</th><th scope="col" class="px-4 py-3">Semester</th>
                <th scope="col" class="px-4 py-3">Division</th><th scope="col" class="px-4 py-3">Status</th>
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
        <x-ui.card id="student-results" title="Published exam results" :padded="false">
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Exam</th>
                    <th scope="col" class="px-4 py-3">Semester</th>
                    <th scope="col" class="px-4 py-3 text-right">SGPA</th>
                    <th scope="col" class="px-4 py-3">Status</th>
                    <th scope="col" class="px-4 py-3 text-right">Marksheet</th>
                </x-slot:head>
                @foreach ($publishedResults as $result)
                    <tr>
                        <td class="px-4 py-3 font-medium">{{ $result->exam->name }}</td>
                        <td class="px-4 py-3">{{ $result->semester->name }}</td>
                        <td class="px-4 py-3 text-right tabular-nums">{{ $result->sgpa ?? '—' }}</td>
                        <td class="px-4 py-3"><x-ui.badge :color="$result->result_status->color()">{{ $result->result_status->label() }}</x-ui.badge></td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('results.marksheet', $result) }}" target="_blank" class="text-xs font-medium text-indigo-600 hover:underline">PDF</a>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        </x-ui.card>
    @endif

    @can('update', $student)
        <div class="grid gap-6 lg:grid-cols-2">
            @if ($student->status === App\Enums\StudentStatus::Active || $student->status === App\Enums\StudentStatus::Detained)
                <x-ui.card title="Change division" description="Only within the same semester and year. Batch memberships are cleared.">
                    <form wire:submit="moveDivision" class="flex flex-wrap items-end gap-3" novalidate>
                        <div class="min-w-48 flex-1"><x-form.select name="division_id" label="Division" :options="$divisions" wire:model="division_id" required /></div>
                        <x-ui.button type="submit" variant="secondary" loading="moveDivision">Move</x-ui.button>
                    </form>
                </x-ui.card>
            @endif
            <x-ui.card title="Enrollment status">
                @if ($student->status === App\Enums\StudentStatus::Active)
                    <x-ui.button variant="danger" wire:click="changeStatus('dropped')" wire:confirm="Mark {{ $student->user->name }} as dropped? Their login is deactivated; nothing is deleted.">Mark as dropped</x-ui.button>
                @elseif ($student->status === App\Enums\StudentStatus::Dropped)
                    <x-ui.button variant="success" wire:click="changeStatus('active')">Re-admit</x-ui.button>
                @else
                    <p class="text-sm text-slate-500">{{ $student->status->label() }} — changed through promotion.</p>
                @endif
            </x-ui.card>
        </div>
    @endcan
</div>
