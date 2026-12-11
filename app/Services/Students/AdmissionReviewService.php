<?php

declare(strict_types=1);

namespace App\Services\Students;

use App\Enums\AdmissionStatus;
use App\Enums\DocumentStatus;
use App\Exceptions\Domain\AdmissionException;
use App\Models\Admission;
use App\Models\AdmissionDocument;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Review steps before approval (Module 5): verify or reject each document,
 * and move the application to under review / documents pending / waitlisted /
 * rejected. Approved and rejected applications are final.
 */
final class AdmissionReviewService
{
    /**
     * @throws AdmissionException
     */
    public function moveTo(Admission $admission, AdmissionStatus $status, User $actor, ?string $remarks = null): Admission
    {
        return DB::transaction(function () use ($admission, $status, $actor, $remarks): Admission {
            /** @var Admission $admission */
            $admission = Admission::query()->whereKey($admission->getKey())->lockForUpdate()->firstOrFail();

            if (! $admission->status->canMoveTo($status)) {
                throw new AdmissionException(sprintf('A %s application cannot be moved to %s.', strtolower($admission->status->label()), strtolower($status->label())));
            }

            if ($status === AdmissionStatus::Rejected && trim((string) $remarks) === '') {
                throw new AdmissionException('Give a reason when rejecting an application.');
            }

            $admission->forceFill([
                'status' => $status,
                'remarks' => $remarks ?? $admission->remarks,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ])->save();

            return $admission;
        });
    }

    /**
     * @throws AdmissionException
     */
    public function setDocumentStatus(AdmissionDocument $document, DocumentStatus $status, User $actor, ?string $remarks = null): AdmissionDocument
    {
        return DB::transaction(function () use ($document, $status, $actor, $remarks): AdmissionDocument {
            $admission = Admission::query()->whereKey($document->admission_id)->lockForUpdate()->firstOrFail();

            if ($admission->status->isFinal()) {
                throw new AdmissionException('The application is already '.strtolower($admission->status->label()).'.');
            }

            if ($status === DocumentStatus::Rejected && trim((string) $remarks) === '') {
                throw new AdmissionException('Give a reason when rejecting a document.');
            }

            $document->forceFill([
                'status' => $status,
                'remarks' => $status === DocumentStatus::Verified ? null : $remarks,
                'verified_by' => $status === DocumentStatus::Pending ? null : $actor->id,
                'verified_at' => $status === DocumentStatus::Pending ? null : now(),
            ])->save();

            // A submitted application is being reviewed once a document has been looked at.
            if ($admission->status === AdmissionStatus::Submitted) {
                $admission->forceFill(['status' => AdmissionStatus::UnderReview, 'reviewed_by' => $actor->id, 'reviewed_at' => now()])->save();
            }

            return $document;
        });
    }
}
