<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Receipt;
use App\Services\Fees\ReceiptService;
use App\Support\ApiFormat;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Receipt */
final class ReceiptResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'receipt_no' => $this->receipt_no,
            'type' => ApiFormat::enum($this->type),
            'amount' => ApiFormat::money($this->amount_paise),
            'issued_at' => ApiFormat::dateTime($this->issued_at),
            'verify_url' => app(ReceiptService::class)->verifyUrl($this->resource),
            'payment' => $this->whenLoaded('payment', fn (): array => [
                'id' => $this->payment->id,
                'mode' => ApiFormat::enum($this->payment->mode),
                'status' => ApiFormat::enum($this->payment->status),
                'reference_no' => $this->payment->reference_no,
                'instrument_no' => $this->payment->instrument_no,
                'paid_at' => ApiFormat::dateTime($this->payment->paid_at),
                'invoice_no' => $this->payment->relationLoaded('invoice') ? $this->payment->invoice->invoice_no : null,
            ]),
            'refund' => $this->whenLoaded('refund', fn (): ?array => $this->refund !== null ? [
                'id' => $this->refund->id,
                'amount' => ApiFormat::money($this->refund->amount_paise),
                'reason' => $this->refund->reason,
                'status' => ApiFormat::enum($this->refund->status),
            ] : null),
        ];
    }
}
