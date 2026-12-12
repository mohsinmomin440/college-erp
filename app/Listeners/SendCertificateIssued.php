<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\CertificateIssued;
use App\Notifications\CertificateIssuedNotification;

/** CertificateIssued → notify student and, if requested by a parent, that parent. */
final class SendCertificateIssued
{
    public function handle(CertificateIssued $event): void
    {
        $cert = $event->certificate->loadMissing(['student.user', 'student.guardians', 'requester']);
        $notification = new CertificateIssuedNotification($cert);

        $cert->student->user->notify($notification);

        if ($cert->requester !== null && $cert->requester->id !== $cert->student->user_id) {
            $isLinkedParent = $cert->student->guardians->contains('user_id', $cert->requester->id);

            if ($isLinkedParent) {
                $cert->requester->notify($notification);
            }
        }
    }
}
