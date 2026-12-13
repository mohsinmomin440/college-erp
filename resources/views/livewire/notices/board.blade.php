<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-3">
            <div class="w-full sm:w-72">
                <label for="notice-search" class="sr-only">{{ __('Search notices') }}</label>
                <input id="notice-search" type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('Search notices…') }}"
                       class="block w-full rounded-lg border-0 px-3 py-2 text-sm shadow-sm ring-1 ring-inset ring-slate-300 focus:ring-2 focus:ring-indigo-600 dark:bg-slate-900 dark:ring-slate-700">
            </div>
            @if ($unreadCount > 0)
                <x-ui.badge color="indigo">{{ __(':count unread', ['count' => $unreadCount]) }}</x-ui.badge>
            @endif
        </div>
        <div class="flex items-center gap-2">
            @if ($unreadCount > 0)
                <x-ui.button size="sm" variant="secondary" wire:click="markAllRead" loading="markAllRead">{{ __('Mark all read') }}</x-ui.button>
            @endif
            @if ($canManage)
                <x-ui.button size="sm" :href="route('notices.manage')">{{ __('Manage notices') }}</x-ui.button>
            @endif
        </div>
    </div>

    <div class="space-y-3">
        @forelse ($notices as $notice)
            @php($isUnread = $notice->reads->isEmpty())
            <a href="{{ route('notices.show', $notice) }}" wire:navigate
               class="block rounded-xl bg-white p-5 shadow-sm ring-1 transition hover:ring-indigo-300 dark:bg-slate-900 dark:hover:ring-indigo-700 {{ $notice->is_pinned ? 'ring-indigo-200 dark:ring-indigo-800/70' : 'ring-slate-200 dark:ring-slate-800' }}">
                <div class="flex flex-wrap items-start justify-between gap-2">
                    <div class="flex items-center gap-2.5">
                        @if ($isUnread)
                            <span class="size-2.5 shrink-0 rounded-full bg-indigo-600" title="{{ __('Unread') }}" aria-label="{{ __('Unread') }}"></span>
                        @endif
                        <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $notice->title }}</h2>
                    </div>
                    <div class="flex items-center gap-2">
                        @if ($notice->is_pinned)
                            <x-ui.badge color="indigo">{{ __('Pinned') }}</x-ui.badge>
                        @endif
                        <x-ui.badge :color="$notice->audience_type->color()">{{ $notice->audience_type->label() }}</x-ui.badge>
                    </div>
                </div>
                <p class="mt-2 line-clamp-2 text-sm text-slate-600 dark:text-slate-300">
                    {{ \Illuminate\Support\Str::limit(trim(strip_tags($notice->bodyHtml())), 200) }}
                </p>
                <div class="mt-3 flex flex-wrap items-center gap-3 text-xs text-slate-500">
                    <span>{{ __('By :name', ['name' => $notice->creator->name]) }}</span>
                    <span>·</span>
                    <span>{{ $notice->publish_at->translatedFormat(config('erp.formats.datetime')) }}</span>
                    @if ($notice->attachment)
                        <span>·</span>
                        <span class="text-indigo-600 dark:text-indigo-400">{{ __('Attachment:') }} {{ $notice->attachment->original_name }}</span>
                    @endif
                </div>
            </a>
        @empty
            <x-ui.card>
                <x-ui.empty-state :title="__('No notices yet')" :description="__('Announcements posted for you will appear here.')" />
            </x-ui.card>
        @endforelse
    </div>

    <div>{{ $notices->links() }}</div>
</div>
