<?php

declare(strict_types=1);

namespace App\Livewire\System;

use App\Exceptions\Domain\DomainException;
use App\Livewire\Base\BaseForm;
use App\Livewire\System\Forms\AttendanceSettingsForm;
use App\Livewire\System\Forms\CollegeSettingsForm;
use App\Livewire\System\Forms\ExamSettingsForm;
use App\Livewire\System\Forms\FeeSettingsForm;
use App\Livewire\System\Forms\RiskSettingsForm;
use App\Models\User;
use App\Services\Core\PdfService;
use App\Services\Core\SettingsManager;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Super-Admin system configuration page (/settings).
 */
final class SettingsPage extends Component
{
    use WithFileUploads;

    /** @var list<string> */
    public const TABS = ['college', 'attendance', 'fees', 'exams', 'risk', 'mail'];

    #[Url]
    public string $tab = 'college';

    public CollegeSettingsForm $college;

    public AttendanceSettingsForm $attendance;

    public FeeSettingsForm $fees;

    public ExamSettingsForm $exams;

    public RiskSettingsForm $risk;

    public string $testEmail = '';

    public function mount(SettingsManager $manager): void
    {
        $this->authorize('settings.manage');

        if (! in_array($this->tab, self::TABS, true)) {
            $this->tab = 'college';
        }

        $this->loadAllForms($manager);

        /** @var User $actor */
        $actor = auth()->user();
        $this->testEmail = $actor->email;
    }

    public function switchTab(string $tab): void
    {
        $this->authorize('settings.manage');

        if (in_array($tab, self::TABS, true)) {
            $this->tab = $tab;
        }
    }

    public function saveCollege(SettingsManager $manager): void
    {
        $this->authorize('settings.manage');
        $this->submitSection($this->college, fn () => $this->college->loadValues($manager));
    }

    public function removeLogo(SettingsManager $manager): void
    {
        $this->authorize('settings.manage');

        try {
            $manager->removeLogo($this->actor());
            $this->college->remove_logo = false;
            Toast::success('College logo removed.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    public function saveAttendance(SettingsManager $manager): void
    {
        $this->authorize('settings.manage');
        $this->submitSection($this->attendance, fn () => $this->attendance->loadValues($manager));
    }

    public function saveFees(SettingsManager $manager): void
    {
        $this->authorize('settings.manage');
        $this->submitSection($this->fees, fn () => $this->fees->loadValues($manager));
    }

    public function saveExams(SettingsManager $manager): void
    {
        $this->authorize('settings.manage');
        $this->submitSection($this->exams, fn () => $this->exams->loadValues($manager));
    }

    public function saveRisk(SettingsManager $manager): void
    {
        $this->authorize('settings.manage');
        $this->submitSection($this->risk, fn () => $this->risk->loadValues($manager));
    }

    public function resetSection(string $section, SettingsManager $manager): void
    {
        $this->authorize('settings.manage');

        try {
            $manager->resetTab($section, $this->actor());
            $this->loadAllForms($manager);
            Toast::success('Section reset to default values.', $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    public function sendTestEmail(SettingsManager $manager): void
    {
        $this->authorize('settings.manage');
        $this->validate([
            'testEmail' => ['required', 'email', 'max:160'],
        ]);

        try {
            $manager->sendTestEmail($this->testEmail, $this->actor());
            Toast::success('Test email queued for '.$this->testEmail.'.', $this);
        } catch (DomainException $e) {
            $this->addError('testEmail', $e->getMessage());
            Toast::error($e->getMessage(), $this);
        }
    }

    public function render(PdfService $pdf): View
    {
        $mailer = (string) config('mail.default', 'log');

        return view('livewire.system.settings', [
            'logoDataUri' => $pdf->collegeLogoDataUri(),
            'mailSummary' => [
                'Mailer' => $mailer,
                'From address' => (string) config('mail.from.address', '—'),
                'From name' => (string) config('mail.from.name', '—'),
                'Host' => $mailer === 'smtp' ? (string) config('mail.mailers.smtp.host', '—') : '—',
                'Port' => $mailer === 'smtp' ? (string) config('mail.mailers.smtp.port', '—') : '—',
            ],
        ])->title('System Settings');
    }

    private function loadAllForms(SettingsManager $manager): void
    {
        $this->college->loadValues($manager);
        $this->attendance->loadValues($manager);
        $this->fees->loadValues($manager);
        $this->exams->loadValues($manager);
        $this->risk->loadValues($manager);
    }

    private function submitSection(BaseForm $form, callable $reload): void
    {
        try {
            $form->submit();
            $reload();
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
}
