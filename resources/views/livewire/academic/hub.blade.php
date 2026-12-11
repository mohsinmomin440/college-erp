<div class="space-y-6">
    <x-ui.card>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div>
                <p class="text-sm text-slate-500 dark:text-slate-400">Academic year in view</p>
                <p class="text-xl font-semibold">{{ $year?->name ?? 'None yet' }}
                    @if ($year?->is_current)<x-ui.badge color="indigo">Current</x-ui.badge>@endif
                </p>
                @if ($year === null)
                    <p class="mt-1 text-sm text-amber-700 dark:text-amber-300">Add an academic year and make it current to start.</p>
                @endif
            </div>
            @can('manage', App\Models\AcademicYear::class)
                <x-ui.button variant="secondary" :href="route('academic.clone-year')" wire:navigate>Clone year</x-ui.button>
            @endcan
        </div>
    </x-ui.card>

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        @foreach ($sections as [$label, $route, $count, $unit])
            <a href="{{ route($route) }}" wire:navigate
               class="rounded-xl bg-white p-5 shadow-sm ring-1 ring-slate-200 transition hover:ring-indigo-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-600 dark:bg-slate-900 dark:ring-slate-800">
                <p class="font-medium text-slate-900 dark:text-slate-100">{{ $label }}</p>
                <p class="mt-1 text-sm text-slate-500 dark:text-slate-400"><span class="tabular-nums">{{ $count }}</span> {{ $unit }}</p>
            </a>
        @endforeach
    </div>
</div>
