<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** leave_requests.type (roadmap 6.5). */
enum LeaveType: string
{
    use HasOptions;

    case Medical = 'medical';
    case Personal = 'personal';
    case Event = 'event';
    case Other = 'other';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
