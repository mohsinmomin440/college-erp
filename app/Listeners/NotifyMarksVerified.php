<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Events\MarksVerified;
use App\Models\User;
use App\Notifications\MarksVerifiedNotification;
use Illuminate\Support\Facades\Notification;

/** MarksVerified → in-app notification to active Admins. */
final class NotifyMarksVerified
{
    public function handle(MarksVerified $event): void
    {
        $admins = User::role([RoleName::Admin->value, RoleName::SuperAdmin->value])
            ->where('status', UserStatus::Active)
            ->get();

        if ($admins->isNotEmpty()) {
            Notification::send($admins, new MarksVerifiedNotification($event->sheet));
        }
    }
}
