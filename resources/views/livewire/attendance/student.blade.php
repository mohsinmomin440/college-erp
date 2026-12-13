<div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-base font-semibold">{{ $student->user->name }} · {{ $student->enrollment_no }}</h2>
            <p class="text-sm text-slate-500">{{ $student->course->code }} {{ __('Sem :number', ['number' => $student->currentSemester->number]) }}{{ $student->division ? ' · '.$student->division->name : '' }} · {{ __('minimum :min%', ['min' => $minimum]) }}</p>
        </div>
        <div class="flex gap-3">
            <div class="w-40"><x-form.date name="from" :label="__('From')" wire:model.live="from" /></div>
            <div class="w-40"><x-form.date name="to" :label="__('To')" wire:model.live="to" /></div>
        </div>
    </div>

    <div class="grid gap-4 sm:grid-cols-3">
        <x-ui.card><p class="text-sm text-slate-500">{{ __('Overall') }}</p><p class="text-2xl">@include('livewire.attendance._percent', $summary['overall'])</p></x-ui.card>
        <x-ui.card><p class="text-sm text-slate-500">{{ __('Lectures held') }}</p><p class="text-2xl font-semibold tabular-nums">{{ $summary['overall']['held'] }}</p></x-ui.card>
        <x-ui.card><p class="text-sm text-slate-500">{{ __('Attended') }}</p><p class="text-2xl font-semibold tabular-nums">{{ $summary['overall']['attended'] }}</p></x-ui.card>
    </div>

    <x-ui.card :title="__('Subject-wise')" :padded="false">
        <x-ui.table>
            <x-slot:head>
                <th scope="col" class="px-4 py-3">{{ __('Subject') }}</th><th scope="col" class="px-4 py-3 text-right">{{ __('Held') }}</th>
                <th scope="col" class="px-4 py-3 text-right">{{ __('Attended') }}</th><th scope="col" class="px-4 py-3 text-right">%</th>
            </x-slot:head>
            @forelse ($summary['subjects'] as $row)
                <tr>
                    <td class="px-4 py-3">{{ $row['code'] }} {{ $row['name'] }}</td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ $row['held'] }}</td>
                    <td class="px-4 py-3 text-right tabular-nums">{{ $row['attended'] }}</td>
                    <td class="px-4 py-3 text-right">@include('livewire.attendance._percent', $row)</td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-slate-500">{{ __('No attendance recorded yet.') }}</td></tr>
            @endforelse
        </x-ui.table>
    </x-ui.card>

    <x-ui.card :title="__('Recent lectures')" :padded="false">
        <x-ui.table>
            <x-slot:head>
                <th scope="col" class="px-4 py-3">{{ __('Date') }}</th><th scope="col" class="px-4 py-3">{{ __('Period') }}</th>
                <th scope="col" class="px-4 py-3">{{ __('Subject') }}</th><th scope="col" class="px-4 py-3">{{ __('Status') }}</th>
            </x-slot:head>
            @forelse ($recent as $record)
                <tr>
                    <td class="px-4 py-2">{{ $record->session->date->translatedFormat('d-m-Y') }}</td>
                    <td class="px-4 py-2">{{ $record->session->period->name }}</td>
                    <td class="px-4 py-2">{{ $record->session->allocation->subject->code }}</td>
                    <td class="px-4 py-2"><x-ui.badge :color="$record->status->color()">{{ $record->status->label() }}</x-ui.badge></td>
                </tr>
            @empty
                <tr><td colspan="4" class="px-4 py-6 text-center text-sm text-slate-500">—</td></tr>
            @endforelse
        </x-ui.table>
    </x-ui.card>
</div>
