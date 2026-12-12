<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use InvalidArgumentException;

/**
 * Central notification sender (roadmap §3.4, Phase 6A §3.3):
 * chunks recipients (500), skips inactive users, and respects category preferences
 * (applied via MailAndDatabase::via() using the notification's category()).
 */
final class NotificationDispatcher
{
    public const CHUNK_SIZE = 500;

    /**
     * @param  iterable<int, User>|Builder<User>  $users
     */
    public function send(iterable|Builder $users, Notification $notification, string $category): void
    {
        if (NotificationCategory::tryFrom($category) === null) {
            throw new InvalidArgumentException("Unknown notification category [{$category}].");
        }

        if ($users instanceof Builder) {
            (clone $users)
                ->where('status', UserStatus::Active->value)
                ->chunkById(self::CHUNK_SIZE, function (Collection $chunk) use ($notification): void {
                    if ($chunk->isNotEmpty()) {
                        NotificationFacade::send($chunk, $notification);
                    }
                });

            return;
        }

        $buffer = [];

        foreach ($users as $user) {
            if ($user->status !== UserStatus::Active) {
                continue;
            }

            $buffer[] = $user;

            if (count($buffer) >= self::CHUNK_SIZE) {
                NotificationFacade::send($buffer, $notification);
                $buffer = [];
            }
        }

        if ($buffer !== []) {
            NotificationFacade::send($buffer, $notification);
        }
    }
}
