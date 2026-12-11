<div {{ $attributes->class('overflow-x-auto rounded-xl ring-1 ring-slate-200 dark:ring-slate-800') }}>
    <table class="min-w-full divide-y divide-slate-200 text-sm dark:divide-slate-800">
        @isset($head)
            <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500 dark:bg-slate-800/50 dark:text-slate-400">
                <tr>{{ $head }}</tr>
            </thead>
        @endisset
        <tbody @class(['divide-y divide-slate-100 bg-white dark:divide-slate-800 dark:bg-slate-900', '[&>tr:nth-child(even)]:bg-slate-50/50 dark:[&>tr:nth-child(even)]:bg-slate-800/30' => $striped])>
            {{ $slot }}
        </tbody>
    </table>
</div>
