<?php

declare(strict_types=1);

namespace App\Livewire\Leave;

use App\Enums\LeaveType;
use App\Exceptions\Domain\DomainException;
use App\Models\LeaveRequest;
use App\Models\Student;
use App\Models\User;
use App\Services\Attendance\LeaveService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Livewire\Component;
use Livewire\WithFileUploads;

/** Student: apply for leave, see decisions, cancel (Module 8). */
final class MyLeave extends Component
{
    use WithFileUploads;

    public string $from_date = '';

    public string $to_date = '';

    public string $type = '';

    public string $reason = '';

    /** @var UploadedFile|null */
    public $attachment = null;

    public function mount(): void
    {
        abort_unless($this->actor()->can('leave.apply') && $this->student() !== null, 403);
    }

    public function apply(LeaveService $leave): void
    {
        abort_unless($this->actor()->can('leave.apply'), 403);
        $student = $this->student() ?? abort(403);
        $validated = $this->validate([
            'from_date' => ['required', 'date'],
            'to_date' => ['required', 'date', 'after_or_equal:from_date'],
            'type' => ['required', Rule::enum(LeaveType::class)],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
            'attachment' => ['nullable', 'file', 'max:2048', 'mimes:pdf,jpg,jpeg,png'],
        ], [], ['from_date' => 'from', 'to_date' => 'to', 'attachment' => 'certificate']);

        try {
            $leave->apply($student, Carbon::parse($validated['from_date']), Carbon::parse($validated['to_date']),
                LeaveType::from($validated['type']), $validated['reason'], $this->attachment instanceof UploadedFile ? $this->attachment : null);
        } catch (DomainException $e) {
            $this->addError('form', $e->getMessage());

            return;
        }

        $this->reset('from_date', 'to_date', 'type', 'reason', 'attachment');
        Toast::success(__('Leave applied. You will be notified of the decision.'), $this);
    }

    public function cancel(int $leaveId, LeaveService $leave): void
    {
        abort_unless($this->actor()->can('leave.apply'), 403);
        $request = LeaveRequest::query()->where('student_id', $this->student()?->id)->findOrFail($leaveId);

        try {
            $leave->cancel($request);
            Toast::success(__('Leave cancelled.'), $this);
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

    private function student(): ?Student
    {
        return $this->actor()->student()->first();
    }

    public function render(): View
    {
        return view('livewire.leave.mine', [
            'requests' => LeaveRequest::query()->with('decider:id,name')->where('student_id', $this->student()?->id)->latest('from_date')->get(),
            'types' => LeaveType::options(),
            'backdate' => (int) setting('leave.backdate_days', 7),
        ])->title(__('My leave'));
    }
}
