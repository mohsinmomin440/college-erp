<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Models\Notice;
use App\Notifications\Concerns\MailAndDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Notice posted alert to audience recipients (in-app always; mail off by default per §3.4). */
final class NoticePostedNotification extends Notification implements ShouldQueue
{
    use MailAndDatabase, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly Notice $notice) {}

    public function category(): NotificationCategory
    {
        return NotificationCategory::Notices;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $excerpt = Str::limit(trim(strip_tags($this->notice->bodyHtml())), 240);

        return (new MailMessage)
            ->subject(__('Notice: :title', ['title' => $this->notice->title]))
            ->line($excerpt !== '' ? $excerpt : $this->notice->title)
            ->action(__('Read notice'), route('notices.show', $this->notice));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'notice_id' => $this->notice->id,
            'category' => $this->category()->value,
            'title' => $this->notice->title,
            'message' => Str::limit(trim(strip_tags($this->notice->bodyHtml())), 140),
            'url' => route('notices.show', $this->notice),
        ];
    }
}
