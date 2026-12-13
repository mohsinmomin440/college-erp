@props(['title' => null])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full"
      x-data="{ dark: localStorage.getItem('theme') === 'dark' }"
      x-init="$watch('dark', v => localStorage.setItem('theme', v ? 'dark' : 'light'))"
      :class="{ 'dark': dark }">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? __($title).' · ' : '' }}{{ config('app.name') }}</title>
    <script>if (localStorage.getItem('theme') === 'dark') document.documentElement.classList.add('dark');</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="h-full bg-slate-50 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
<div x-data="{ sidebar: false }" class="min-h-full">
    {{-- Mobile slide-over --}}
    <div x-show="sidebar" x-cloak class="fixed inset-0 z-40 lg:hidden" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-slate-900/50" x-on:click="sidebar = false"></div>
        <aside class="fixed inset-y-0 left-0 flex w-64 flex-col gap-6 overflow-y-auto bg-white p-4 dark:bg-slate-900" x-trap.noscroll="sidebar">
            <a href="{{ route('dashboard') }}" class="px-3 text-lg font-bold text-indigo-600">{{ config('app.name') }}</a>
            <x-layout.sidebar />
        </aside>
    </div>

    {{-- Desktop sidebar --}}
    <aside class="hidden border-r border-slate-200 bg-white lg:fixed lg:inset-y-0 lg:flex lg:w-64 lg:flex-col lg:gap-6 lg:overflow-y-auto lg:p-4 dark:border-slate-800 dark:bg-slate-900">
        <a href="{{ route('dashboard') }}" class="px-3 text-lg font-bold text-indigo-600">{{ config('app.name') }}</a>
        <x-layout.sidebar />
    </aside>

    <div class="lg:pl-64">
        <header class="sticky top-0 z-30 flex h-14 items-center gap-3 border-b border-slate-200 bg-white/90 px-4 backdrop-blur sm:px-6 dark:border-slate-800 dark:bg-slate-900/90">
            <button type="button" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 lg:hidden dark:hover:bg-slate-800" x-on:click="sidebar = true" aria-label="{{ __('Open menu') }}">☰</button>
            <div class="flex-1 truncate text-sm text-slate-500">{{ __($breadcrumb ?? $title ?? '') }}</div>
            <button type="button" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800" x-on:click="dark = !dark" data-light-label="{{ __('Switch to light mode') }}" data-dark-label="{{ __('Switch to dark mode') }}" :aria-label="dark ? $el.dataset.lightLabel : $el.dataset.darkLabel">
                <span x-show="!dark">☾</span><span x-show="dark" x-cloak>☀</span>
            </button>
            @auth
                <livewire:account.notification-bell />
            @endauth
            <x-layout.user-menu />
        </header>

        <main class="mx-auto max-w-7xl px-4 py-6 sm:px-6 lg:px-8">
            @if ($title || isset($actions))
                <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
                    @if ($title)<h1 class="text-2xl font-semibold tracking-tight">{{ __($title) }}</h1>@endif
                    {{ $actions ?? '' }}
                </div>
            @endif
            {{ $slot }}
        </main>
    </div>
</div>
<x-ui.toast />
@livewireScripts
</body>
</html>
