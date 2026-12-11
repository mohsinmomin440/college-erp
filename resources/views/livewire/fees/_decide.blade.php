@if ($item->status === App\Enums\ApprovalStatus::Requested)
    <div class="flex flex-col gap-2">
        <input type="text" wire:model="remarks.{{ $key }}" placeholder="Remarks (required to reject)" aria-label="Remarks"
               class="w-56 rounded-lg border-0 px-3 py-1.5 text-sm ring-1 ring-slate-300 dark:bg-slate-900 dark:ring-slate-700">
        <div class="flex gap-2">
            <x-ui.button size="sm" variant="success" wire:click="{{ $action }}({{ $item->id }}, true)" wire:confirm="Approve this request?">Approve</x-ui.button>
            <x-ui.button size="sm" variant="danger" wire:click="{{ $action }}({{ $item->id }}, false)">Reject</x-ui.button>
        </div>
    </div>
@else
    <span class="text-sm">{{ $item->decision_remarks }}{{ $item->approver ? ' — '.$item->approver->name : '' }}</span>
@endif
