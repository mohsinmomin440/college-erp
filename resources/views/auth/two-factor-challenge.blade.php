<x-layouts::guest :title="__('Two-factor authentication')">
    <p class="mb-4 text-sm text-slate-600 dark:text-slate-300">{{ __('Enter the 6-digit code from your authenticator app, or one of your recovery codes.') }}</p>
    <form method="POST" action="{{ route('two-factor.challenge.store') }}" class="space-y-4" novalidate>
        @csrf
        <x-form.input name="code" :label="__('Code')" required autofocus autocomplete="one-time-code" inputmode="text" />
        <x-ui.button type="submit" class="w-full">{{ __('Verify') }}</x-ui.button>
    </form>
    <p class="mt-4 text-center text-sm"><a href="{{ route('login') }}" class="text-indigo-600 hover:underline">{{ __('Back to login') }}</a></p>
</x-layouts::guest>
