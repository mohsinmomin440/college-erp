<?php

declare(strict_types=1);

namespace App\Livewire\Attendance;

use App\Enums\AttendanceStatus;
use App\Exceptions\Domain\DomainException;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\Attendance\AttendanceService;
use App\Services\Attendance\QrAttendanceService;
use App\Services\Core\PdfService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One lecture's roll (Module 7): everyone Present by default, toggle the
 * exceptions, bulk all present / all absent / invert, submit. Locked sessions
 * are read-only except for HOD/Admin overrides with a reason. Optional QR.
 */
final class MarkSession extends Component
{
    #[Locked]
    public int $sessionId;

    /** @var array<int|string, string> student id => status */
    public array $statuses = [];

    public string $topic = '';

    public bool $showQr = false;

    /** @var array<int|string, string> record id => new status (override) */
    public array $overrideStatus = [];

    public string $overrideReason = '';

    public function mount(AttendanceSession $session, AttendanceService $attendance): void
    {
        $this->authorize('view', $session);
        $this->sessionId = $session->id;
        $this->topic = (string) $session->topic;
        $this->statuses = $attendance->defaults($session, $attendance->roster($session));
    }

    public function setAll(string $status): void
    {
        $this->authorize('mark', $this->session());
        $value = (AttendanceStatus::tryFrom($status) ?? abort(404))->value;

        foreach (array_keys($this->statuses) as $id) {
            if ($this->statuses[$id] !== AttendanceStatus::Leave->value) {
                $this->statuses[$id] = $value;
            }
        }
    }

    public function invert(): void
    {
        $this->authorize('mark', $this->session());

        foreach ($this->statuses as $id => $status) {
            $this->statuses[$id] = match ($status) {
                AttendanceStatus::Present->value, AttendanceStatus::Late->value => AttendanceStatus::Absent->value,
                AttendanceStatus::Absent->value => AttendanceStatus::Present->value,
                default => $status,
            };
        }
    }

    public function submit(AttendanceService $attendance): void
    {
        $session = $this->session();
        $this->authorize('mark', $session);
        $this->validate([
            'statuses' => ['array'],
            'statuses.*' => ['required', Rule::enum(AttendanceStatus::class)],
            'topic' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $attendance->submit($session, $this->statuses, $this->actor(), $this->topic !== '' ? $this->topic : null);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->showQr = false;
        $absent = count(array_filter($this->statuses, fn (string $s): bool => $s === AttendanceStatus::Absent->value));
        Toast::success('Attendance saved: '.(count($this->statuses) - $absent).' present, '.$absent.' absent.', $this);
    }

    /** QR mode: everyone not on leave starts absent and marks themselves present by scanning. */
    public function toggleQr(): void
    {
        $this->authorize('mark', $this->session());
        $this->showQr = ! $this->showQr;

        if ($this->showQr) {
            $this->setAll(AttendanceStatus::Absent->value);
            $this->refreshRoll();
        }
    }

    public function refreshRoll(): void
    {
        $session = $this->session();
        $this->authorize('mark', $session);

        foreach ($session->records()->where('via_qr', true)->pluck('student_id') as $id) {
            $this->statuses[$id] = AttendanceStatus::Present->value;
        }
    }

    public function override(int $recordId, AttendanceService $attendance): void
    {
        $session = $this->session();
        $this->authorize('override', $session);
        $record = AttendanceRecord::query()->where('session_id', $session->id)->findOrFail($recordId);

        $this->validate([
            "overrideStatus.$recordId" => ['required', Rule::enum(AttendanceStatus::class)],
            'overrideReason' => ['required', 'string', 'min:5', 'max:500'],
        ], [], ["overrideStatus.$recordId" => 'new status', 'overrideReason' => 'reason']);

        try {
            $attendance->override($record, AttendanceStatus::from($this->overrideStatus[$recordId]), $this->overrideReason, $this->actor());
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);

            return;
        }

        $this->statuses[$record->student_id] = $this->overrideStatus[$recordId];
        unset($this->overrideStatus[$recordId]);
        Toast::success('Attendance changed; the reason is recorded.', $this);
    }

    private function session(): AttendanceSession
    {
        return AttendanceSession::query()
            ->with(['allocation.subject', 'allocation.faculty.user:id,name', 'division.course', 'division.semester', 'batch', 'period', 'marker.user:id,name'])
            ->findOrFail($this->sessionId);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(AttendanceService $attendance, QrAttendanceService $qr, PdfService $pdf): View
    {
        $session = $this->session();
        $user = $this->actor();
        $canMark = $user->can('mark', $session);
        $editable = $canMark && $attendance->isEditable($session);
        $canOverride = ! $attendance->isEditable($session) && $session->submitted_at !== null && $user->can('override', $session);

        return view('livewire.attendance.mark', [
            'session' => $session,
            'roster' => $attendance->roster($session),
            'records' => $session->records()->with('overrides.changer:id,name')->get()->keyBy('student_id'),
            'editable' => $editable,
            'canOverride' => $canOverride,
            'statusOptions' => AttendanceStatus::cases(),
            'qrImage' => $editable && $this->showQr ? $pdf->qrDataUri(route('attendance.scan', ['t' => $qr->token($session)]), 260) : null,
        ])->title('Attendance · '.$session->allocation->subject->code);
    }
}
