<?php

declare(strict_types=1);

namespace App\Livewire\System\Forms;

use App\Livewire\Base\BaseForm;
use App\Models\User;
use App\Services\Core\SettingsManager;

final class ExamSettingsForm extends BaseForm
{
    public string $atkt_limit = '2';

    public bool $block_hall_ticket_if_defaulter = true;

    public string $revaluation_window_days = '15';

    public string $tc_deactivate_after_days = '0';

    public string $leave_backdate_days = '7';

    public function loadValues(SettingsManager $manager): void
    {
        $v = $manager->currentTabValues('exams');
        $this->atkt_limit = (string) $v['exams.atkt_limit'];
        $this->block_hall_ticket_if_defaulter = (bool) $v['exams.block_hall_ticket_if_defaulter'];
        $this->revaluation_window_days = (string) $v['exams.revaluation_window_days'];
        $this->tc_deactivate_after_days = (string) $v['certificates.tc_deactivate_after_days'];
        $this->leave_backdate_days = (string) $v['leave.backdate_days'];
        $this->resetValidation();
    }

    public function rules(): array
    {
        return [
            'atkt_limit' => ['required', 'integer', 'min:0', 'max:10'],
            'block_hall_ticket_if_defaulter' => ['boolean'],
            'revaluation_window_days' => ['required', 'integer', 'min:0', 'max:90'],
            'tc_deactivate_after_days' => ['required', 'integer', 'min:0', 'max:365'],
            'leave_backdate_days' => ['required', 'integer', 'min:0', 'max:90'],
        ];
    }

    protected function handle(array $validated): mixed
    {
        /** @var User $actor */
        $actor = auth()->user();

        app(SettingsManager::class)->saveTab('exams', [
            'exams.atkt_limit' => (int) $validated['atkt_limit'],
            'exams.block_hall_ticket_if_defaulter' => (bool) $validated['block_hall_ticket_if_defaulter'],
            'exams.revaluation_window_days' => (int) $validated['revaluation_window_days'],
            'certificates.tc_deactivate_after_days' => (int) $validated['tc_deactivate_after_days'],
            'leave.backdate_days' => (int) $validated['leave_backdate_days'],
        ], $actor);

        return true;
    }

    protected function successMessage(): string
    {
        return 'Exam & certificate settings saved.';
    }
}
