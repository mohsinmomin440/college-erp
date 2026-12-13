<?php

declare(strict_types=1);

namespace App\Services\Attendance;

use App\Enums\AttendanceStatus;
use App\Enums\StudentStatus;
use App\Exceptions\Domain\AttendanceException;
use App\Models\AttendanceRecord;
use App\Models\AttendanceSession;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * QR attendance (Module 7): the faculty screen shows a QR that changes every
 * few seconds. Its token = session id + time + HMAC(app key), valid for
 * attendance.qr_token_ttl_seconds (60). A logged-in student who scans it is
 * marked Present if the token is fresh, the session is open and editable,
 * they are on its roll, and it is the lecture's time window. Scanning twice
 * changes nothing.
 */
final class QrAttendanceService
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function token(AttendanceSession $session, ?int $timestamp = null): string
    {
        $timestamp ??= now()->getTimestamp();

        return $session->id.'.'.$timestamp.'.'.$this->sign($session->id, $timestamp);
    }

    /**
     * The session the token is for, if it is genuine and not expired.
     *
     * @throws AttendanceException
     */
    public function verify(string $token): AttendanceSession
    {
        $parts = explode('.', $token);

        if (count($parts) !== 3 || ! ctype_digit($parts[0]) || ! ctype_digit($parts[1])) {
            throw new AttendanceException(__('This QR code is not valid.'));
        }

        [$sessionId, $timestamp, $signature] = [(int) $parts[0], (int) $parts[1], $parts[2]];

        if (! hash_equals($this->sign($sessionId, $timestamp), $signature)) {
            throw new AttendanceException(__('This QR code is not valid.'));
        }

        $age = now()->getTimestamp() - $timestamp;

        if ($age < -5 || $age > (int) setting('attendance.qr_token_ttl_seconds', 60)) {
            throw new AttendanceException(__('This QR code has expired. Scan the current one on the screen.'));
        }

        return AttendanceSession::query()->with('period')->findOrFail($sessionId);
    }

    /** @throws AttendanceException */
    public function scan(string $token, Student $student): AttendanceRecord
    {
        $session = $this->verify($token);

        if (! $this->attendance->isEditable($session)) {
            throw new AttendanceException(__('Attendance for this lecture is closed.'));
        }

        if (! $this->withinLecture($session)) {
            throw new AttendanceException(__('QR attendance is only accepted during the lecture.'));
        }

        if (! in_array($student->status, [StudentStatus::Active, StudentStatus::Detained], true)
            || ! $this->attendance->roster($session)->contains('id', $student->id)) {
            throw new AttendanceException(__('You are not on the class list of this lecture.'));
        }

        return DB::transaction(function () use ($session, $student): AttendanceRecord {
            $record = AttendanceRecord::query()->where('session_id', $session->id)->where('student_id', $student->id)->lockForUpdate()->first();

            if ($record !== null) {
                if ($record->status === AttendanceStatus::Absent) {
                    $record->forceFill(['status' => AttendanceStatus::Present, 'via_qr' => true])->save(); // scanned after the roll was saved
                }

                return $record; // a second scan changes nothing
            }

            return AttendanceRecord::query()->create([
                'session_id' => $session->id, 'student_id' => $student->id, 'status' => AttendanceStatus::Present, 'via_qr' => true,
            ]);
        });
    }

    private function withinLecture(AttendanceSession $session): bool
    {
        $slack = (int) setting('attendance.qr_window_minutes', 15);
        $date = $session->date->toDateString();
        $start = Carbon::parse($date.' '.$session->period->start_time)->subMinutes($slack);
        $end = Carbon::parse($date.' '.$session->period->end_time)->addMinutes($slack);

        return now()->between($start, $end);
    }

    private function sign(int $sessionId, int $timestamp): string
    {
        return substr(hash_hmac('sha256', 'attendance-qr|'.$sessionId.'|'.$timestamp, (string) config('app.key')), 0, 32);
    }
}
