<?php

declare(strict_types=1);

namespace App\Livewire\System\Forms;

use App\Exceptions\Domain\SettingsException;
use App\Livewire\Base\BaseForm;
use App\Models\User;
use App\Services\Core\SettingsManager;
use App\Support\Money;
use InvalidArgumentException;

final class FeeSettingsForm extends BaseForm
{
    public string $fine_per_day = '10.00';

    public string $grace_days = '3';

    public string $max_fine = '5000.00';

    public string $reminder_days_before = '3';

    public string $online_expiry_minutes = '30';

    public function loadValues(SettingsManager $manager): void
    {
        $v = $manager->currentTabValues('fees');
        $this->fine_per_day = Money::ofPaise((int) $v['fees.fine_per_day_paise'])->toDecimal();
        $this->grace_days = (string) $v['fees.grace_days'];
        $this->max_fine = Money::ofPaise((int) $v['fees.max_fine_paise'])->toDecimal();
        $this->reminder_days_before = (string) $v['fees.reminder_days_before'];
        $this->online_expiry_minutes = (string) $v['fees.online_expiry_minutes'];
        $this->resetValidation();
    }

    public function rules(): array
    {
        return [
            'fine_per_day' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:90'],
            'max_fine' => ['required', 'string', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'reminder_days_before' => ['required', 'integer', 'min:0', 'max:60'],
            'online_expiry_minutes' => ['required', 'integer', 'min:5', 'max:1440'],
        ];
    }

    protected function handle(array $validated): mixed
    {
        /** @var User $actor */
        $actor = auth()->user();

        try {
            $finePaise = Money::fromRupees((string) $validated['fine_per_day'])->paise;
            $maxPaise = Money::fromRupees((string) $validated['max_fine'])->paise;
        } catch (InvalidArgumentException) {
            throw new SettingsException('Enter valid non-negative rupee amounts with up to 2 decimal places.');
        }

        app(SettingsManager::class)->saveTab('fees', [
            'fees.fine_per_day_paise' => $finePaise,
            'fees.grace_days' => (int) $validated['grace_days'],
            'fees.max_fine_paise' => $maxPaise,
            'fees.reminder_days_before' => (int) $validated['reminder_days_before'],
            'fees.online_expiry_minutes' => (int) $validated['online_expiry_minutes'],
        ], $actor);

        return true;
    }

    protected function successMessage(): string
    {
        return 'Fee settings saved.';
    }
}
