<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <p class="mr-2 text-sm text-slate-500">{{ __(':count unread', ['count' => $unread]) }}</p>
            @foreach (['all' => __('All'), 'unread' => __('Unread'), 'read' => __('Read')] as $key => $label)
                <button type="button" wire:click="$set('filter', '{{ $key }}')"
                        @class([
                            'rounded-lg px-3 py-1.5 text-sm font-medium transition',
                            'bg-indigo-600 text-white' => $filter === $key,
                            'bg-slate-100 text-slate-700 hover:bg-slate-200 dark:bg-slate-800 dark:text-slate-300' => $filter !== $key,
                        ])>
                    {{ $label }}@if ($key === 'unread' && $unread > 0) ({{ $unread }})@endif
                </button>
            @endforeach
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button size="sm" variant="secondary" :href="route('account.notifications.preferences')">{{ __('Email preferences') }}</x-ui.button>
            @if ($unread > 0)
                <x-ui.button size="sm" variant="secondary" wire:click="markAllRead" loading="markAllRead">{{ __('Mark all as read') }}</x-ui.button>
            @endif
        </div>
    </div>

    <x-ui.card :padded="false">
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($notifications as $notification)
                <li @class(['flex items-start justify-between gap-4 px-4 py-3', 'bg-indigo-50/50 dark:bg-indigo-500/5' => $notification->read_at === null])>
                    <div>
                        <p class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ $notification->data['title'] ?? __('Notification') }}</p>
                        <p class="text-sm text-slate-600 dark:text-slate-300">{{ $notification->data['message'] ?? '' }}</p>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $notification->created_at->diffForHumans() }}
                            @if (isset($notification->data['url']))
                                · <a href="{{ $notification->data['url'] }}" wire:navigate class="text-indigo-600 hover:underline">{{ __('Open') }}</a>
                            @endif
                        </p>
                    </div>
                    @if ($notification->read_at === null)
                        <button type="button" wire:click="markRead('{{ $notification->id }}')" class="shrink-0 text-xs font-medium text-indigo-600 hover:underline">{{ __('Mark read') }}</button>
                    @endif
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-slate-500">{{ __('No notifications.') }}</li>
            @endforelse
        </ul>
    </x-ui.card>

    {{ $notifications->links() }}
</div>
