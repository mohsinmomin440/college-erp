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
            ->subject('You are invited to '.config('app.name'))
            ->greeting('Hello!')
            ->line('An account has been created for you on '.config('app.name').'.')
            ->line('Your login ID is: **'.$this->loginId.'** (you can also log in with this email address).')
            ->action('Set your password', $this->url)
            ->line('This link expires on '.$this->expiresAt->format((string) config('erp.formats.datetime')).' and can be used only once.')
            ->line('If you did not expect this email, you can ignore it.');
    }
}
