<x-ui.card :title="__('Recent notices')" :padded="false">
    <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
        @forelse ($notices as $notice)
            <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-3">
                <div>
                    <a href="{{ route('notices.show', $notice) }}" wire:navigate class="font-medium text-indigo-600 hover:underline dark:text-indigo-400">
                        {{ $notice->title }}
                    </a>
                    <p class="text-xs text-slate-500">
                        {{ $notice->creator->name }} · {{ $notice->publish_at->translatedFormat(config('erp.formats.datetime')) }}
                    </p>
                </div>
                <div class="flex items-center gap-1.5">
                    @if ($notice->is_pinned)
                        <x-ui.badge color="indigo">{{ __('Pinned') }}</x-ui.badge>
                    @endif
                    <x-ui.badge :color="$notice->audience_type->color()">{{ $notice->audience_type->label() }}</x-ui.badge>
                </div>
            </li>
        @empty
            <li class="px-4 py-6 text-center text-sm text-slate-500">{{ __('No active notices right now.') }}</li>
        @endforelse
    </ul>
    <div class="border-t border-slate-100 px-4 py-2.5 text-xs font-medium dark:border-slate-800">
        <a href="{{ route('notices.index') }}" wire:navigate class="text-indigo-600 hover:underline dark:text-indigo-400">{{ __('Open Notice Board') }} →</a>
    </div>
</x-ui.card>
