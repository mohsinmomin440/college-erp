<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Notifications\Notification;

/**
 * In-app notification emitted when a queued large (>2000 row) export finishes (Phase 6D §6.2).
 */
final class ReportReadyNotification extends Notification
{
    public function __construct(
        public readonly string $reportTitle,
        public readonly string $format,
        public readonly int $uploadId,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'category' => 'reports',
            'title' => __('Report ready: :title', ['title' => $this->reportTitle]),
            'message' => __(':format export has finished generating and is ready to download.', ['format' => strtoupper($this->format)]),
            'url' => route('reports.exports.download', $this->uploadId),
        ];
    }
}
