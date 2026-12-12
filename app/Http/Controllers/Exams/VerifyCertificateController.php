<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exams;

use App\Enums\CertificateStatus;
use App\Http\Controllers\Controller;
use App\Models\CertificateRequest;
use App\Support\VerificationToken;
use Illuminate\Contracts\View\View;

/** Public QR target for certificates (§5.2). Invalid or unissued tokens return 404. */
final class VerifyCertificateController extends Controller
{
    public function __invoke(string $token): View
    {
        $ulid = VerificationToken::verify(VerificationToken::PURPOSE_CERTIFICATE, $token);
        abort_if($ulid === null, 404);

        $certificate = CertificateRequest::query()
            ->with(['student.user:id,name', 'student.course:id,code,name'])
            ->where('verification_id', $ulid)
            ->where('status', CertificateStatus::Issued)
            ->first();

        abort_if($certificate === null, 404);

        return view('exams.verify-certificate', [
            'certificate' => $certificate,
            'college' => (string) setting('college.name', config('app.name')),
        ]);
    }
}
