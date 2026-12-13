<x-layouts::guest :title="__('Log in')">
    <form method="POST" action="{{ route('login.store') }}" class="space-y-4" novalidate>
        @csrf
        <x-form.input name="login" :label="__('Login ID or email')" :value="old('login')" required autofocus autocomplete="username" :hint="__('Employee code, enrollment number or email.')" />
        <x-form.input name="password" :label="__('Password')" type="password" required autocomplete="current-password" />
        <div class="flex items-center justify-between">
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300 text-indigo-600"> {{ __('Remember me') }}
            </label>
            <a href="{{ route('password.request') }}" class="text-sm font-medium text-indigo-600 hover:underline">{{ __('Forgot password?') }}</a>
        </div>
        <x-ui.button type="submit" class="w-full">{{ __('Log in') }}</x-ui.button>
    </form>
</x-layouts::guest>
