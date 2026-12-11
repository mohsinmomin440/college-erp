<div class="space-y-4">
    <div class="w-48"><x-form.select name="status" label="Status" :options="$statuses" wire:model.live="status" placeholder="All" /></div>
    <x-ui.card :padded="false">
        <x-ui.table>
            <x-slot:head>
                <th scope="col" class="px-4 py-3">Student</th><th scope="col" class="px-4 py-3">Dates</th>
                <th scope="col" class="px-4 py-3">Reason</th><th scope="col" class="px-4 py-3">Status</th><th scope="col" class="px-4 py-3">Decision</th>
            </x-slot:head>
            @forelse ($requests as $request)
                <tr wire:key="la-{{ $request->id }}" class="align-top">
                    <td class="px-4 py-3">{{ $request->student->user->name }}<br><span class="text-xs text-slate-500">{{ $request->student->enrollment_no }} · {{ $request->student->division?->label() }}</span></td>
                    <td class="px-4 py-3 whitespace-nowrap">{{ $request->from_date->format('d-m-Y') }} – {{ $request->to_date->format('d-m-Y') }}<br><span class="text-xs text-slate-500">{{ $request->days() }} day(s) · {{ $request->type->label() }}</span></td>
                    <td class="px-4 py-3 text-sm">{{ $request->reason }}
                        @if ($request->attachment)<br><a href="{{ route('leave.attachment', $request) }}" target="_blank" class="text-xs text-indigo-600 hover:underline">Certificate ↗</a>@endif
                    </td>
                    <td class="px-4 py-3"><x-ui.badge :color="$request->status->color()">{{ $request->status->label() }}</x-ui.badge></td>
                    <td class="px-4 py-3">
                        @if ($request->status === App\Enums\LeaveStatus::Pending)
                            <div class="flex flex-col gap-2">
                                <input type="text" wire:model="remarks.{{ $request->id }}" placeholder="Remarks (required to reject)" aria-label="Remarks for {{ $request->student->user->name }}"
                                       class="w-56 rounded-lg border-0 px-3 py-1.5 text-sm ring-1 ring-slate-300 dark:bg-slate-900 dark:ring-slate-700">
                                <div class="flex gap-2">
                                    <x-ui.button size="sm" variant="success" wire:click="approve({{ $request->id }})">Approve</x-ui.button>
                                    <x-ui.button size="sm" variant="danger" wire:click="reject({{ $request->id }})">Reject</x-ui.button>
                                </div>
                            </div>
                        @else
                            <span class="text-sm">{{ $request->decision_remarks }}{{ $request->decider ? ' — '.$request->decider->name : '' }}</span>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-6 text-center text-sm text-slate-500">No leave requests.</td></tr>
            @endforelse
        </x-ui.table>
    </x-ui.card>
    {{ $requests->links() }}
</div>
