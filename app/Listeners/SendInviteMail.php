<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\StaffInvited;
use App\Services\Accounts\InviteService;

final class SendInviteMail
{
    public function __construct(private readonly InviteService $invites) {}

    public function handle(StaffInvited $event): void
    {
        $this->invites->send($event->user);
    }
}
