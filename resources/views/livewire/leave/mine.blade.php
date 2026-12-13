<div class="space-y-6">
    <x-ui.card :title="__('Apply for leave')" :description="__('You can apply up to :days days back. Absences in an approved leave count as leave.', ['days' => $backdate])">
        <form wire:submit="apply" class="space-y-4" novalidate>
            @error('form')<div class="rounded-lg bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:bg-rose-500/10 dark:text-rose-300" role="alert">{{ $message }}</div>@enderror
            <div class="grid gap-4 sm:grid-cols-3">
                <x-form.date name="from_date" :label="__('From')" wire:model="from_date" required />
                <x-form.date name="to_date" :label="__('To')" wire:model="to_date" required />
                <x-form.select name="type" :label="__('Type')" :options="$types" wire:model="type" required />
            </div>
            <x-form.textarea name="reason" :label="__('Reason')" wire:model="reason" rows="3" required />
            <x-form.file name="attachment" :label="__('Medical certificate (optional)')" wire:model="attachment" accept=".pdf,.jpg,.jpeg,.png" :hint="__('PDF, JPG or PNG, max 2 MB')" />
            <div class="flex justify-end"><x-ui.button type="submit" loading="apply">{{ __('Apply') }}</x-ui.button></div>
        </form>
    </x-ui.card>

    <x-ui.card :title="__('My requests')" :padded="false">
        <x-ui.table>
            <x-slot:head>
                <th scope="col" class="px-4 py-3">{{ __('Dates') }}</th><th scope="col" class="px-4 py-3">{{ __('Type') }}</th>
                <th scope="col" class="px-4 py-3">{{ __('Status') }}</th><th scope="col" class="px-4 py-3">{{ __('Remarks') }}</th><th scope="col" class="px-4 py-3"></th>
            </x-slot:head>
            @forelse ($requests as $request)
                <tr wire:key="leave-{{ $request->id }}">
                    <td class="px-4 py-3">{{ $request->from_date->translatedFormat('d-m-Y') }} – {{ $request->to_date->translatedFormat('d-m-Y') }} <span class="text-xs text-slate-500">({{ __(':days d', ['days' => $request->days()]) }})</span></td>
                    <td class="px-4 py-3">{{ $request->type->label() }}</td>
                    <td class="px-4 py-3"><x-ui.badge :color="$request->status->color()">{{ $request->status->label() }}</x-ui.badge></td>
                    <td class="px-4 py-3 text-sm">{{ $request->decision_remarks }}{{ $request->decider ? ' — '.$request->decider->name : '' }}</td>
                    <td class="px-4 py-3 text-right">
                        @if ($request->status === App\Enums\LeaveStatus::Pending || ($request->status === App\Enums\LeaveStatus::Approved && today()->lt($request->from_date)))
                            <x-ui.button size="sm" variant="secondary" wire:click="cancel({{ $request->id }})" wire:confirm="{{ __('Cancel this leave request?') }}">{{ __('Cancel') }}</x-ui.button>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="px-4 py-6 text-center text-sm text-slate-500">{{ __('No leave requests yet.') }}</td></tr>
            @endforelse
        </x-ui.table>
    </x-ui.card>
</div>
