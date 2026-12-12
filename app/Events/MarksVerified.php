<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\MarkSheet;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Dispatched when an HOD verifies a mark sheet. Listener: NotifyMarksVerified. */
final class MarksVerified implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly MarkSheet $sheet) {}
}
