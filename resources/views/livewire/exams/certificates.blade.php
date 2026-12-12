@php($dateFmt = config('erp.formats.date'))
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Certificates</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Request, approve, issue and download Bonafide, Character, Transfer (TC) and Duplicate Marksheet certificates.</p>
        </div>
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-44">
                <x-form.select name="status" label="Status" :options="$statuses" placeholder="All statuses" wire:model.live="status" />
            </div>
            @if ($canRequest)
                <x-ui.button wire:click="startRequest" loading="startRequest">Request certificate</x-ui.button>
            @endif
        </div>
    </div>

    <x-ui.card :padded="false">
        @if ($requests->isEmpty())
            <x-ui.empty-state title="No certificate requests" description="Certificate requests and issued documents will appear here." />
        @else
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Certificate</th>
                    <th scope="col" class="px-4 py-3">Student</th>
                    <th scope="col" class="px-4 py-3">Purpose</th>
                    <th scope="col" class="px-4 py-3">Status</th>
                    <th scope="col" class="px-4 py-3 text-right">Actions</th>
                </x-slot:head>
                @foreach ($requests as $cert)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ $cert->type->label() }}</div>
                            @if ($cert->certificate_no)
                                <div class="text-xs text-slate-500">{{ $cert->certificate_no }}@if ($cert->copy_no > 1) · Copy #{{ $cert->copy_no }}@endif</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ $cert->student->user->name }}</div>
                            <div class="text-xs text-slate-500">{{ $cert->student->enrollment_no }} · {{ $cert->student->course->code }}</div>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600">
                            <div>{{ $cert->purpose }}</div>
                            @if ($cert->result)
                                <div class="text-slate-400">Result: {{ $cert->result->exam->name }}</div>
                            @endif
                            @if ($cert->leaving_date)
                                <div class="text-slate-400">Leaving date: {{ $cert->leaving_date->format($dateFmt) }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <x-ui.badge :color="$cert->status->color()">{{ $cert->status->label() }}</x-ui.badge>
                            @if ($cert->remarks)
                                <p class="mt-1 text-xs text-slate-500">{{ $cert->remarks }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right space-x-2">
                            @if ($cert->status === App\Enums\CertificateStatus::Issued)
                                <a href="{{ route('certificates.download', $cert) }}" target="_blank" class="text-xs font-medium text-indigo-600 hover:underline">Download PDF</a>
                                @if ($canApprove)
                                    <button type="button" wire:click="reissueCertificate({{ $cert->id }})" wire:confirm="Issue a DUPLICATE copy of {{ $cert->certificate_no }}?" class="text-xs font-medium text-amber-600 hover:underline">Reissue duplicate</button>
                                @endif
                            @elseif ($canApprove && $cert->status === App\Enums\CertificateStatus::Requested)
                                <button type="button" wire:click="startApprove({{ $cert->id }})" class="text-xs font-medium text-emerald-600 hover:underline">Approve</button>
                                <button type="button" wire:click="startReject({{ $cert->id }})" class="text-xs font-medium text-rose-600 hover:underline">Reject</button>
                            @elseif ($canApprove && $cert->status === App\Enums\CertificateStatus::Approved)
                                <button type="button" wire:click="issueCertificate({{ $cert->id }})" wire:confirm="Issue this certificate now?" class="text-xs font-medium text-indigo-600 hover:underline">Issue</button>
                                <button type="button" wire:click="startReject({{ $cert->id }})" class="text-xs font-medium text-rose-600 hover:underline">Reject</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>

    <x-ui.modal :name="App\Livewire\Exams\CertificateIndex::REQUEST_MODAL" title="Request certificate" max-width="md">
        <form wire:submit="submitRequest" class="space-y-4" novalidate>
            @if ($ownStudents->count() > 1)
                <x-form.select name="request_student_id" label="Student" :options="$ownStudents->mapWithKeys(fn ($s) => [$s->id => $s->label()])->all()" :placeholder="null" wire:model.live="request_student_id" required />
            @endif
            <x-form.select name="type" label="Certificate type" :options="$types" wire:model.live="type" required />
            @if ($type === App\Enums\CertificateType::MarksheetCopy->value)
                <x-form.select name="result_id" label="Published result" :options="$publishedResults" wire:model="result_id" required />
            @endif
            <x-form.textarea name="purpose" label="Purpose" wire:model="purpose" rows="3" required />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\CertificateIndex::REQUEST_MODAL))">Cancel</x-ui.button>
                <x-ui.button type="submit" loading="submitRequest">Submit request</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal :name="App\Livewire\Exams\CertificateIndex::APPROVE_MODAL" title="Approve certificate" max-width="md">
        <form wire:submit="confirmApprove" class="space-y-4" novalidate>
            @if ($activeCert && $activeCert->type === App\Enums\CertificateType::Tc)
                <x-form.date name="leaving_date" label="Leaving date" wire:model="leaving_date" required hint="Fee dues are verified automatically before TC approval." />
            @endif
            <x-form.textarea name="decision_remarks" label="Remarks (optional)" wire:model="decision_remarks" rows="2" />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\CertificateIndex::APPROVE_MODAL))">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="success" loading="confirmApprove">Approve</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal :name="App\Livewire\Exams\CertificateIndex::REJECT_MODAL" title="Reject certificate request" max-width="md">
        <form wire:submit="confirmReject" class="space-y-4" novalidate>
            <x-form.textarea name="decision_remarks" label="Rejection remarks" wire:model="decision_remarks" rows="3" required />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\CertificateIndex::REJECT_MODAL))">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="danger" loading="confirmReject">Reject</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
