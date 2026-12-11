<div {{ $attributes->class('rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800') }}>
    <p class="text-sm font-medium text-slate-500 dark:text-slate-400">{{ $label }}</p>
    <p class="mt-2 text-2xl font-semibold tracking-tight text-slate-900 dark:text-white">{{ $value }}</p>
    @if ($trendLabel() || $hint)
        <p class="mt-1 flex items-center gap-2 text-xs text-slate-500">
            @if ($trendLabel())<span class="{{ $trendClasses() }} font-medium">{{ $trendLabel() }}</span>@endif
            @if ($hint)<span>{{ $hint }}</span>@endif
        </p>
    @endif
</div>
