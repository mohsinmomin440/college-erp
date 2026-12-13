<div class="space-y-4">
    {{-- Toolbar: search + filters + per-page + export --}}
    <div class="flex flex-wrap items-end gap-3">
        @if ($hasSearch)
            <div class="w-full sm:w-64">
                <label for="dt-search-{{ $this->getId() }}" class="sr-only">{{ __('Search') }}</label>
                <input id="dt-search-{{ $this->getId() }}" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search…') }}"
                       class="block w-full rounded-lg border-0 px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-indigo-600 dark:bg-slate-900 dark:ring-slate-700">
            </div>
        @endif
        @foreach ($filterDefinitions as $filter)
            <div>
                <label for="dt-filter-{{ $filter->key }}" class="sr-only">{{ $filter->label }}</label>
                <select id="dt-filter-{{ $filter->key }}" wire:model.live="filters.{{ $filter->key }}"
                        class="rounded-lg border-0 py-2 pl-3 pr-8 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-indigo-600 dark:bg-slate-900 dark:ring-slate-700">
                    <option value="">{{ $filter->label }}: {{ __('All') }}</option>
                    @foreach ($filter->options as $value => $text)
                        <option value="{{ $value }}">{{ $text }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
        @if ($search !== '' || array_filter($filters) !== [])
            <x-ui.button variant="ghost" size="sm" wire:click="resetFilters">{{ __('Reset') }}</x-ui.button>
        @endif
        <div class="ml-auto flex items-center gap-2">
            <label for="dt-per-page-{{ $this->getId() }}" class="text-sm text-slate-500">{{ __('Per page') }}</label>
            <select id="dt-per-page-{{ $this->getId() }}" wire:model.live="perPage" class="rounded-lg border-0 py-2 pl-3 pr-8 text-sm shadow-sm ring-1 ring-inset ring-slate-300 dark:bg-slate-900 dark:ring-slate-700">
                @foreach ($this->perPageOptions() as $option)
                    <option value="{{ $option }}">{{ $option }}</option>
                @endforeach
            </select>
            @if ($canExport)
                <x-ui.button variant="secondary" size="sm" wire:click="export" loading="export">{{ __('Export') }}</x-ui.button>
            @endif
        </div>
    </div>

    @if (count($selected) > 0)
        <div class="flex items-center gap-3 rounded-lg bg-indigo-50 px-4 py-2 text-sm text-indigo-800 dark:bg-indigo-500/10 dark:text-indigo-200">
            <span>{{ __(':count selected', ['count' => count($selected)]) }}</span>
            {{-- Bulk action buttons are added by child views in later phases. --}}
            <button type="button" wire:click="clearSelection" class="ml-auto underline">{{ __('Clear') }}</button>
        </div>
    @endif

    <div class="relative">
        <div wire:loading.delay class="absolute inset-0 z-10 flex items-center justify-center rounded-xl bg-white/60 dark:bg-slate-900/60">
            <span class="text-sm text-slate-500">{{ __('Loading…') }}</span>
        </div>

        @if ($rows->isEmpty())
            <div class="rounded-xl bg-white ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
                <x-ui.empty-state :title="$emptyMessage" :description="__('Try changing the search or filters.')" />
            </div>
        @else
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="w-10 px-4 py-3">
                        <input type="checkbox" wire:model.live="selectPage" aria-label="{{ __('Select all on this page') }}" class="rounded border-slate-300 text-indigo-600">
                    </th>
                    @foreach ($columns as $column)
                        <th scope="col" @class(['px-4 py-3', 'text-right' => $column->align() === 'right'])
                            @if ($column->isSortable()) aria-sort="{{ $sortField === $column->key ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : 'none' }}" @endif>
                            @if ($column->isSortable())
                                <button type="button" wire:click="sortBy('{{ $column->key }}')" class="inline-flex items-center gap-1 uppercase hover:text-slate-700">
                                    {{ $column->label }}
                                    <span aria-hidden="true">{{ $sortField === $column->key ? ($sortDirection === 'asc' ? '↑' : '↓') : '↕' }}</span>
                                </button>
                            @else
                                {{ $column->label }}
                            @endif
                        </th>
                    @endforeach
                </x-slot:head>

                @foreach ($rows as $row)
                    <tr wire:key="row-{{ $row->getKey() }}">
                        <td class="px-4 py-3">
                            <input type="checkbox" wire:model.live="selected" value="{{ $row->getKey() }}" aria-label="{{ __('Select row') }}" class="rounded border-slate-300 text-indigo-600">
                        </td>
                        @foreach ($columns as $column)
                            <td @class(['px-4 py-3 text-slate-700 dark:text-slate-300', 'text-right tabular-nums' => $column->align() === 'right'])>
                                @if ($column->isHtml()){!! $column->value($row) !!}@else{{ $column->value($row) }}@endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </div>

    <div>{{ $rows->links() }}</div>
</div>
