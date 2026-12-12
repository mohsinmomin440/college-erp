<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Models\FeeInstallment;
use App\Notifications\Concerns\MailAndDatabase;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Fee due reminder: a few days before, and on, the due date (Module 13). */
final class FeeDueReminderNotification extends Notification implements ShouldQueue
{
    use MailAndDatabase, Queueable;

    public int $tries = 3;

    public function __construct(public readonly FeeInstallment $installment) {}

    public function category(): NotificationCategory
    {
        return NotificationCategory::Fees;
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Fee due on '.$this->installment->due_date->format('d-m-Y'))
            ->line($this->message())
            ->line('A late fine applies after the grace period.')
            ->action('View and pay', route('fees.student', $this->installment->invoice->student_id));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['title' => 'Fee due', 'message' => $this->message(), 'url' => route('fees.student', $this->installment->invoice->student_id)];
    }

    private function message(): string
    {
        $invoice = $this->installment->invoice;

        return sprintf('Installment %d of invoice %s (%s) is due on %s: %s to pay.', $this->installment->sequence, $invoice->invoice_no,
            $invoice->student->user->name, $this->installment->due_date->format('d-m-Y'), $this->installment->outstanding()->format());
    }
}
