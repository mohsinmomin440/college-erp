<x-layouts::guest title="Set your password">
    <p class="mb-4 text-sm text-slate-600 dark:text-slate-300">
        Welcome, {{ $user->name }}. Your login ID is <strong>{{ $user->login_id }}</strong>. Choose a password to activate your account.
    </p>
    <form method="POST" action="{{ $action }}" class="space-y-4" novalidate>
        @csrf
        <x-form.input name="password" label="Password" type="password" required autofocus autocomplete="new-password" />
        <x-form.input name="password_confirmation" label="Confirm password" type="password" required autocomplete="new-password" />
        @include('auth._password-hint')
        <x-ui.button type="submit" class="w-full">Activate account</x-ui.button>
    </form>
</x-layouts::guest>
