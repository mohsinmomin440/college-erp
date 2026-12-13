<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Models\CertificateRequest;
use App\Notifications\Concerns\MailAndDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Certificate issued alert (in-app + mail when email exists). */
final class CertificateIssuedNotification extends Notification implements ShouldQueue
{
    use MailAndDatabase, Queueable;

    public int $tries = 3;

    public function __construct(public readonly CertificateRequest $certificate) {}

    public function category(): NotificationCategory
    {
        return NotificationCategory::Certificates;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__(':type issued — :no', ['type' => $this->certificate->type->label(), 'no' => $this->certificate->certificate_no]))
            ->line($this->message())
            ->action(__('Download certificate'), route('certificates.index'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => __(':type issued', ['type' => $this->certificate->type->label()]),
            'message' => $this->message(),
            'url' => route('certificates.index'),
        ];
    }

    private function message(): string
    {
        $this->certificate->loadMissing('student.user:id,name');

        return __(':type (:no) has been issued for :name.', [
            'type' => $this->certificate->type->label(),
            'no' => $this->certificate->certificate_no,
            'name' => $this->certificate->student->user->name,
        ]);
    }
}
