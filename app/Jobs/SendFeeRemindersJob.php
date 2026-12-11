<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\FeeStatus;
use App\Models\FeeInstallment;
use App\Notifications\FeeDueReminderNotification;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * Daily 08:00 (roadmap 9.3): remind the student and primary parent of an
 * installment due in fees.reminder_days_before days, and on the due date.
 * Each installment is reminded at most once per day.
 */
final class SendFeeRemindersJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        $dates = [today()->toDateString(), today()->addDays((int) setting('fees.reminder_days_before', 3))->toDateString()];

        FeeInstallment::query()
            ->with(['invoice.student.user', 'invoice.student.guardians' => fn ($q) => $q->wherePivot('is_primary', true)->with('user')])
            ->whereIn('due_date', $dates)->whereIn('status', [FeeStatus::Pending, FeeStatus::Partial])
            ->whereHas('invoice', fn ($q) => $q->where('status', '!=', FeeStatus::Cancelled))
            ->chunkById(200, function ($installments): void {
                foreach ($installments as $installment) {
                    if (! Cache::add('fee-reminder:'.$installment->id.':'.today()->toDateString(), true, now()->addDays(2))) {
                        continue;
                    }

                    $student = $installment->invoice->student;
                    $notification = new FeeDueReminderNotification($installment);
                    $student->user->notify($notification);
                    $student->guardians->first()?->user?->notify($notification);
                }
            });
    }
}
