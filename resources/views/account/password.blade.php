<x-layouts::app :title="__('Change password')">
    <x-ui.card class="max-w-xl">
        @if (auth()->user()->must_change_password)
            <div class="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-300" role="alert">{{ __('You must choose a new password before continuing.') }}</div>
        @endif
        <form method="POST" action="{{ route('account.password.update') }}" class="space-y-4" novalidate>
            @csrf
            @method('PUT')
            <x-form.input name="current_password" :label="__('Current password')" type="password" required autocomplete="current-password" />
            <x-form.input name="password" :label="__('New password')" type="password" required autocomplete="new-password" />
            <x-form.input name="password_confirmation" :label="__('Confirm new password')" type="password" required autocomplete="new-password" />
            @include('auth._password-hint')
            <div class="flex justify-end"><x-ui.button type="submit">{{ __('Change password') }}</x-ui.button></div>
        </form>
    </x-ui.card>
</x-layouts::app>
