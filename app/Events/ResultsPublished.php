<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Exam;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Dispatched after results are published (§4.5). Listener: SendResultsPublishedNotifications. */
final class ResultsPublished implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Exam $exam) {}
}
