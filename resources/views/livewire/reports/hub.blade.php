<div class="space-y-6">
    @if ($canExport && $recentExports->isNotEmpty())
        <x-ui.card title="Recent background exports" description="Large exports expire after 7 days." :padded="false">
            <ul class="divide-y divide-slate-100 text-sm dark:divide-slate-800">
                @foreach ($recentExports as $upload)
                    <li class="flex flex-wrap items-center justify-between gap-2 px-4 py-2.5" wire:key="exp-{{ $upload->id }}">
                        <div>
                            <p class="font-medium text-slate-900 dark:text-slate-100">{{ $upload->original_name }}</p>
                            <p class="text-xs text-slate-500">{{ number_format($upload->size / 1024, 1) }} KB</p>
                        </div>
                        <x-ui.button size="sm" variant="secondary" :href="route('reports.exports.download', $upload)">Download</x-ui.button>
                    </li>
                @endforeach
            </ul>
        </x-ui.card>
    @endif

    @forelse ($grouped as $group)
        @php($cat = $group['category'])
        <section class="space-y-3">
            <div class="flex items-center gap-2">
                <h2 class="text-base font-semibold text-slate-900 dark:text-slate-100">{{ $cat->label() }}</h2>
                <x-ui.badge :color="$cat->color()">{{ count($group['reports']) }}</x-ui.badge>
            </div>

            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($group['reports'] as $report)
                    <div class="flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-800 dark:bg-slate-900">
                        <div>
                            <h3 class="text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $report->title() }}</h3>
                            <p class="mt-1 text-xs text-slate-500 dark:text-slate-400">{{ $report->description() }}</p>
                        </div>
                        <div class="mt-4 flex items-center justify-between gap-2 pt-2">
                            <x-ui.button size="sm" :href="route('reports.show', $report->key())" wire:navigate>
                                Open report
                            </x-ui.button>
                            @if ($report->legacyRoute())
                                <a href="{{ route($report->legacyRoute()) }}" wire:navigate
                                   class="text-xs font-medium text-indigo-600 hover:underline dark:text-indigo-400">
                                    {{ $report->legacyRoute() === 'reports.at-risk' ? 'Risk dashboard →' : 'Classic view →' }}
                                </a>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @empty
        <x-ui.empty-state title="No reports available" description="Your active role does not have access to any reports." />
    @endforelse
</div>
