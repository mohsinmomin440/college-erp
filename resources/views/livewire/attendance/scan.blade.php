<div class="mx-auto max-w-md">
    <x-ui.card :title="__('Mark my attendance')">
        @if ($message)
            <p @class(['mb-4 rounded-lg px-4 py-3 text-sm', 'bg-emerald-50 text-emerald-800' => $ok, 'bg-rose-50 text-rose-800' => ! $ok]) role="status">{{ $message }}</p>
        @endif
        @unless ($ok)
            <p class="mb-4 text-sm text-slate-600 dark:text-slate-300">{{ __('Press the button while you are in the lecture. The code on the screen is valid for one minute.') }}</p>
            <x-ui.button wire:click="confirm" loading="confirm" class="w-full justify-center">{{ __('I am present') }}</x-ui.button>
        @endunless
    </x-ui.card>
</div>
