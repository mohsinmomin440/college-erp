@php($date = config('erp.formats.date'))
<div class="space-y-6">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('admissions.index') }}" wire:navigate class="text-xs font-medium text-indigo-600 hover:underline">← Admissions</a>
        <x-ui.badge :color="$admission->status->color()">{{ $admission->status->label() }}</x-ui.badge>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <x-ui.card title="Applicant" class="lg:col-span-2">
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2">
                @foreach ([
                    'Name' => $admission->name, 'Course' => $admission->course->label(), 'Year' => $admission->academicYear->name,
                    'Email' => $admission->email, 'Mobile' => $admission->phone, 'Date of birth' => $admission->dob->format($date),
                    'Gender' => $admission->gender->label(), 'Category' => $admission->category->label(), 'Blood group' => $admission->blood_group ?? '—',
                    'Address' => $admission->address_line.', '.$admission->city.', '.$admission->state.' '.$admission->pincode,
                    'Previous school' => $admission->previous_school ?? '—', 'Previous marks' => $admission->previous_marks.' %',
                    'Applied on' => $admission->created_at->format($date),
                ] as $label => $value)
                    <div><dt class="text-slate-500 dark:text-slate-400">{{ $label }}</dt><dd class="font-medium">{{ $value }}</dd></div>
                @endforeach
            </dl>
        </x-ui.card>

        <x-ui.card title="Parent / guardian">
            <dl class="space-y-3 text-sm">
                <div><dt class="text-slate-500">Name</dt><dd class="font-medium">{{ $admission->guardian_name }} ({{ $admission->guardian_relation->label() }})</dd></div>
                <div><dt class="text-slate-500">Mobile</dt><dd class="font-medium">{{ $admission->guardian_phone }}</dd></div>
                <div><dt class="text-slate-500">Email</dt><dd class="font-medium">{{ $admission->guardian_email ?? '—' }}</dd></div>
                <div><dt class="text-slate-500">Occupation</dt><dd class="font-medium">{{ $admission->guardian_occupation ?? '—' }}</dd></div>
            </dl>
        </x-ui.card>
    </div>

    <x-ui.card title="Documents" description="Open each file and verify or reject it. Every document must be verified before approval.">
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($admission->documents as $document)
                <li class="flex flex-wrap items-center gap-3 py-3" wire:key="doc-{{ $document->id }}">
                    <div class="min-w-48 flex-1">
                        <p class="font-medium">{{ $document->type->label() }}</p>
                        <a href="{{ route('admissions.documents.show', [$admission, $document]) }}" target="_blank" class="text-xs text-indigo-600 hover:underline">{{ $document->upload->original_name }} ↗</a>
                        @if ($document->remarks)<p class="text-xs text-rose-600">{{ $document->remarks }}</p>@endif
                    </div>
                    <x-ui.badge :color="$document->status->color()">{{ $document->status->label() }}</x-ui.badge>
                    @can('review', $admission)
                        <input type="text" wire:model="documentRemarks.{{ $document->id }}" placeholder="Reason (to reject)" aria-label="Reason for rejecting {{ $document->type->label() }}"
                               class="w-48 rounded-lg border-0 px-3 py-1.5 text-sm shadow-sm ring-1 ring-inset ring-slate-300 dark:bg-slate-900 dark:ring-slate-700">
                        <x-ui.button size="sm" variant="success" wire:click="verifyDocument({{ $document->id }})" :disabled="$document->status === App\Enums\DocumentStatus::Verified">Verify</x-ui.button>
                        <x-ui.button size="sm" variant="danger" wire:click="rejectDocument({{ $document->id }})">Reject</x-ui.button>
                    @endcan
                </li>
            @empty
                <li class="py-3 text-sm text-slate-500">No documents were uploaded.</li>
            @endforelse
        </ul>
    </x-ui.card>

    @if ($admission->status === App\Enums\AdmissionStatus::Approved && $admission->student)
        <x-ui.card>
            <p class="text-sm">Approved{{ $admission->reviewer ? ' by '.$admission->reviewer->name : '' }}. Student:
                <a href="{{ route('students.show', $admission->student) }}" wire:navigate class="font-medium text-indigo-600 hover:underline">{{ $admission->student->enrollment_no }}</a></p>
        </x-ui.card>
    @elseif ($admission->status->isFinal())
        <x-ui.card><p class="text-sm">Rejected. {{ $admission->remarks }}</p></x-ui.card>
    @else
        @can('review', $admission)
            <div class="grid gap-6 lg:grid-cols-2">
                <x-ui.card title="Approve" description="Creates the student account (enrollment number, invite email) and the parent login, and takes a seat in the division.">
                    <form wire:submit="approve" class="space-y-4" novalidate>
                        <x-form.select name="division_id" label="Division" :options="$divisions" wire:model="division_id" required
                                       :hint="$divisions === [] ? 'No active divisions for this course in '.$admission->academicYear->name.'. Create one in Academic Setup.' : null" />
                        @unless ($allVerified)
                            <p class="text-sm text-amber-700 dark:text-amber-300">Verify every document first.</p>
                        @endunless
                        <x-ui.button type="submit" variant="success" loading="approve" :disabled="! $allVerified" wire:confirm="Approve this admission and create the accounts?">Approve admission</x-ui.button>
                    </form>
                </x-ui.card>
                <x-ui.card title="Other decisions">
                    <div class="space-y-4">
                        <x-form.textarea name="remarks" label="Remarks" wire:model="remarks" rows="3" hint="Required to reject. Kept on the application." />
                        <div class="flex flex-wrap gap-2">
                            @foreach ($statuses as $status)
                                @if ($admission->status->canMoveTo($status))
                                    <x-ui.button size="sm" :variant="$status === App\Enums\AdmissionStatus::Rejected ? 'danger' : 'secondary'" wire:click="moveTo('{{ $status->value }}')"
                                                 :wire:confirm="$status === App\Enums\AdmissionStatus::Rejected ? 'Reject this application? This is final.' : null">{{ $status->label() }}</x-ui.button>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </x-ui.card>
            </div>
        @endcan
    @endif
</div>
