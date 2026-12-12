<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\ResultStatus;
use App\Events\ResultsPublished;
use App\Models\Result;
use App\Notifications\ResultsPublishedNotification;

/** ResultsPublished → notify each non-withheld student + primary parent, chunked. */
final class SendResultsPublishedNotifications
{
    public function handle(ResultsPublished $event): void
    {
        Result::query()
            ->where('exam_id', $event->exam->id)
            ->whereNotNull('published_at')
            ->where('result_status', '!=', ResultStatus::Withheld->value)
            ->with([
                'student.user',
                'student.guardians' => fn ($q) => $q->wherePivot('is_primary', true)->with('user'),
                'exam:id,name',
                'semester:id,name',
            ])
            ->orderBy('id')
            ->chunkById(100, function ($results): void {
                foreach ($results as $result) {
                    $notification = new ResultsPublishedNotification($result);
                    $result->student->user->notify($notification);
                    $result->student->guardians->first()?->user?->notify($notification);
                }
            });
    }
}
