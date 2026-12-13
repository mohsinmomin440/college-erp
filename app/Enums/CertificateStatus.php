<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** certificate_requests.status (roadmap 6.8). */
enum CertificateStatus: string
{
    use HasOptions;

    case Requested = 'requested';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Issued = 'issued';

    public function label(): string
    {
        return match ($this) {
            self::Requested => __('Requested'),
            self::Approved => __('Approved'),
            self::Rejected => __('Rejected'),
            self::Issued => __('Issued'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Requested => 'amber',
            self::Approved => 'indigo',
            self::Rejected => 'rose',
            self::Issued => 'emerald',
        };
    }

    public function isOpen(): bool
    {
        return $this === self::Requested || $this === self::Approved;
    }
}
