<?php

declare(strict_types=1);

namespace App\Services\Core;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

/**
 * One place for PDF output (roadmap 3.4): ID cards now; hall tickets,
 * receipts, marksheets and certificates reuse it. Views live in resources/views/pdf.
 * Remote resources are off in dompdf; images are passed as data URIs.
 */
final class PdfService
{
    /**
     * @param  array<string, mixed>  $data
     * @param  array{0: float, 1: float, 2: float, 3: float}|string  $paper  dompdf paper name or [0, 0, width, height] in points
     */
    public function inline(string $view, array $data, string $fileName, array|string $paper = 'a4', string $orientation = 'portrait'): Response
    {
        return Pdf::loadView($view, $data)
            ->setPaper($paper, $orientation)
            ->setOption(['isRemoteEnabled' => false, 'defaultFont' => 'DejaVu Sans'])
            ->stream($fileName);
    }

    /**
     * The PDF as a string (for mail attachments).
     *
     * @param  array<string, mixed>  $data
     */
    public function render(string $view, array $data, string $paper = 'a4', string $orientation = 'portrait'): string
    {
        return Pdf::loadView($view, $data)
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
}
