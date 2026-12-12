<?php

declare(strict_types=1);

namespace App\Livewire\Leave;

use App\Enums\LeaveStatus;
use App\Enums\RoleName;
use App\Exceptions\Domain\DomainException;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Policies\TimetablePolicy;
use App\Services\Attendance\LeaveService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Faculty / HOD (own department) and Admin decide student leave (Module 8). */
final class LeaveApprovals extends Component
{
    use WithPagination;

    #[Url]
    public string $status = 'pending';

    /** @var array<int|string, string> leave id => remarks */
    public array $remarks = [];

    public function mount(): void
    {
        abort_unless($this->actor()->can('leave.approve'), 403);
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function approve(int $leaveId, LeaveService $leave): void
    {
        $this->decide($leaveId, true, $leave);
    }

    public function reject(int $leaveId, LeaveService $leave): void
    {
        $this->decide($leaveId, false, $leave);
    }

    private function decide(int $leaveId, bool $approve, LeaveService $leave): void
    {
        abort_unless($this->actor()->can('leave.approve'), 403);
        $request = $this->query()->findOrFail($leaveId);

        try {
            $leave->decide($request, $approve, $this->actor(), $this->remarks[$leaveId] ?? null);
            Toast::success($approve ? 'Leave approved; absences in these days now count as leave.' : 'Leave rejected.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    /** @return Builder<LeaveRequest> requests of students in the approver's department (Admin: all) */
    private function query(): Builder
    {
        $actor = $this->actor();
        $query = LeaveRequest::query();

        if ($actor->hasAnyRole([RoleName::SuperAdmin->value, RoleName::Admin->value])) {
            return $query;
        }

        $departments = array_values(array_filter([...TimetablePolicy::hodDepartmentIds($actor), $actor->faculty()->value('department_id')]));

        return $query->whereHas('student.course', fn (Builder $q) => $q->whereIn('department_id', $departments));
    }

    public function render(): View
    {
        return view('livewire.leave.approvals', [
            'requests' => $this->query()
                ->with(['student.user:id,name', 'student.division.course:id,code', 'student.division.semester:id,number', 'decider:id,name', 'attachment'])
                ->when(LeaveStatus::tryFrom($this->status) !== null, fn (Builder $q) => $q->where('status', $this->status))
                ->orderBy($this->status === 'pending' ? 'from_date' : 'decided_at', $this->status === 'pending' ? 'asc' : 'desc')
                ->paginate(20),
            'statuses' => LeaveStatus::options(),
        ])->title('Leave approvals');
    }
}
