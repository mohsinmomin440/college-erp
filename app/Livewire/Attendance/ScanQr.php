<?php

declare(strict_types=1);

namespace App\Livewire\Attendance;

use App\Exceptions\Domain\DomainException;
use App\Models\User;
use App\Services\Attendance\QrAttendanceService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Where the classroom QR leads (student must be logged in). A button press,
 * not the page load, marks attendance, so a link alone cannot mark anyone.
 */
final class ScanQr extends Component
{
    #[Url(as: 't')]
    #[Locked]
    public string $token = '';

    public ?string $message = null;

    public bool $ok = false;

    public function mount(): void
    {
        /** @var User $user */
        $user = auth()->user();
        abort_unless($user->student()->exists(), 403, 'Only students can scan attendance QR codes.');
    }

    public function confirm(QrAttendanceService $qr): void
    {
        /** @var User $user */
        $user = auth()->user();
        $student = $user->student()->firstOrFail();

        try {
            $record = $qr->scan($this->token, $student);
            $record->loadMissing('session.allocation.subject');
            $this->ok = true;
            $this->message = __('Marked present for :subject.', ['subject' => $record->session->allocation->subject->name]);
        } catch (DomainException $e) {
            $this->ok = false;
            $this->message = $e->getMessage();
        }
    }

    public function render(): View
    {
        return view('livewire.attendance.scan')->title(__('Attendance'));
    }
}
