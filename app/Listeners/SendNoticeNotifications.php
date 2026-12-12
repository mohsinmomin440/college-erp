<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\NotificationCategory;
use App\Events\NoticePosted;
use App\Notifications\NoticePostedNotification;
use App\Services\Notices\NoticeAudience;
use App\Services\Notifications\NotificationDispatcher;

final class SendNoticeNotifications
{
    public function __construct(private readonly NotificationDispatcher $dispatcher) {}

    public function handle(NoticePosted $event): void
    {
        $notice = $event->notice;

        if ($notice->trashed() || $notice->isExpired() || ! $notice->isPublished()) {
            return;
        }

        $this->dispatcher->send(
            NoticeAudience::users($notice),
            new NoticePostedNotification($notice),
            NotificationCategory::Notices->value,
        );
    }
}
