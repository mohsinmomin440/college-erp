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
            ->subject($this->title())
            ->line($this->summary())
            ->when($this->leave->decision_remarks !== null, fn (MailMessage $m) => $m->line(__('Remarks: :remarks', ['remarks' => $this->leave->decision_remarks])))
            ->when($approved, fn (MailMessage $m) => $m->line(__('Attendance for these days is marked as leave.')))
            ->action(__('View attendance'), route('attendance.student', $this->leave->student_id));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['title' => $this->title(), 'message' => $this->summary(), 'url' => route('leave.index')];
    }

    private function title(): string
    {
        return match ($this->leave->status) {
            LeaveStatus::Approved => __('Leave approved'),
            LeaveStatus::Rejected => __('Leave rejected'),
            default => __('Leave :status', ['status' => $this->leave->status->label()]),
        };
    }

    private function summary(): string
    {
        $this->leave->loadMissing('student.user:id,name');

        return __('Leave of :name from :from to :to: :status.', [
            'name' => $this->leave->student->user->name,
            'from' => $this->leave->from_date->translatedFormat('d-m-Y'),
            'to' => $this->leave->to_date->translatedFormat('d-m-Y'),
            'status' => $this->leave->status->label(),
        ]);
    }
}
