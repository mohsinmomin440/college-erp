<?php

declare(strict_types=1);

namespace App\Notifications\Concerns;

use App\Models\User;

/**
 * In-app (database) always; mail too when the user has an email address.
 * SMS is not wired: no provider is configured (see DECISIONS, Phase 3).
 */
trait MailAndDatabase
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof User && $notifiable->email !== null ? ['mail', 'database'] : ['database'];
    }
}
