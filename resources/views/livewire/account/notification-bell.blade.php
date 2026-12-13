<div wire:poll.30s x-data="{ open: false }" class="relative" x-on:keydown.escape="open = false">
    <button type="button" x-on:click="open = !open" :aria-expanded="open" aria-haspopup="true" aria-label="{{ __('Notifications') }}"
            class="relative rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-slate-200">
        <svg class="size-5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="M14.857 17.082a23.848 23.848 0 005.454-1.31A8.967 8.967 0 0118 9.75v-.7V9A6 6 0 006 9v.75a8.967 8.967 0 01-2.312 6.022c1.733.64 3.56 1.085 5.455 1.31m5.714 0a24.255 24.255 0 01-5.714 0m5.714 0a3 3 0 11-5.714 0" />
        </svg>
        @if ($unreadCount > 0)
            <span class="absolute -right-0.5 -top-0.5 inline-flex min-w-4 items-center justify-center rounded-full bg-rose-600 px-1 text-[10px] font-semibold leading-4 text-white">
                {{ $unreadCount > 99 ? '99+' : $unreadCount }}
            </span>
        @endif
    </button>

    <div x-show="open" x-cloak x-on:click.outside="open = false" x-transition
         class="absolute right-0 z-40 mt-2 w-80 rounded-xl bg-white shadow-lg ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-2.5 dark:border-slate-800">
            <span class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ __('Notifications') }} @if ($unreadCount > 0)({{ $unreadCount }})@endif</span>
            @if ($unreadCount > 0)
                <button type="button" wire:click="markAllRead" class="text-xs font-medium text-indigo-600 hover:underline">{{ __('Mark all read') }}</button>
            @endif
        </div>

        <ul class="max-h-80 divide-y divide-slate-100 overflow-y-auto dark:divide-slate-800">
            @forelse ($items as $item)
                <li class="px-4 py-3 hover:bg-slate-50 dark:hover:bg-slate-800/50">
                    <div class="flex items-start justify-between gap-2">
                        <a href="{{ $item['url'] }}" wire:navigate x-on:click="open = false" class="min-w-0 flex-1">
                            <p class="truncate text-sm font-medium text-slate-900 dark:text-slate-100">{{ $item['title'] }}</p>
                            @if ($item['message'] !== '')
                                <p class="mt-0.5 line-clamp-2 text-xs text-slate-600 dark:text-slate-300">{{ $item['message'] }}</p>
                            @endif
                            <p class="mt-1 text-[11px] text-slate-400">{{ $item['time'] }}</p>
                        </a>
                        @if ($item['kind'] === 'notice')
                            <button type="button" wire:click="markNoticeRead({{ (int) $item['id'] }})" class="shrink-0 text-xs font-medium text-indigo-600 hover:underline">{{ __('Mark read') }}</button>
                        @else
                            <button type="button" wire:click="markNotificationRead('{{ $item['id'] }}')" class="shrink-0 text-xs font-medium text-indigo-600 hover:underline">{{ __('Mark read') }}</button>
                        @endif
                    </div>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-xs text-slate-500">{{ __('You are all caught up.') }}</li>
            @endforelse
        </ul>

        <div class="flex items-center justify-between border-t border-slate-200 px-4 py-2.5 text-xs dark:border-slate-800">
            <a href="{{ route('notifications') }}" wire:navigate x-on:click="open = false" class="font-medium text-indigo-600 hover:underline">{{ __('All notifications') }}</a>
            <a href="{{ route('account.notifications.preferences') }}" wire:navigate x-on:click="open = false" class="text-slate-500 hover:text-slate-700 dark:hover:text-slate-300">{{ __('Preferences') }}</a>
        </div>
    </div>
</div>
