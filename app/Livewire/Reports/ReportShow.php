<?php

declare(strict_types=1);

namespace App\Livewire\Reports;

use App\Exceptions\Domain\ReportException;
use App\Exports\ArrayExport;
use App\Models\User;
use App\Reports\Contracts\Report;
use App\Reports\ReportRegistry;
use App\Services\Reports\ReportExportService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Dynamic report viewer & sync/queued exporter (/reports/{key}).
 */
final class ReportShow extends Component
{
    use WithPagination;

    #[Locked]
    public string $key;

    /** @var array<string, mixed> */
    #[Url]
    public array $filters = [];

    public function mount(string $key, ReportRegistry $registry): void
    {
        $this->authorize('reports.view');
        $report = $registry->find($key);
        abort_if($report === null, 404);

        $actor = $this->actor();
        abort_unless($report->allowedFor($actor), 403);

        $this->key = $key;

        foreach ($report->filterSchema($actor) as $name => $def) {
            if (! array_key_exists($name, $this->filters)) {
                $this->filters[$name] = $def['default'] ?? '';
            }
        }
    }

    public function updatedFilters(): void
    {
        $this->resetPage();
    }

    public function export(string $format, ReportRegistry $registry, ReportExportService $exports): BinaryFileResponse|StreamedResponse|null
    {
        $actor = $this->actor();
        abort_unless($actor->can('reports.export'), 403);

        $report = $this->loadAuthorizedReport($registry, $actor);
        $built = $report->build($this->filters, $actor);
        $rows = $built['rows'];
        $headings = $built['headings'];
        $summary = $built['summary'] ?? [];

        try {
            if ($exports->shouldQueue(count($rows))) {
                $exports->queueExport($report, $this->filters, $format, $actor);
                Toast::info('This report has '.number_format(count($rows)).' rows and is generating in the background. You will receive a notification when it is ready.', $this);

                return null;
            }

            if (strtolower($format) === 'xlsx') {
                return Excel::download(
                    new ArrayExport($headings, $rows),
                    Str::slug($report->key()).'-'.now()->format('Y-m-d-His').'.xlsx',
                );
            }

            if (strtolower($format) === 'pdf') {
                $bytes = $exports->pdfBytesSync($report, $headings, $rows, $actor, $summary);
                $fileName = Str::slug($report->key()).'-'.now()->format('Y-m-d-His').'.pdf';

                return response()->streamDownload(
                    static function () use ($bytes): void {
                        echo $bytes;
                    },
                    $fileName,
                    ['Content-Type' => 'application/pdf'],
                );
            }

            throw new ReportException("Unsupported export format [{$format}].");
        } catch (ReportException $e) {
            Toast::error($e->getMessage(), $this);

            return null;
        }
    }

    public function render(ReportRegistry $registry, ReportExportService $exports): View
    {
        $actor = $this->actor();
        $report = $this->loadAuthorizedReport($registry, $actor);
        $schema = $report->filterSchema($actor);
        $built = $report->build($this->filters, $actor);

        $allRows = $built['rows'];
        $total = count($allRows);
        $perPage = 50;
        $page = $this->getPage();
        $slice = array_slice($allRows, ($page - 1) * $perPage, $perPage);

        $paginator = new LengthAwarePaginator(
            $slice,
            $total,
            $perPage,
            $page,
            ['path' => request()->url(), 'query' => request()->query()],
        );

        return view('livewire.reports.show', [
            'report' => $report,
            'schema' => $schema,
            'headings' => $built['headings'],
            'rows' => $paginator,
            'totalRows' => $total,
            'summary' => $built['summary'] ?? [],
            'canExport' => $actor->can('reports.export'),
            'willQueue' => $exports->shouldQueue($total),
        ])->title($report->title());
    }

    private function loadAuthorizedReport(ReportRegistry $registry, User $actor): Report
    {
        $this->authorize('reports.view');
        $report = $registry->find($this->key);
        abort_if($report === null, 404);
        abort_unless($report->allowedFor($actor), 403);

        return $report;
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
