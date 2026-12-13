<div class="flex items-center gap-2">
    <form method="POST" action="{{ route('locale.switch') }}" x-data>
        @csrf
        <label for="header-locale-switcher" class="sr-only">{{ __('Language') }}</label>
        <select id="header-locale-switcher" name="locale" x-on:change="$el.form.submit()"
                class="rounded-lg border-0 py-1.5 pl-2.5 pr-7 text-xs shadow-sm ring-1 ring-inset ring-slate-300 dark:bg-slate-900 dark:ring-slate-700">
            @foreach (config('erp.supported_locales', ['en' => 'English']) as $code => $localeLabel)
                <option value="{{ $code }}" @selected(app()->getLocale() === $code)>{{ $localeLabel }}</option>
            @endforeach
        </select>
        <noscript><button type="submit" class="text-xs">{{ __('Switch') }}</button></noscript>
    </form>

    @if (count($roles) > 1)
        <form method="POST" action="{{ route('account.role.switch') }}" x-data>
            @csrf
            <label for="role-switcher" class="sr-only">{{ __('Acting as') }}</label>
            <select id="role-switcher" name="role" x-on:change="$el.form.submit()"
                    class="rounded-lg border-0 py-1.5 pl-3 pr-8 text-sm shadow-sm ring-1 ring-inset ring-slate-300 dark:bg-slate-900 dark:ring-slate-700">
                @foreach ($roles as $value => $label)
                    <option value="{{ $value }}" @selected($value === $active)>{{ __($label) }}</option>
                @endforeach
            </select>
            <noscript><button type="submit" class="text-sm">{{ __('Switch') }}</button></noscript>
        </form>
    @elseif ($active)
        <x-ui.badge color="indigo">{{ __($roles[$active] ?? $active) }}</x-ui.badge>
    @endif

    <div x-data="{ open: false }" class="relative" x-on:keydown.escape="open = false">
        <button type="button" x-on:click="open = !open" :aria-expanded="open" aria-haspopup="true"
                class="flex items-center gap-2 rounded-lg px-2 py-1.5 text-sm font-medium hover:bg-slate-100 dark:hover:bg-slate-800">
            <span class="max-w-32 truncate">{{ $user->name }}</span> <span aria-hidden="true">▾</span>
        </button>
        <div x-show="open" x-cloak x-on:click.outside="open = false" x-transition
             class="absolute right-0 z-40 mt-2 w-48 rounded-xl bg-white py-1 shadow-lg ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800">
            <p class="truncate px-4 py-2 text-xs text-slate-500">{{ $user->login_id }}</p>
            <a href="{{ route('account.security') }}" class="block px-4 py-2 text-sm hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('Account security') }}</a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="block w-full px-4 py-2 text-left text-sm text-rose-600 hover:bg-slate-100 dark:hover:bg-slate-800">{{ __('Log out') }}</button>
            </form>
        </div>
    </div>
</div>
