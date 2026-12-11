<x-layouts::guest title="Forgot password">
    <p class="mb-4 text-sm text-slate-600 dark:text-slate-300">Enter your email. If an active account uses it, we will send a reset link.</p>
    <form method="POST" action="{{ route('password.email') }}" class="space-y-4" novalidate>
        @csrf
        <x-form.input name="email" label="Email" type="email" :value="old('email')" required autofocus autocomplete="email" />
        <x-ui.button type="submit" class="w-full">Send reset link</x-ui.button>
    </form>
    <p class="mt-4 text-center text-sm"><a href="{{ route('login') }}" class="text-indigo-600 hover:underline">Back to login</a></p>
</x-layouts::guest>
