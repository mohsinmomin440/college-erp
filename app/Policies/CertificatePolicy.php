<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\CertificateStatus;
use App\Models\CertificateRequest;
use App\Models\Student;
use App\Models\User;

/**
 * Certificates (Phase 5C §5.2):
 * - request: student (self) or linked parent (certificates.request)
 * - decide / issue / reissue: Admin (certificates.approve)
 * - download: owner student/parent or Admin, only when Issued with a stored PDF
 */
final class CertificatePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['certificates.approve', 'certificates.request']);
    }

    public function view(User $actor, CertificateRequest $request): bool
    {
        return $this->viewAny($actor)
            && CertificateRequest::query()->visibleTo($actor)->whereKey($request->getKey())->exists();
    }

    public function requestFor(User $actor, Student $student): bool
    {
        if (! $actor->can('certificates.request')) {
            return false;
        }

        if ($student->user_id === $actor->id) {
            return true;
        }

        return $student->guardians()->where('guardians.user_id', $actor->id)->exists();
    }

    public function decide(User $actor, CertificateRequest $request): bool
    {
        return $actor->can('certificates.approve');
    }

    public function download(User $actor, CertificateRequest $request): bool
    {
        if ($request->status !== CertificateStatus::Issued || $request->pdf_upload_id === null) {
            return false;
        }

        if ($actor->can('certificates.approve')) {
            return true;
        }

        return $this->view($actor, $request);
    }
}
