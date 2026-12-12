<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Models\MarkSheet;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** In-app notification to Admins when an HOD verifies a mark sheet (§4.1). */
final class MarksVerifiedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly MarkSheet $sheet) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        $this->sheet->loadMissing(['exam:id,name', 'subject:id,code', 'division:id,name']);

        return [
            'title' => 'Mark sheet verified',
            'message' => sprintf(
                '%s (%s) marks for %s were verified.',
                $this->sheet->subject->code,
                $this->sheet->division->name,
                $this->sheet->exam->name,
            ),
            'url' => route('exams.show', ['exam' => $this->sheet->exam_id, 'tab' => 'mark-sheets']),
        ];
    }
}
