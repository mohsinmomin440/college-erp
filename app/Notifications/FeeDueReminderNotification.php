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
            ->subject(__('Fee due on :date', ['date' => $this->installment->due_date->translatedFormat('d-m-Y')]))
            ->line($this->message())
            ->line(__('A late fine applies after the grace period.'))
            ->action(__('View and pay'), route('fees.student', $this->installment->invoice->student_id));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['title' => __('Fee due'), 'message' => $this->message(), 'url' => route('fees.student', $this->installment->invoice->student_id)];
    }

    private function message(): string
    {
        $this->installment->loadMissing('invoice.student.user');
        $invoice = $this->installment->invoice;

        return __('Installment :seq of invoice :invoice (:name) is due on :date: :amount to pay.', [
            'seq' => $this->installment->sequence,
            'invoice' => $invoice->invoice_no,
            'name' => $invoice->student->user->name,
            'date' => $this->installment->due_date->translatedFormat('d-m-Y'),
            'amount' => $this->installment->outstanding()->format(),
        ]);
    }
}
