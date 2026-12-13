<?php

declare(strict_types=1);

namespace App\Livewire\Attendance;

use App\Models\AttendanceRecord;
use App\Models\Student;
use App\Services\Attendance\AttendanceReportService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/** A student's attendance: overall and subject-wise %, recent lectures (student, parent, staff). */
final class StudentAttendance extends Component
{
    #[Locked]
    public int $studentId;

    #[Url]
    public string $from = '';

    #[Url]
    public string $to = '';

    public function mount(Student $student): void
    {
        $this->authorize('view', $student);
        abort_unless(auth()->user()?->canAny(['attendance.view', 'attendance.mark', 'attendance.override']), 403);
        $this->studentId = $student->id;
    }

    private function date(string $value): ?Carbon
    {
        try {
            return $value === '' ? null : Carbon::parse($value)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    public function render(AttendanceReportService $reports): View
    {
        $student = Student::query()->with(['user:id,name', 'course:id,code', 'currentSemester:id,number', 'division:id,name'])->findOrFail($this->studentId);
        $from = $this->date($this->from);
        $to = $this->date($this->to);

        return view('livewire.attendance.student', [
            'student' => $student,
            'summary' => $reports->forStudent($student, $from, $to),
            'minimum' => (float) setting('attendance.min_percent', 75),
            'recent' => AttendanceRecord::query()->where('student_id', $student->id)
                ->whereHas('session', fn ($q) => $q->whereNotNull('submitted_at')
                    ->when($from !== null, fn ($w) => $w->whereDate('date', '>=', $from))
                    ->when($to !== null, fn ($w) => $w->whereDate('date', '<=', $to)))
                ->with(['session.allocation.subject:id,code', 'session.period:id,name'])
                ->join('attendance_sessions', 'attendance_sessions.id', '=', 'attendance_records.session_id')
                ->orderByDesc('attendance_sessions.date')->orderByDesc('attendance_sessions.period_id')
                ->select('attendance_records.*')->limit(30)->get(),
        ])->title(__('Attendance').' · '.$student->user->name);
    }
}
