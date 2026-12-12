<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Enums\NotificationCategory;
use App\Models\User;

/**
 * In-app (database) always; mail too when the user has an email address
 * and has not turned off mail for this notification category.
 * SMS is not wired: no provider is configured (see DECISIONS, Phase 3).
 */
trait MailAndDatabase
{
    abstract public function category(): NotificationCategory;

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User || $notifiable->email === null || $notifiable->email === '') {
            return ['database'];
        }

        if (! $notifiable->wantsMailFor($this->category())) {
            return ['database'];
        }

        return ['mail', 'database'];
    }
}
