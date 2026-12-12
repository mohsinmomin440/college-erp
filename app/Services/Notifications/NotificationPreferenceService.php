<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Reads and persists per-user email preferences (`users.notification_settings`).
 * In-app notifications are always on; security mails ignore preferences.
 */
final class NotificationPreferenceService
{
    /** @return array<string, bool> */
    public function mailPreferences(User $user): array
    {
        $prefs = [];

        foreach (NotificationCategory::cases() as $category) {
            $prefs[$category->value] = $user->wantsMailFor($category);
        }

        return $prefs;
    }

    /**
     * @param  array<string, bool>  $mail
     */
    public function updateMailPreferences(User $user, array $mail): User
    {
        $clean = [];

        foreach (NotificationCategory::cases() as $category) {
            $clean[$category->value] = array_key_exists($category->value, $mail)
                ? (bool) $mail[$category->value]
                : $category->defaultMailEnabled();
        }

        return DB::transaction(function () use ($user, $clean): User {
            /** @var User $locked */
            $locked = User::query()->whereKey($user->getKey())->lockForUpdate()->firstOrFail();
            $settings = is_array($locked->notification_settings) ? $locked->notification_settings : [];
            $settings['mail'] = $clean;
            $locked->forceFill(['notification_settings' => $settings])->save();

            return $locked;
        });
    }
}
