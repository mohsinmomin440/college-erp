<?php

declare(strict_types=1);

namespace App\Livewire\System\Forms;

use App\Livewire\Base\BaseForm;
use App\Models\User;
use App\Services\Core\SettingsManager;

final class RiskSettingsForm extends BaseForm
{
    public string $attendance = '40';

    public string $failed_subject = '30';

    public string $fee_overdue = '20';

    public string $pending_assignments = '10';

    public string $high = '50';

    public string $medium = '30';

    public function loadValues(SettingsManager $manager): void
    {
        $v = $manager->currentTabValues('risk');
        $this->attendance = (string) $v['risk.attendance'];
        $this->failed_subject = (string) $v['risk.failed_subject'];
        $this->fee_overdue = (string) $v['risk.fee_overdue'];
        $this->pending_assignments = (string) $v['risk.pending_assignments'];
        $this->high = (string) $v['risk.high'];
        $this->medium = (string) $v['risk.medium'];
        $this->resetValidation();
    }

    public function rules(): array
    {
        return [
            'attendance' => ['required', 'integer', 'min:0', 'max:100'],
            'failed_subject' => ['required', 'integer', 'min:0', 'max:100'],
            'fee_overdue' => ['required', 'integer', 'min:0', 'max:100'],
            'pending_assignments' => ['required', 'integer', 'min:0', 'max:100'],
            'high' => ['required', 'integer', 'min:1', 'max:100'],
            'medium' => ['required', 'integer', 'min:0', 'max:99'],
        ];
    }

    protected function handle(array $validated): mixed
    {
        /** @var User $actor */
        $actor = auth()->user();

        app(SettingsManager::class)->saveTab('risk', [
            'risk.attendance' => (int) $validated['attendance'],
            'risk.failed_subject' => (int) $validated['failed_subject'],
            'risk.fee_overdue' => (int) $validated['fee_overdue'],
            'risk.pending_assignments' => (int) $validated['pending_assignments'],
            'risk.high' => (int) $validated['high'],
            'risk.medium' => (int) $validated['medium'],
        ], $actor);

        return true;
    }

    protected function successMessage(): string
    {
        return 'Risk score weights and thresholds saved.';
    }
}
