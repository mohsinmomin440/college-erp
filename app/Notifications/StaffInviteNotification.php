<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * Invite email with a signed, expiring set-password link. Never contains a password.
 */
final class StaffInviteNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(
        public readonly string $url,
        public readonly Carbon $expiresAt,
        public readonly string $loginId,
    ) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('You are invited to :app', ['app' => config('app.name')]))
            ->greeting(__('Hello!'))
            ->line(__('An account has been created for you on :app.', ['app' => config('app.name')]))
            ->line(__('Your login ID is: **:id** (you can also log in with this email address).', ['id' => $this->loginId]))
            ->action(__('Set your password'), $this->url)
            ->line(__('This link expires on :date and can be used only once.', ['date' => $this->expiresAt->translatedFormat((string) config('erp.formats.datetime'))]))
            ->line(__('If you did not expect this email, you can ignore it.'));
    }
}
