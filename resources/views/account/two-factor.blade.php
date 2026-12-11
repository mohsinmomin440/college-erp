<x-layouts::app title="Two-factor authentication">
    <div class="max-w-2xl space-y-6">
        @if (session('recovery_codes'))
            <x-ui.card title="Recovery codes" description="Store these somewhere safe. Each works once if you lose your phone. They will not be shown again.">
                <ul class="grid grid-cols-2 gap-2 font-mono text-sm">
                    @foreach (session('recovery_codes') as $code)<li>{{ $code }}</li>@endforeach
                </ul>
            </x-ui.card>
        @endif

        @if ($enabled)
            <x-ui.card title="Two-factor authentication is on" :description="'Enabled on '.$user->two_factor_confirmed_at?->format(config('erp.formats.datetime')).'.'">
                @if ($user->requiresTwoFactor())
                    <p class="text-sm text-slate-600 dark:text-slate-300">Your role requires two-factor authentication, so it cannot be turned off.</p>
                @else
                    <form method="POST" action="{{ route('account.two-factor.destroy') }}" class="space-y-4" novalidate>
                        @csrf
                        @method('DELETE')
                        <x-form.input name="current_password" label="Current password" type="password" required autocomplete="current-password" />
                        <x-ui.button type="submit" variant="danger">Turn off</x-ui.button>
                    </form>
                @endif
            </x-ui.card>
        @else
            @if ($user->requiresTwoFactor())
                <div class="rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800 dark:bg-amber-500/10 dark:text-amber-300" role="alert">Your role requires two-factor authentication. Set it up to continue.</div>
            @endif
            <x-ui.card title="Set up an authenticator app" description="Scan the QR code with Google Authenticator, Microsoft Authenticator or a similar app, then enter the 6-digit code.">
                <div class="flex flex-col gap-6 sm:flex-row">
                    <div class="shrink-0 rounded-lg bg-white p-2" aria-hidden="true">{!! $qr !!}</div>
                    <div class="space-y-4">
                        <p class="text-sm text-slate-600 dark:text-slate-300">Can't scan? Enter this key manually:<br><code class="break-all font-mono text-xs">{{ $secret }}</code></p>
                        <form method="POST" action="{{ route('account.two-factor.store') }}" class="space-y-4" novalidate>
                            @csrf
                            <x-form.input name="code" label="6-digit code" required inputmode="numeric" autocomplete="one-time-code" />
                            <x-ui.button type="submit">Turn on</x-ui.button>
                        </form>
                    </div>
                </div>
            </x-ui.card>
        @endif
    </div>
</x-layouts::app>
