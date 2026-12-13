<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\FeeInstallment;
use App\Support\ApiFormat;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin FeeInstallment */
final class FeeInstallmentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sequence' => $this->sequence,
            'due_date' => ApiFormat::date($this->due_date),
            'principal' => ApiFormat::money($this->amount_paise),
            'fine' => ApiFormat::money($this->fine_paise),
            'paid' => ApiFormat::money($this->paid_paise),
            'fine_paid' => ApiFormat::money($this->fine_paid_paise),
            'outstanding' => ApiFormat::money($this->outstanding()),
            'status' => ApiFormat::enum($this->status),
            'fine_waived_at' => ApiFormat::dateTime($this->fine_waived_at),
        ];
    }
}
