<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <a href="{{ route('notices.index') }}" wire:navigate class="text-sm font-medium text-indigo-600 hover:underline">← {{ __('Back to notices') }}</a>
        <div class="flex items-center gap-2">
            @if ($notice->is_pinned)
                <x-ui.badge color="indigo">{{ __('Pinned') }}</x-ui.badge>
            @endif
            <x-ui.badge :color="$notice->audience_type->color()">{{ $notice->audience_type->label() }}</x-ui.badge>
        </div>
    </div>

    <x-ui.card>
        <div class="border-b border-slate-200 pb-4 dark:border-slate-800">
            <h1 class="text-xl font-semibold text-slate-900 dark:text-slate-100">{{ $notice->title }}</h1>
            <p class="mt-1 text-xs text-slate-500">
                {{ __('Posted by :name on :date', ['name' => $notice->creator->name, 'date' => $notice->publish_at->translatedFormat(config('erp.formats.datetime'))]) }}
                @if ($notice->expires_at)
                    · {{ __('Expires :date', ['date' => $notice->expires_at->translatedFormat(config('erp.formats.datetime'))]) }}
                @endif
            </p>
        </div>

        <div class="mt-4 space-y-3 text-sm leading-relaxed text-slate-700 dark:text-slate-200 [&_a]:text-indigo-600 [&_a]:underline [&_h1]:text-lg [&_h1]:font-semibold [&_h2]:text-base [&_h2]:font-semibold [&_li]:ml-5 [&_ol]:list-decimal [&_ul]:list-disc">
            {!! $notice->bodyHtml() !!}
        </div>

        @if ($notice->attachment)
            <div class="mt-6 flex items-center justify-between rounded-lg border border-slate-200 bg-slate-50 px-4 py-3 dark:border-slate-800 dark:bg-slate-800/50">
                <div class="text-sm">
                    <p class="font-medium text-slate-900 dark:text-slate-100">{{ $notice->attachment->original_name }}</p>
                    <p class="text-xs text-slate-500">{{ number_format($notice->attachment->size / 1024, 1) }} KB</p>
                </div>
                <x-ui.button size="sm" variant="secondary" :href="route('notices.attachment', $notice)">{{ __('Download') }}</x-ui.button>
            </div>
        @endif
    </x-ui.card>
</div>
