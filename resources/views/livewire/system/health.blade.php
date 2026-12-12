@php
    $db = $summary['database'];
    $queue = $summary['queue'];
    $scheduler = $summary['scheduler'];
    $storage = $summary['storage'];
    $env = $summary['environment'];
    $dt = config('erp.formats.datetime', 'd-m-Y h:i A');
@endphp

<div class="space-y-6">
    @if ($env['debug_warning'])
        <div class="rounded-xl border border-rose-300 bg-rose-50 px-4 py-3 text-sm text-rose-800 dark:border-rose-500/40 dark:bg-rose-500/10 dark:text-rose-200" role="alert">
            <strong>Security warning:</strong> <code>APP_DEBUG=true</code> is enabled in a production environment. Set <code>APP_DEBUG=false</code> immediately.
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-ui.card>
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Database</p>
            <div class="mt-2 flex items-center justify-between">
                <span class="text-lg font-semibold">{{ $db['ok'] ? 'Connected' : 'Error' }}</span>
                <x-ui.badge :color="$db['ok'] ? 'emerald' : 'rose'">{{ $db['ok'] ? 'OK' : 'Down' }}</x-ui.badge>
            </div>
            <p class="mt-2 text-xs text-slate-500">{{ $db['driver'] }} · {{ $db['database'] }}</p>
            @if ($db['error'])
                <p class="mt-1 text-xs text-rose-600">{{ $db['error'] }}</p>
            @endif
        </x-ui.card>

        <x-ui.card>
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Queue backlog</p>
            <div class="mt-2 flex items-center justify-between">
                <span class="text-2xl font-semibold tabular-nums">{{ $queue['pending'] }}</span>
                <x-ui.badge :color="$queue['failed'] > 0 ? 'rose' : ($queue['pending'] > 50 ? 'amber' : 'emerald')">
                    {{ $queue['failed'] }} failed
                </x-ui.badge>
            </div>
            <p class="mt-2 text-xs text-slate-500">
                Driver: {{ $queue['driver'] }}
                @if ($queue['oldest_age_seconds'] !== null)
                    · oldest {{ $queue['oldest_age_seconds'] }}s
                @endif
            </p>
        </x-ui.card>

        <x-ui.card>
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Scheduler heartbeat</p>
            <div class="mt-2 flex items-center justify-between">
                <span class="text-lg font-semibold">{{ $scheduler['stale'] ? 'Stale' : 'Healthy' }}</span>
                <x-ui.badge :color="$scheduler['stale'] ? 'rose' : 'emerald'">
                    {{ $scheduler['stale'] ? 'Stale' : 'Active' }}
                </x-ui.badge>
            </div>
            <p class="mt-2 text-xs text-slate-500">
                @if ($scheduler['last_run_at'])
                    Last run: {{ $scheduler['last_run_at']->format($dt) }} ({{ $scheduler['age_minutes'] }} min ago)
                @else
                    No scheduler run recorded yet.
                @endif
            </p>
        </x-ui.card>

        <x-ui.card>
            <p class="text-xs font-medium uppercase tracking-wider text-slate-400">Private disk & backups</p>
            <div class="mt-2 flex items-center justify-between">
                <span class="text-2xl font-semibold tabular-nums">
                    {{ $storage['used_percent'] !== null ? $storage['used_percent'].'%' : '—' }}
                </span>
                <x-ui.badge color="indigo">{{ $storage['backups_count'] }} backups</x-ui.badge>
            </div>
            <p class="mt-2 text-xs text-slate-500">
                @if ($storage['free_bytes'] !== null && $storage['total_bytes'] !== null)
                    {{ number_format($storage['free_bytes'] / 1073741824, 1) }} GB free of {{ number_format($storage['total_bytes'] / 1073741824, 1) }} GB
                @else
                    Disk metrics unavailable
                @endif
            </p>
        </x-ui.card>
    </div>

    <x-ui.card title="Runtime & drivers">
        <dl class="grid gap-4 text-sm sm:grid-cols-2 lg:grid-cols-3">
            <div><dt class="text-slate-500 dark:text-slate-400">Environment</dt><dd class="font-medium">{{ $env['app_env'] }} (debug: {{ $env['app_debug'] ? 'on' : 'off' }})</dd></div>
            <div><dt class="text-slate-500 dark:text-slate-400">Mail driver</dt><dd class="font-medium">{{ $env['mail_driver'] }}</dd></div>
            <div><dt class="text-slate-500 dark:text-slate-400">Cache store</dt><dd class="font-medium">{{ $env['cache_store'] }}</dd></div>
            <div><dt class="text-slate-500 dark:text-slate-400">PHP / Laravel</dt><dd class="font-medium">{{ $env['php_version'] }} / {{ $env['laravel_version'] }}</dd></div>
            <div><dt class="text-slate-500 dark:text-slate-400">App revision</dt><dd class="font-mono text-xs font-medium">{{ $env['app_version'] }}</dd></div>
        </dl>
    </x-ui.card>

    <x-ui.card title="Failed jobs" :padded="false">
        @if ($failedJobs->isEmpty())
            <div class="p-6">
                <x-ui.empty-state title="No failed jobs" description="All queued jobs completed cleanly." />
            </div>
        @else
            <x-ui.table>
                <x-slot:head>
                    <th scope="col" class="px-4 py-3">Job</th>
                    <th scope="col" class="px-4 py-3">Queue</th>
                    <th scope="col" class="px-4 py-3">Error</th>
                    <th scope="col" class="px-4 py-3">Failed at</th>
                    <th scope="col" class="px-4 py-3 text-right">Actions</th>
                </x-slot:head>
                @foreach ($failedJobs as $job)
                    <tr>
                        <td class="px-4 py-3 font-medium">{{ $job['job_name'] }}<div class="font-mono text-xs text-slate-400">{{ $job['uuid'] }}</div></td>
                        <td class="px-4 py-3 text-sm">{{ $job['connection'] }} / {{ $job['queue'] }}</td>
                        <td class="px-4 py-3 text-xs text-rose-600 dark:text-rose-400">{{ $job['error_summary'] }}</td>
                        <td class="px-4 py-3 text-xs text-slate-500">{{ $job['failed_at'] }}</td>
                        <td class="px-4 py-3 text-right">
                            <div class="inline-flex gap-2">
                                <x-ui.button size="sm" variant="secondary" wire:click="retryJob('{{ $job['uuid'] }}')" loading="retryJob">Retry</x-ui.button>
                                <x-ui.button size="sm" variant="ghost" wire:click="forgetJob('{{ $job['uuid'] }}')" loading="forgetJob">Forget</x-ui.button>
                            </div>
                        </td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.card>
</div>
