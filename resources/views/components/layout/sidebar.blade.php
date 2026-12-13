<nav {{ $attributes->class('flex flex-1 flex-col gap-6') }} aria-label="{{ __('Main') }}">
    @foreach ($groups as $group)
        <div>
            @if ($group['group'])
                <p class="px-3 pb-2 text-xs font-semibold uppercase tracking-wider text-slate-400">{{ $group['group'] }}</p>
            @endif
            <ul class="space-y-1">
                @foreach ($group['items'] as $item)
                    <li>
                        <a href="{{ route($item['route']) }}" wire:navigate
                           @class([
                               'flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium transition',
                               'bg-indigo-50 text-indigo-700 dark:bg-indigo-500/10 dark:text-indigo-300' => $item['active'],
                               'text-slate-600 hover:bg-slate-100 hover:text-slate-900 dark:text-slate-300 dark:hover:bg-slate-800' => ! $item['active'],
                           ])
                           @if ($item['active']) aria-current="page" @endif>
                            <span class="size-1.5 rounded-full {{ $item['active'] ? 'bg-indigo-600' : 'bg-slate-300 dark:bg-slate-600' }}" aria-hidden="true"></span>
                            {{ $item['label'] }}
                        </a>
                    </li>
                @endforeach
            </ul>
        </div>
    @endforeach
</nav>
