<div class="space-y-4">
    <div class="flex items-center justify-between">
        <p class="text-sm text-slate-500">{{ $unread }} unread</p>
        @if ($unread > 0)<x-ui.button size="sm" variant="secondary" wire:click="markAllRead">Mark all as read</x-ui.button>@endif
    </div>
    <x-ui.card :padded="false">
        <ul class="divide-y divide-slate-100 dark:divide-slate-800">
            @forelse ($notifications as $notification)
                <li @class(['px-4 py-3', 'bg-indigo-50/50 dark:bg-indigo-500/5' => $notification->read_at === null])>
                    <p class="text-sm font-medium">{{ $notification->data['title'] ?? 'Notification' }}</p>
                    <p class="text-sm text-slate-600 dark:text-slate-300">{{ $notification->data['message'] ?? '' }}</p>
                    <p class="text-xs text-slate-500">{{ $notification->created_at->diffForHumans() }}
                        @if (isset($notification->data['url'])) · <a href="{{ $notification->data['url'] }}" class="text-indigo-600 hover:underline">Open</a>@endif</p>
                </li>
            @empty
                <li class="px-4 py-6 text-center text-sm text-slate-500">No notifications.</li>
            @endforelse
        </ul>
    </x-ui.card>
    {{ $notifications->links() }}
</div>
