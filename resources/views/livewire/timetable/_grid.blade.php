{{-- Weekly grid. $periods, $days, $cells ("day-period" => entries), $editable (bool), $showDivision (bool) --}}
<div class="overflow-x-auto rounded-xl ring-1 ring-slate-200 dark:ring-slate-800">
    <table class="min-w-full border-collapse text-xs">
        <caption class="sr-only">{{ __('Weekly timetable') }}</caption>
        <thead class="bg-slate-50 dark:bg-slate-800/50">
            <tr>
                <th scope="col" class="w-24 px-3 py-2 text-left font-semibold">{{ __('Period') }}</th>
                @foreach ($days as $day)
                    <th scope="col" class="px-3 py-2 text-left font-semibold"><span class="hidden sm:inline">{{ $day->label() }}</span><span class="sm:hidden">{{ $day->short() }}</span></th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($periods as $period)
                <tr class="border-t border-slate-100 dark:border-slate-800">
                    <th scope="row" class="whitespace-nowrap px-3 py-2 text-left align-top font-medium">
                        {{ $period->name }}<br><span class="font-normal text-slate-500">{{ $period->timeRange() }}</span>
                    </th>
                    @if ($period->is_break)
                        <td colspan="{{ count($days) }}" class="bg-slate-50 px-3 py-2 text-center text-slate-400 dark:bg-slate-800/40">{{ __('Break') }}</td>
                    @else
                        @foreach ($days as $day)
                            @php($entries = $cells[$day->value.'-'.$period->id] ?? [])
                            <td class="min-w-36 px-1.5 py-1.5 align-top">
                                <div class="space-y-1">
                                    @foreach ($entries as $entry)
                                        @php($label = $entry->allocation->subject->code.($entry->batch ? ' · '.$entry->batch->name : ''))
                                        @if ($editable)
                                            <button type="button" wire:click="edit({{ $entry->id }})" class="block w-full rounded-lg bg-indigo-50 px-2 py-1.5 text-left hover:bg-indigo-100 dark:bg-indigo-500/10 dark:hover:bg-indigo-500/20">
                                        @else
                                            <div class="rounded-lg bg-indigo-50 px-2 py-1.5 dark:bg-indigo-500/10">
                                        @endif
                                            <span class="block font-semibold text-indigo-800 dark:text-indigo-200">{{ $label }}</span>
                                            @if ($showDivision)<span class="block text-slate-600 dark:text-slate-300">{{ $entry->division->label() }}</span>@endif
                                            <span class="block text-slate-600 dark:text-slate-300">{{ $entry->faculty->user->name }}</span>
                                            @if ($entry->room)<span class="block text-slate-500">{{ $entry->room->name }}</span>@endif
                                            @if ($entry->effective_to)<span class="block text-[10px] text-amber-700">{{ __('till :date', ['date' => $entry->effective_to->translatedFormat('d-m')]) }}</span>@endif
                                        @if ($editable)</button>@else</div>@endif
                                    @endforeach
                                    @if ($editable)
                                        <button type="button" wire:click="openCell({{ $day->value }}, {{ $period->id }})" aria-label="{{ __('Add lecture on :day, :period', ['day' => $day->label(), 'period' => $period->name]) }}"
                                                class="block w-full rounded-lg border border-dashed border-slate-300 px-2 py-1 text-slate-400 hover:border-indigo-400 hover:text-indigo-600 dark:border-slate-700">+</button>
                                    @endif
                                </div>
                            </td>
                        @endforeach
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
