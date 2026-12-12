<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\CertificateRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Dispatched when a certificate is issued (§5.2). Listener: SendCertificateIssued. */
final class CertificateIssued implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly CertificateRequest $certificate) {}
}
