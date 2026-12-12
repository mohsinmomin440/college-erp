<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exams;

use App\Http\Controllers\Controller;
use App\Models\CertificateRequest;
use App\Services\Certificates\CertificateService;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Stream stored frozen certificate PDF to owner student/parent or Admin. */
final class CertificateController extends Controller
{
    public function __invoke(CertificateRequest $certificate, CertificateService $certificates): StreamedResponse
    {
        Gate::authorize('download', $certificate);

        return $certificates->download($certificate);
    }
}
