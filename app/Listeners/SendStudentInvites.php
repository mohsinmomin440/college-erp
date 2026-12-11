<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\UserStatus;
use App\Events\StudentAdmitted;
use App\Models\User;
use App\Services\Accounts\InviteService;

/**
 * Welcome = set-password invite (signed, 48h, single use) for the new student
 * and any new parent account. Accounts without an email get no mail; the Admin
 * adds an email and resends from the student profile.
 */
final class SendStudentInvites
{
    public function __construct(private readonly InviteService $invites) {}

    public function handle(StudentAdmitted $event): void
    {
        $ids = [$event->student->user_id, ...$event->newParentUserIds];

        User::query()->whereIn('id', $ids)
            ->where('status', UserStatus::Invited)
            ->whereNotNull('email')
            ->each(fn (User $user) => $this->invites->send($user));
    }
}
