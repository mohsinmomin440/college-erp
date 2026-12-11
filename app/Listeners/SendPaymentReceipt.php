<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\PaymentRecorded;
use App\Models\Student;
use App\Notifications\PaymentReceivedNotification;

/** PaymentRecorded → receipt by mail (PDF attached) and in-app, to the student and primary parent. */
final class SendPaymentReceipt
{
    public function handle(PaymentRecorded $event): void
    {
        $receipt = $event->payment->receipt()->first();

        if ($receipt === null) {
            return;
        }

        $student = Student::query()->with(['user', 'guardians' => fn ($q) => $q->wherePivot('is_primary', true)->with('user')])->findOrFail($event->payment->student_id);
        $notification = new PaymentReceivedNotification($receipt);

        $student->user->notify($notification);
        $student->guardians->first()?->user?->notify($notification);
    }
}
