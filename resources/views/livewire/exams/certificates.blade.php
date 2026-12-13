@php($dateFmt = config('erp.formats.date'))
<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">{{ __('Certificates') }}</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">{{ __('Request, approve, issue and download Bonafide, Character, Transfer (TC) and Duplicate Marksheet certificates.') }}</p>
        </div>
        <div class="flex flex-wrap items-end gap-3">
            <div class="w-44">
                <x-form.select name="status" :label="__('Status')" :options="$statuses" :placeholder="__('All statuses')" wire:model.live="status" />
            </div>
            @if ($canRequest)
                <x-ui.button wire:click="startRequest" loading="startRequest">{{ __('Request certificate') }}</x-ui.button>
            @endif
        </div>
    </div>

    <x-ui.card :padded="false">
        @if ($requests->isEmpty())
            <x-ui.empty-state :title="__('No certificate requests')" :description="__('Certificate requests and issued documents will appear here.')" />
        @else
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">{{ __('Certificate') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('Student') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('Purpose') }}</th>
                    <th scope="col" class="px-4 py-3">{{ __('Status') }}</th>
                    <th scope="col" class="px-4 py-3 text-right">{{ __('Actions') }}</th>
                </x-slot:head>
                @foreach ($requests as $cert)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ $cert->type->label() }}</div>
                            @if ($cert->certificate_no)
                                <div class="text-xs text-slate-500">{{ $cert->certificate_no }}@if ($cert->copy_no > 1) · {{ __('Copy #:no', ['no' => $cert->copy_no]) }}@endif</div>
                            @endif
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ $cert->student->user->name }}</div>
                            <div class="text-xs text-slate-500">{{ $cert->student->enrollment_no }} · {{ $cert->student->course->code }}</div>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600">
                            <div>{{ $cert->purpose }}</div>
                            @if ($cert->result)
                                <div class="text-slate-400">{{ __('Result:') }} {{ $cert->result->exam->name }}</div>
                            @endif
                            @if ($cert->leaving_date)
                                <div class="text-slate-400">{{ __('Leaving date:') }} {{ $cert->leaving_date->translatedFormat($dateFmt) }}</div>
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
                                <a href="{{ route('certificates.download', $cert) }}" target="_blank" class="text-xs font-medium text-indigo-600 hover:underline">{{ __('Download PDF') }}</a>
                                @if ($canApprove)
                                    <button type="button" wire:click="reissueCertificate({{ $cert->id }})" wire:confirm="{{ __('Issue a DUPLICATE copy of :no?', ['no' => $cert->certificate_no]) }}" class="text-xs font-medium text-amber-600 hover:underline">{{ __('Reissue duplicate') }}</button>
                                @endif
                            @elseif ($canApprove && $cert->status === App\Enums\CertificateStatus::Requested)
                                <button type="button" wire:click="startApprove({{ $cert->id }})" class="text-xs font-medium text-emerald-600 hover:underline">{{ __('Approve') }}</button>
                                <button type="button" wire:click="startReject({{ $cert->id }})" class="text-xs font-medium text-rose-600 hover:underline">{{ __('Reject') }}</button>
                            @elseif ($canApprove && $cert->status === App\Enums\CertificateStatus::Approved)
                                <button type="button" wire:click="issueCertificate({{ $cert->id }})" wire:confirm="{{ __('Issue this certificate now?') }}" class="text-xs font-medium text-indigo-600 hover:underline">{{ __('Issue') }}</button>
                                <button type="button" wire:click="startReject({{ $cert->id }})" class="text-xs font-medium text-rose-600 hover:underline">{{ __('Reject') }}</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>

    <x-ui.modal :name="App\Livewire\Exams\CertificateIndex::REQUEST_MODAL" :title="__('Request certificate')" max-width="md">
        <form wire:submit="submitRequest" class="space-y-4" novalidate>
            @if ($ownStudents->count() > 1)
                <x-form.select name="request_student_id" :label="__('Student')" :options="$ownStudents->mapWithKeys(fn ($s) => [$s->id => $s->label()])->all()" :placeholder="null" wire:model.live="request_student_id" required />
            @endif
            <x-form.select name="type" :label="__('Certificate type')" :options="$types" wire:model.live="type" required />
            @if ($type === App\Enums\CertificateType::MarksheetCopy->value)
                <x-form.select name="result_id" :label="__('Published result')" :options="$publishedResults" wire:model="result_id" required />
            @endif
            <x-form.textarea name="purpose" :label="__('Purpose')" wire:model="purpose" rows="3" required />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\CertificateIndex::REQUEST_MODAL))">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" loading="submitRequest">{{ __('Submit request') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal :name="App\Livewire\Exams\CertificateIndex::APPROVE_MODAL" :title="__('Approve certificate')" max-width="md">
        <form wire:submit="confirmApprove" class="space-y-4" novalidate>
            @if ($activeCert && $activeCert->type === App\Enums\CertificateType::Tc)
                <x-form.date name="leaving_date" :label="__('Leaving date')" wire:model="leaving_date" required :hint="__('Fee dues are verified automatically before TC approval.')" />
            @endif
            <x-form.textarea name="decision_remarks" :label="__('Remarks (optional)')" wire:model="decision_remarks" rows="2" />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\CertificateIndex::APPROVE_MODAL))">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" variant="success" loading="confirmApprove">{{ __('Approve') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal :name="App\Livewire\Exams\CertificateIndex::REJECT_MODAL" :title="__('Reject certificate request')" max-width="md">
        <form wire:submit="confirmReject" class="space-y-4" novalidate>
            <x-form.textarea name="decision_remarks" :label="__('Rejection remarks')" wire:model="decision_remarks" rows="3" required />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\CertificateIndex::REJECT_MODAL))">{{ __('Cancel') }}</x-ui.button>
                <x-ui.button type="submit" variant="danger" loading="confirmReject">{{ __('Reject') }}</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
