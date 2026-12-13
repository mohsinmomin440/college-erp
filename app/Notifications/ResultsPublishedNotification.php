<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Models\Result;
use App\Notifications\Concerns\MailAndDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Published result alert to student and primary parent (in-app + mail if email exists). */
final class ResultsPublishedNotification extends Notification implements ShouldQueue
{
    use MailAndDatabase, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly Result $result) {}

    public function category(): NotificationCategory
    {
        return NotificationCategory::Exams;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Exam results published — :exam', ['exam' => $this->examName()]))
            ->line($this->message())
            ->action(__('View result'), route('results.me'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => __('Results published'),
            'message' => $this->message(),
            'url' => route('results.me'),
        ];
    }

    private function examName(): string
    {
        $this->result->loadMissing('exam:id,name');

        return $this->result->exam->name;
    }

    private function message(): string
    {
        $this->result->loadMissing(['student.user:id,name', 'exam:id,name', 'semester:id,name']);

        return __(':exam results for :name (:semester) are published: :status (SGPA: :sgpa).', [
            'exam' => $this->result->exam->name,
            'name' => $this->result->student->user->name,
            'semester' => $this->result->semester->name,
            'status' => $this->result->result_status->label(),
            'sgpa' => $this->result->sgpa ?? '—',
        ]);
    }
}
