<x-layouts::guest :title="__('Choose a new password')">
    <form method="POST" action="{{ route('password.update') }}" class="space-y-4" novalidate>
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">
        <x-form.input name="email" :label="__('Email')" type="email" :value="old('email', $email)" required autocomplete="email" />
        <x-form.input name="password" :label="__('New password')" type="password" required autocomplete="new-password" />
        <x-form.input name="password_confirmation" :label="__('Confirm new password')" type="password" required autocomplete="new-password" />
        @include('auth._password-hint')
        <x-ui.button type="submit" class="w-full">{{ __('Reset password') }}</x-ui.button>
    </form>
</x-layouts::guest>
