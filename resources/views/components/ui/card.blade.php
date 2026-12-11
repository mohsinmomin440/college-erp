<section {{ $attributes->class('rounded-xl bg-white shadow-sm ring-1 ring-slate-200 dark:bg-slate-900 dark:ring-slate-800') }}>
    @if ($title || isset($actions))
        <header class="flex items-start justify-between gap-4 border-b border-slate-200 px-6 py-4 dark:border-slate-800">
            <div>
                @if ($title)<h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $title }}</h2>@endif
                @if ($description)<p class="mt-1 text-sm text-slate-500 dark:text-slate-400">{{ $description }}</p>@endif
            </div>
            {{ $actions ?? '' }}
        </header>
    @endif
    <div @class(['p-6' => $padded])>{{ $slot }}</div>
</section>
