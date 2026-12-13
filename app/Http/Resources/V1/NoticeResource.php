<?php

declare(strict_types=1);

namespace App\Http\Resources\V1;

use App\Models\Notice;
use App\Support\ApiFormat;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Notice */
final class NoticeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'title' => $this->title,
            'body' => $this->body,
            'body_html' => $this->bodyHtml(),
            'audience_type' => ApiFormat::enum($this->audience_type),
            'is_pinned' => $this->is_pinned,
            'publish_at' => ApiFormat::dateTime($this->publish_at),
            'expires_at' => ApiFormat::dateTime($this->expires_at),
            'created_by' => $this->whenLoaded('creator', fn (): array => [
                'id' => $this->creator->id,
                'name' => $this->creator->name,
            ]),
            'attachment' => $this->whenLoaded('attachment', fn (): ?array => $this->attachment !== null ? [
                'id' => $this->attachment->id,
                'name' => $this->attachment->original_name,
                'mime' => $this->attachment->mime,
                'size' => $this->attachment->size,
            ] : null),
            'is_read' => $this->whenLoaded('reads', fn (): bool => $this->reads->isNotEmpty()),
            'read_at' => $this->whenLoaded('reads', fn (): ?string => ApiFormat::dateTime($this->reads->first()?->read_at)),
        ];
    }
}
