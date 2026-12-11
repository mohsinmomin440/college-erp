<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\LeaveDecided;
use App\Notifications\LeaveDecidedNotification;

/** The student and their primary parent are told about the decision. */
final class NotifyLeaveDecision
{
    public function handle(LeaveDecided $event): void
    {
        $student = $event->leave->student()->with(['user', 'guardians' => fn ($q) => $q->wherePivot('is_primary', true)->with('user')])->firstOrFail();
        $notification = new LeaveDecidedNotification($event->leave);

        $student->user->notify($notification);
        $student->guardians->first()?->user?->notify($notification);
    }
}
