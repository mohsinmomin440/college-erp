<?php

declare(strict_types=1);

namespace App\Services\Core;

use App\Models\Upload;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * One place for PDF output (roadmap 3.4): ID cards, hall tickets,
 * receipts, marksheets, certificates, and reports. Views live in resources/views/pdf.
 * Remote resources are off in dompdf; images are passed as data URIs.
 */
final class PdfService
{
    public function __construct(
        private readonly UploadService $uploads,
        private readonly SettingsService $settings,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array{0: float, 1: float, 2: float, 3: float}|string  $paper  dompdf paper name or [0, 0, width, height] in points
     */
    public function inline(string $view, array $data, string $fileName, array|string $paper = 'a4', string $orientation = 'portrait'): Response
    {
        return Pdf::loadView($view, $this->withCollegeDefaults($data))
            ->setPaper($paper, $orientation)
            ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->stream($fileName);
    }

    /**
     * The PDF as a string (for mail attachments and background reports).
     *
     * @param  array<string, mixed>  $data
     * @param  array{0: float, 1: float, 2: float, 3: float}|string  $paper  dompdf paper name or [0, 0, width, height] in points
     */
    public function render(string $view, array $data, array|string $paper = 'a4', string $orientation = 'portrait'): string
    {
        return Pdf::loadView($view, $this->withCollegeDefaults($data))
            ->setPaper($paper, $orientation)
            ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->output();
    }

    /** QR code as an SVG data URI (works in dompdf without GD/Imagick). */
    public function qrDataUri(string $text, int $size = 120): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd)))->writeString($text);

        return 'data:image/svg+xml;base64,'.base64_encode($svg);
    }

    /** Data URI for the configured college logo, or null if not set or missing on disk. */
    public function collegeLogoDataUri(): ?string
    {
        $uploadId = $this->settings->int('college.logo_upload_id');

        if ($uploadId <= 0) {
            return null;
        }

        $upload = Upload::query()->find($uploadId);

        if ($upload === null || ! Storage::disk($upload->disk)->exists($upload->path)) {
            return null;
        }

        return $this->uploads->dataUri($upload);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function withCollegeDefaults(array $data): array
    {
        $name = trim((string) $this->settings->get('college.name', config('erp.college.name', config('app.name'))));

        if (! isset($data['college']) || $data['college'] === '') {
            $data['college'] = $name !== '' ? $name : (string) config('app.name');
        }

        if (! array_key_exists('address', $data)) {
            $data['address'] = (string) $this->settings->get('college.address', config('erp.college.address', ''));
        }

        if (! array_key_exists('collegeLogo', $data)) {
            $data['collegeLogo'] = $this->collegeLogoDataUri();
        }

        return $data;
    }
}
