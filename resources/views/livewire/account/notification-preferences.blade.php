<div class="max-w-2xl space-y-6">
    <div class="flex items-center justify-between">
        <p class="text-sm text-slate-500 dark:text-slate-400">
            {{ __('In-app notifications are always on. Choose which categories also send an email to your account address.') }}
        </p>
        <x-ui.button size="sm" variant="secondary" :href="route('notifications')">{{ __('Back') }}</x-ui.button>
    </div>

    <x-ui.card :title="__('Email preferences')">
        <form wire:submit="save" class="space-y-4">
            <ul class="divide-y divide-slate-200 dark:divide-slate-800">
                @foreach ($categories as $category)
                    <li class="flex items-start justify-between gap-4 py-3 first:pt-0 last:pb-0">
                        <div>
                            <p class="text-sm font-medium text-slate-900 dark:text-slate-100">{{ $category->label() }}</p>
                            <p class="text-xs text-slate-500 dark:text-slate-400">{{ $category->description() }}</p>
                        </div>
                        <label class="inline-flex shrink-0 items-center gap-2 text-sm text-slate-700 dark:text-slate-300">
                            <input type="checkbox" wire:model="mail.{{ $category->value }}" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-600">
                            {{ __('Email') }}
                        </label>
                    </li>
                @endforeach
            </ul>

            <p class="rounded-lg bg-slate-50 px-3 py-2 text-xs text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                {{ __('Security emails (account invitations, password resets, and two-factor authentication) are always sent and cannot be turned off.') }}
            </p>

            <div class="flex justify-end border-t border-slate-200 pt-4 dark:border-slate-800">
                <x-ui.button type="submit" loading="save">{{ __('Save preferences') }}</x-ui.button>
            </div>
        </form>
    </x-ui.card>
</div>
