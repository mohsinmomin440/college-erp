<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Models\Student;
use App\Models\Subject;
use App\Notifications\Concerns\MailAndDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Module 7: subject attendance below the minimum (sent at most once per cooldown). */
final class AttendanceShortageNotification extends Notification implements ShouldQueue
{
    use MailAndDatabase, Queueable;

    public int $tries = 3;

    public function __construct(
        public readonly Student $student,
        public readonly Subject $subject,
        public readonly float $percent,
        public readonly float $minimum,
    ) {}

    public function category(): NotificationCategory
    {
        return NotificationCategory::Attendance;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Attendance below '.$this->minimum.'% in '.$this->subject->code)
            ->line($this->message())
            ->line('Students below the minimum may not be allowed to sit the examination.')
            ->action('View attendance', route('attendance.student', $this->student->id));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['title' => 'Attendance shortage', 'message' => $this->message(), 'url' => route('attendance.student', $this->student->id)];
    }

    private function message(): string
    {
        $this->student->loadMissing('user:id,name');

        return sprintf('%s has %s%% attendance in %s %s (minimum %s%%).',
            $this->student->user->name, number_format($this->percent, 2), $this->subject->code, $this->subject->name, $this->minimum);
    }
}
