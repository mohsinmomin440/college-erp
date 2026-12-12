<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">Revaluation Requests</h1>
            <p class="text-sm text-slate-500 dark:text-slate-400">Review revaluation requests. Completing with updated marks revises only that student's result and CGPA.</p>
        </div>
        <div class="w-48">
            <x-form.select name="status" label="Status" :options="$statuses" placeholder="All statuses" wire:model.live="status" />
        </div>
    </div>

    <x-ui.card :padded="false">
        @if ($requests->isEmpty())
            <x-ui.empty-state title="No revaluation requests" description="Revaluation requests from students will appear here." />
        @else
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Student</th>
                    <th scope="col" class="px-4 py-3">Exam & Subject</th>
                    <th scope="col" class="px-4 py-3">Reason</th>
                    <th scope="col" class="px-4 py-3 text-right">Old → New</th>
                    <th scope="col" class="px-4 py-3">Status</th>
                    <th scope="col" class="px-4 py-3 text-right">Actions</th>
                </x-slot:head>
                @foreach ($requests as $req)
                    <tr>
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ $req->student->user->name }}</div>
                            <div class="text-xs text-slate-500">{{ $req->student->enrollment_no }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium">{{ $req->subject->label() }}</div>
                            <div class="text-xs text-slate-500">{{ $req->exam->name }} (max {{ $req->subject->external_max }})</div>
                        </td>
                        <td class="px-4 py-3 text-xs text-slate-600">{{ $req->reason }}</td>
                        <td class="px-4 py-3 text-right tabular-nums text-xs">
                            {{ $req->old_external ?? 'AB' }} → {{ $req->new_external ?? '—' }}
                        </td>
                        <td class="px-4 py-3">
                            <x-ui.badge :color="$req->status->color()">{{ $req->status->label() }}</x-ui.badge>
                            @if ($req->remarks)
                                <p class="mt-1 text-xs text-slate-500">{{ $req->remarks }}</p>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right">
                            @if ($req->status === App\Enums\RevaluationStatus::Requested)
                                <button type="button" wire:click="startComplete({{ $req->id }})" class="text-xs font-medium text-emerald-600 hover:underline">Complete</button>
                                <button type="button" wire:click="startReject({{ $req->id }})" class="ml-3 text-xs font-medium text-rose-600 hover:underline">Reject</button>
                            @else
                                <span class="text-xs text-slate-400">{{ $req->decider?->name ?? 'Decided' }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>

    <x-ui.modal :name="App\Livewire\Exams\RevaluationQueue::COMPLETE_MODAL" title="Complete revaluation" max-width="md">
        <form wire:submit="confirmComplete" class="space-y-4" novalidate>
            <x-form.input name="newExternal" label="Updated external marks" wire:model="newExternal" required />
            <x-form.textarea name="completeRemarks" label="Remarks / reason" wire:model="completeRemarks" rows="3" required />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\RevaluationQueue::COMPLETE_MODAL))">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="success" loading="confirmComplete">Save & recompute</x-ui.button>
            </div>
        </form>
    </x-ui.modal>

    <x-ui.modal :name="App\Livewire\Exams\RevaluationQueue::REJECT_MODAL" title="Reject revaluation request" max-width="md">
        <form wire:submit="confirmReject" class="space-y-4" novalidate>
            <x-form.textarea name="rejectRemarks" label="Rejection remarks" wire:model="rejectRemarks" rows="3" required />
            <div class="flex justify-end gap-2 border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button variant="secondary" x-on:click="$dispatch('close-modal', @js(App\Livewire\Exams\RevaluationQueue::REJECT_MODAL))">Cancel</x-ui.button>
                <x-ui.button type="submit" variant="danger" loading="confirmReject">Reject</x-ui.button>
            </div>
        </form>
    </x-ui.modal>
</div>
