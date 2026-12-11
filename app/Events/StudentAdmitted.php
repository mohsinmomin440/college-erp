<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Student;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A student account was provisioned (admission approval, manual create or
 * import). Fired only after the transaction commits. Listeners: invites now;
 * the fee invoice (roadmap 5.3-C "generate fee invoice") joins in Phase 4.
 */
final class StudentAdmitted implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /**
     * @param  list<int>  $newParentUserIds  parent accounts created for this student
     */
    public function __construct(
        public readonly Student $student,
        public readonly array $newParentUserIds = [],
    ) {}
}
