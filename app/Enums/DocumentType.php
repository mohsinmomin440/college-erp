<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** admission_documents.type. */
enum DocumentType: string
{
    use HasOptions;

    case Photo = 'photo';
    case Marksheet = 'marksheet';
    case LeavingCertificate = 'leaving_certificate';
    case IdProof = 'id_proof';
    case CategoryCertificate = 'category_certificate';

    public function label(): string
    {
        return match ($this) {
            self::Photo => __('Passport photo'),
            self::Marksheet => __('Previous marksheet'),
            self::LeavingCertificate => __('Leaving certificate'),
            self::IdProof => __('ID proof (Aadhaar etc.)'),
            self::CategoryCertificate => __('Category certificate'),
        };
    }

    /** Required on the public form. */
    public function isRequired(): bool
    {
        return $this === self::Photo || $this === self::Marksheet;
    }

    /** @return list<string> allowed file extensions */
    public function extensions(): array
    {
        return $this === self::Photo ? ['jpg', 'jpeg', 'png'] : ['pdf', 'jpg', 'jpeg', 'png'];
    }
}
