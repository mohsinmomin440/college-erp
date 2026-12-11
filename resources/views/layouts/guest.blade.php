@props(['title' => null, 'wide' => false])
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ? $title.' · ' : '' }}{{ config('app.name') }}</title>
    <script>if (localStorage.getItem('theme') === 'dark') document.documentElement.classList.add('dark');</script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>
<body class="flex min-h-full items-center justify-center bg-slate-50 px-4 py-12 font-sans text-slate-900 antialiased dark:bg-slate-950 dark:text-slate-100">
<main @class(['w-full', 'max-w-md' => ! $wide, 'max-w-3xl' => $wide])>
    <a href="{{ route('login') }}" class="mb-6 block text-center text-2xl font-bold text-indigo-600">{{ config('app.name') }}</a>
    <div class="rounded-xl bg-white p-6 shadow-sm ring-1 ring-slate-200 sm:p-8 dark:bg-slate-900 dark:ring-slate-800">
        @if ($title)<h1 class="mb-6 text-xl font-semibold tracking-tight">{{ $title }}</h1>@endif
        @if (session('status'))
            <div class="mb-4 rounded-lg bg-emerald-50 px-4 py-3 text-sm text-emerald-800 dark:bg-emerald-500/10 dark:text-emerald-300" role="status">{{ session('status') }}</div>
        @endif
        {{ $slot }}
    </div>
</main>
<x-ui.toast />
@livewireScripts
</body>
</html>
