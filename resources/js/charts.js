import { Chart, registerables } from 'chart.js';

Chart.register(...registerables);

function mountCharts() {
    const dark = document.documentElement.classList.contains('dark');
    const textColor = dark ? '#cbd5e1' : '#475569';
    const gridColor = dark ? 'rgba(148, 163, 184, 0.12)' : 'rgba(148, 163, 184, 0.25)';

    document.querySelectorAll('canvas[data-chart]').forEach((canvas) => {
        if (!(canvas instanceof HTMLCanvasElement) || canvas.dataset.chart === '') {
            return;
        }

        Chart.getChart(canvas)?.destroy();

        let spec;
        try {
            spec = JSON.parse(canvas.dataset.chart);
        } catch {
            return;
        }

        if (!spec || !Array.isArray(spec.labels) || !Array.isArray(spec.datasets)) {
            return;
        }

        const isPie = spec.type === 'doughnut' || spec.type === 'pie';

        new Chart(canvas, {
            type: spec.type || 'bar',
            data: { labels: spec.labels, datasets: spec.datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: spec.legend ?? (spec.datasets.length > 1 || isPie),
                        labels: { color: textColor, boxWidth: 12 },
                    },
                },
                scales: isPie
                    ? {}
                    : {
                          x: { ticks: { color: textColor }, grid: { display: false } },
                          y: {
                              beginAtZero: true,
                              suggestedMax: spec.suggestedMax ?? undefined,
                              ticks: { color: textColor },
                              grid: { color: gridColor },
                          },
                      },
            },
        });
    });
}

document.addEventListener('DOMContentLoaded', mountCharts);
document.addEventListener('livewire:navigated', mountCharts);
document.addEventListener('livewire:init', () => {
    window.Livewire?.hook('commit', ({ succeed }) => {
        succeed(() => requestAnimationFrame(mountCharts));
    });
});
