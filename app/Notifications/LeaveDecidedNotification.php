<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\LeaveStatus;
use App\Enums\NotificationCategory;
use App\Models\LeaveRequest;
use App\Notifications\Concerns\MailAndDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Module 8: the student (and primary parent) hear the leave decision. */
final class LeaveDecidedNotification extends Notification implements ShouldQueue
{
    use MailAndDatabase, Queueable;

    public int $tries = 3;

    public function __construct(public readonly LeaveRequest $leave) {}

    public function category(): NotificationCategory
    {
        return NotificationCategory::Leave;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $approved = $this->leave->status === LeaveStatus::Approved;

        return (new MailMessage)
            ->subject('Leave '.strtolower($this->leave->status->label()))
            ->line($this->summary())
            ->when($this->leave->decision_remarks !== null, fn (MailMessage $m) => $m->line('Remarks: '.$this->leave->decision_remarks))
            ->when($approved, fn (MailMessage $m) => $m->line('Attendance for these days is marked as leave.'))
            ->action('View attendance', route('attendance.student', $this->leave->student_id));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['title' => 'Leave '.strtolower($this->leave->status->label()), 'message' => $this->summary(), 'url' => route('leave.index')];
    }

    private function summary(): string
    {
        $this->leave->loadMissing('student.user:id,name');

        return sprintf('Leave of %s from %s to %s was %s.', $this->leave->student->user->name,
            $this->leave->from_date->format('d-m-Y'), $this->leave->to_date->format('d-m-Y'), strtolower($this->leave->status->label()));
    }
}
