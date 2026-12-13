<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Models\Receipt;
use App\Notifications\Concerns\MailAndDatabase;
use App\Services\Fees\ReceiptService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Payment received, with the PDF receipt attached to the mail (roadmap 9.1 PaymentRecorded). */
final class PaymentReceivedNotification extends Notification implements ShouldQueue
{
    use MailAndDatabase, Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public function __construct(public readonly Receipt $receipt) {}

    public function category(): NotificationCategory
    {
        return NotificationCategory::Fees;
    }

    public function toMail(object $notifiable): MailMessage
    {
        $receipts = app(ReceiptService::class);

        return (new MailMessage)
            ->subject(__('Payment received — :receipt', ['receipt' => $this->receipt->receipt_no]))
            ->line($this->message())
            ->line(__('The receipt is attached.'))
            ->attachData($receipts->content($this->receipt), $receipts->fileName($this->receipt), ['mime' => 'application/pdf']);
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['title' => __('Payment received'), 'message' => $this->message(), 'url' => route('fees.receipt', $this->receipt)];
    }

    private function message(): string
    {
        $this->receipt->loadMissing(['payment.student.user', 'payment.invoice']);
        $payment = $this->receipt->payment;

        return __(':amount received for :name (invoice :invoice). Receipt :receipt.', [
            'amount' => $payment->amount_paise->format(),
            'name' => $payment->student->user->name,
            'invoice' => $payment->invoice->invoice_no,
            'receipt' => $this->receipt->receipt_no,
        ]);
    }
}
