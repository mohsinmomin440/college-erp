<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** certificate_requests.type (roadmap Appendix A). */
enum CertificateType: string
{
    use HasOptions;

    case Bonafide = 'bonafide';
    case Character = 'character';
    case Tc = 'tc';
    case MarksheetCopy = 'marksheet_copy';

    public function label(): string
    {
        return match ($this) {
            self::Bonafide => __('Bonafide Certificate'),
            self::Character => __('Character Certificate'),
            self::Tc => __('Transfer Certificate (TC)'),
            self::MarksheetCopy => __('Marksheet Copy'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Bonafide => 'indigo',
            self::Character => 'emerald',
            self::Tc => 'amber',
            self::MarksheetCopy => 'slate',
        };
    }

    public function prefix(): string
    {
        return match ($this) {
            self::Bonafide => 'BON',
            self::Character => 'CHR',
            self::Tc => 'TC',
            self::MarksheetCopy => 'MSC',
        };
    }
}
