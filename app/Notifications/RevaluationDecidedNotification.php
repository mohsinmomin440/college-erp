<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Models\RevaluationRequest;
use App\Notifications\Concerns\MailAndDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Notifies the student once a revaluation request is rejected or completed. */
final class RevaluationDecidedNotification extends Notification implements ShouldQueue
{
    use MailAndDatabase, Queueable;

    public int $tries = 3;

    public function __construct(public readonly RevaluationRequest $revaluation) {}

    public function category(): NotificationCategory
    {
        return NotificationCategory::Exams;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $this->revaluation->loadMissing(['subject:id,code,name', 'exam:id,name']);

        return (new MailMessage)
            ->subject(__('Revaluation :status — :code', ['status' => $this->revaluation->status->label(), 'code' => $this->revaluation->subject->code]))
            ->line($this->message())
            ->when($this->revaluation->remarks !== null, fn (MailMessage $m) => $m->line(__('Remarks: :remarks', ['remarks' => $this->revaluation->remarks])))
            ->action(__('View results'), route('results.me'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => __('Revaluation :status', ['status' => $this->revaluation->status->label()]),
            'message' => $this->message(),
            'url' => route('results.me'),
        ];
    }

    private function message(): string
    {
        $this->revaluation->loadMissing(['subject:id,code,name', 'exam:id,name']);

        return __('Your revaluation request for :subject (:exam): :status.', [
            'subject' => $this->revaluation->subject->label(),
            'exam' => $this->revaluation->exam->name,
            'status' => $this->revaluation->status->label(),
        ]);
    }
}
