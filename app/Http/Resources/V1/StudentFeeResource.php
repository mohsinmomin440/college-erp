<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\StudentFee;
use App\Support\ApiFormat;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin StudentFee */
final class StudentFeeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'invoice_no' => $this->invoice_no,
            'academic_year' => $this->whenLoaded('academicYear', fn (): array => [
                'id' => $this->academicYear->id,
                'name' => $this->academicYear->name,
            ]),
            'structure_name' => $this->whenLoaded('structure', fn (): string => $this->structure->name),
            'gross' => ApiFormat::money($this->gross_paise),
            'concession' => ApiFormat::money($this->concession_paise),
            'net' => ApiFormat::money($this->net_paise),
            'paid' => ApiFormat::money($this->paid_paise),
            'fine_due' => $this->whenLoaded('installments', fn (): ?array => ApiFormat::money($this->fineDue())),
            'outstanding' => $this->whenLoaded('installments', fn (): ?array => ApiFormat::money($this->outstanding())),
            'status' => ApiFormat::enum($this->status),
            'installments' => $this->whenLoaded(
                'installments',
                fn (): array => FeeInstallmentResource::collection($this->installments)->resolve($request),
            ),
        ];
    }
}
