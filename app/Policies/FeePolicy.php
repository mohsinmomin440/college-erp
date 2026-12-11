<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Payment;
use App\Models\Receipt;
use App\Models\Student;
use App\Models\StudentFee;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Fees (roadmap 5.2): setup is fees.structure.manage (view: fees.structure.view);
 * a student's fees are visible to fees.view holders who can see the student
 * (Admin/Accountant all, student own, parent children). Used for FeeHead,
 * FeeStructure, StudentFee and Receipt.
 */
final class FeePolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->canAny(['fees.structure.view', 'fees.structure.manage']);
    }

    public function view(User $actor, Model $record): bool
    {
        return match (true) {
            $record instanceof StudentFee => $this->viewStudent($actor, $record->student),
            $record instanceof Receipt => $this->viewStudent($actor, $record->payment->student),
            $record instanceof Payment => $this->viewStudent($actor, $record->student),
            default => $this->viewAny($actor),
        };
    }

    public function create(User $actor): bool
    {
        return $actor->can('fees.structure.manage');
    }

    public function update(User $actor, Model $record): bool
    {
        return $actor->can('fees.structure.manage');
    }

    public function delete(User $actor, Model $record): bool
    {
        return $actor->can('fees.structure.manage');
    }

    /** A student's ledger, invoices and receipts. */
    public function viewStudent(User $actor, Student $student): bool
    {
        return $actor->can('fees.view') && Student::query()->visibleTo($actor)->whereKey($student->getKey())->exists();
    }

    /** Pay online for this student: the student, or their parent. */
    public function pay(User $actor, Student $student): bool
    {
        return $actor->can('fees.pay') && $this->viewStudent($actor, $student);
    }
}
