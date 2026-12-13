@props([
    'chart' => [],
    'emptyText' => 'No chart data available yet.',
    'height' => 'h-64',
])

@php
    $hasData = ! empty($chart['labels']) && ! empty($chart['datasets']);
    $json = $hasData ? json_encode($chart, JSON_THROW_ON_ERROR) : '';
@endphp

@if ($hasData)
    <div class="relative {{ $height }}" wire:key="chart-{{ md5($json) }}">
        <canvas data-chart="{{ $json }}" aria-label="{{ $chart['title'] ?? __('Chart') }}"></canvas>
    </div>
@else
    <div class="flex {{ $height }} items-center justify-center rounded-lg border border-dashed border-slate-200 text-sm text-slate-400 dark:border-slate-800">
        {{ $emptyText === 'No chart data available yet.' ? __('No chart data available yet.') : $emptyText }}
    </div>
@endif
