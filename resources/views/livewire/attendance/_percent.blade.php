{{-- $percent (float|null), $band (string) --}}
<span @class(['font-semibold tabular-nums',
    'text-rose-600' => $band === 'shortage', 'text-amber-600' => $band === 'warning',
    'text-emerald-700 dark:text-emerald-400' => $band === 'ok', 'text-slate-400' => $band === 'none'])>{{ $percent === null ? '—' : number_format($percent, 2).'%' }}</span>
