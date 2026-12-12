<?php

declare(strict_types=1);

namespace App\Livewire\System\Forms;

use App\Livewire\Base\BaseForm;
use App\Models\User;
use App\Services\Core\SettingsManager;

final class AttendanceSettingsForm extends BaseForm
{
    public string $min_percent = '75';

    public string $warn_buffer = '5';

    public string $edit_window_hours = '48';

    public bool $leave_counts_as_present = true;

    public bool $late_counts_as_present = true;

    public string $alert_cooldown_days = '7';

    public bool $allow_sunday = false;

    public string $qr_token_ttl_seconds = '60';

    public string $qr_window_minutes = '15';

    public function loadValues(SettingsManager $manager): void
    {
        $v = $manager->currentTabValues('attendance');
        $this->min_percent = (string) $v['attendance.min_percent'];
        $this->warn_buffer = (string) $v['attendance.warn_buffer'];
        $this->edit_window_hours = (string) $v['attendance.edit_window_hours'];
        $this->leave_counts_as_present = (bool) $v['attendance.leave_counts_as_present'];
        $this->late_counts_as_present = (bool) $v['attendance.late_counts_as_present'];
        $this->alert_cooldown_days = (string) $v['attendance.alert_cooldown_days'];
        $this->allow_sunday = (bool) $v['attendance.allow_sunday'];
        $this->qr_token_ttl_seconds = (string) $v['attendance.qr_token_ttl_seconds'];
        $this->qr_window_minutes = (string) $v['attendance.qr_window_minutes'];
        $this->resetValidation();
    }

    public function rules(): array
    {
        return [
            'min_percent' => ['required', 'integer', 'min:1', 'max:100'],
            'warn_buffer' => ['required', 'integer', 'min:0', 'max:50'],
            'edit_window_hours' => ['required', 'integer', 'min:0', 'max:720'],
            'leave_counts_as_present' => ['boolean'],
            'late_counts_as_present' => ['boolean'],
            'alert_cooldown_days' => ['required', 'integer', 'min:1', 'max:90'],
            'allow_sunday' => ['boolean'],
            'qr_token_ttl_seconds' => ['required', 'integer', 'min:15', 'max:600'],
            'qr_window_minutes' => ['required', 'integer', 'min:0', 'max:120'],
        ];
    }

    protected function handle(array $validated): mixed
    {
        /** @var User $actor */
        $actor = auth()->user();

        app(SettingsManager::class)->saveTab('attendance', [
            'attendance.min_percent' => (int) $validated['min_percent'],
            'attendance.warn_buffer' => (int) $validated['warn_buffer'],
            'attendance.edit_window_hours' => (int) $validated['edit_window_hours'],
            'attendance.leave_counts_as_present' => (bool) $validated['leave_counts_as_present'],
            'attendance.late_counts_as_present' => (bool) $validated['late_counts_as_present'],
            'attendance.alert_cooldown_days' => (int) $validated['alert_cooldown_days'],
            'attendance.allow_sunday' => (bool) $validated['allow_sunday'],
            'attendance.qr_token_ttl_seconds' => (int) $validated['qr_token_ttl_seconds'],
            'attendance.qr_window_minutes' => (int) $validated['qr_window_minutes'],
        ], $actor);

        return true;
    }

    protected function successMessage(): string
    {
        return 'Attendance settings saved.';
    }
}
