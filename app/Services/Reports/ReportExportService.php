<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Exceptions\Domain\ReportException;
use App\Exports\ArrayExport;
use App\Jobs\ExportReportJob;
use App\Models\Upload;
use App\Models\User;
use App\Notifications\ReportReadyNotification;
use App\Reports\Contracts\Report;
use App\Services\Core\PdfService;
use App\Services\Core\UploadService;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Unified Excel and PDF report exporter (Phase 6D §6.2):
 * - <= 2,000 rows: synchronous download
 * - > 2,000 rows: queued via ExportReportJob -> stored privately -> in-app ReportReadyNotification
 * - PDF capped at 5,000 rows cleanly
 */
final class ReportExportService
{
    public const SYNC_ROW_LIMIT = 2000;

    public const PDF_MAX_ROWS = 5000;

    public function __construct(
        private readonly PdfService $pdf,
        private readonly UploadService $uploads,
    ) {}

    public function shouldQueue(int $rowCount): bool
    {
        return $rowCount > self::SYNC_ROW_LIMIT;
    }

    /**
     * @param  list<string>  $headings
     * @param  list<list<string|int|float|null>>  $rows
     * @param  array<string, string>  $summary
     *
     * @throws ReportException
     */
    public function downloadSync(
        Report $report,
        array $headings,
        array $rows,
        string $format,
        User $actor,
        array $summary = [],
    ): BinaryFileResponse|Response {
        $this->assertCanExport($report, $actor);

        $format = strtolower($format);
        $baseName = Str::slug($report->key()).'-'.now()->format('Y-m-d-His');

        if ($format === 'xlsx') {
            return Excel::download(new ArrayExport($headings, $rows), $baseName.'.xlsx');
        }

        if ($format === 'pdf') {
            $this->assertPdfLimit(count($rows));

            return $this->pdf->inline(
                'pdf.report',
                $this->pdfViewData($report, $headings, $rows, $summary, $actor),
                $baseName.'.pdf',
                'a4',
                count($headings) > 6 ? 'landscape' : 'portrait',
            );
        }

        throw new ReportException("Unsupported export format [{$format}].");
    }

    /**
     * Render raw PDF bytes synchronously (for Livewire streamDownload).
     *
     * @param  list<string>  $headings
     * @param  list<list<string|int|float|null>>  $rows
     * @param  array<string, string>  $summary
     *
     * @throws ReportException
     */
    public function pdfBytesSync(
        Report $report,
        array $headings,
        array $rows,
        User $actor,
        array $summary = [],
    ): string {
        $this->assertCanExport($report, $actor);
        $this->assertPdfLimit(count($rows));

        return $this->pdf->render(
            'pdf.report',
            $this->pdfViewData($report, $headings, $rows, $summary, $actor),
            'a4',
            count($headings) > 6 ? 'landscape' : 'portrait',
        );
    }

    /**
     * @param  array<string, mixed>  $filters
     *
     * @throws ReportException
     */
    public function queueExport(Report $report, array $filters, string $format, User $actor): void
    {
        $this->assertCanExport($report, $actor);
        $format = strtolower($format);

        if (! in_array($format, ['xlsx', 'pdf'], true)) {
            throw new ReportException("Unsupported export format [{$format}].");
        }

        ExportReportJob::dispatch($report->key(), $filters, $format, $actor->getKey());
    }

    /**
     * Executed by ExportReportJob for large (>2000 row) datasets.
     *
     * @param  array<string, mixed>  $filters
     *
     * @throws ReportException
     */
    public function generateQueuedExport(Report $report, array $filters, string $format, User $actor): Upload
    {
        $this->assertCanExport($report, $actor);
        $format = strtolower($format);

        $built = $report->build($filters, $actor);
        $headings = $built['headings'];
        $rows = $built['rows'];
        $summary = $built['summary'] ?? [];

        $baseName = Str::slug($report->key()).'-'.now()->format('Y-m-d-His');

        if ($format === 'xlsx') {
            $bytes = Excel::raw(new ArrayExport($headings, $rows), ExcelWriter::XLSX);
            $mime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
            $fileName = $baseName.'.xlsx';
        } elseif ($format === 'pdf') {
            $this->assertPdfLimit(count($rows));
            $bytes = $this->pdf->render(
                'pdf.report',
                $this->pdfViewData($report, $headings, $rows, $summary, $actor),
                'a4',
                count($headings) > 6 ? 'landscape' : 'portrait',
            );
            $mime = 'application/pdf';
            $fileName = $baseName.'.pdf';
        } else {
            throw new ReportException("Unsupported export format [{$format}].");
        }

        $upload = $this->uploads->storeContents(
            $bytes,
            $fileName,
            $mime,
            'exports/'.$actor->getKey(),
            $actor,
            $actor->getKey(),
        );

        $actor->notify(new ReportReadyNotification($report->title(), $format, $upload->id));

        return $upload;
    }

    private function assertCanExport(Report $report, User $actor): void
    {
        if (! $actor->can('reports.export') || ! $report->allowedFor($actor)) {
            throw new ReportException('You are not authorized to export this report.');
        }
    }

    private function assertPdfLimit(int $rowCount): void
    {
        if ($rowCount > self::PDF_MAX_ROWS) {
            throw new ReportException('PDF export supports up to '.number_format(self::PDF_MAX_ROWS).' rows. Please filter the report or export to Excel.');
        }
    }

    /**
     * @param  list<string>  $headings
     * @param  list<list<string|int|float|null>>  $rows
     * @param  array<string, string>  $summary
     * @return array<string, mixed>
     */
    private function pdfViewData(Report $report, array $headings, array $rows, array $summary, User $actor): array
    {
        return [
            'reportTitle' => $report->title(),
            'headings' => $headings,
            'rows' => $rows,
            'summary' => $summary,
            'generatedBy' => $actor->name,
            'generatedAt' => now()->format((string) config('erp.formats.datetime')),
        ];
    }
}
