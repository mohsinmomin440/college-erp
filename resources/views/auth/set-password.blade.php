<x-layouts::guest :title="__('Set your password')">
    <p class="mb-4 text-sm text-slate-600 dark:text-slate-300">
        {!! __('Welcome, :name. Your login ID is :id. Choose a password to activate your account.', ['name' => e($user->name), 'id' => '<strong>'.e($user->login_id).'</strong>']) !!}
    </p>
    <form method="POST" action="{{ $action }}" class="space-y-4" novalidate>
        @csrf
        <x-form.input name="password" :label="__('Password')" type="password" required autofocus autocomplete="new-password" />
        <x-form.input name="password_confirmation" :label="__('Confirm password')" type="password" required autocomplete="new-password" />
        @include('auth._password-hint')
        <x-ui.button type="submit" class="w-full">{{ __('Activate account') }}</x-ui.button>
    </form>
</x-layouts::guest>
