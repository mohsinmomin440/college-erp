<?php

declare(strict_types=1);

namespace App\Livewire\System\Forms;

use App\Livewire\Base\BaseForm;
use App\Models\User;
use App\Services\Core\SettingsManager;
use Illuminate\Http\UploadedFile;

final class CollegeSettingsForm extends BaseForm
{
    public string $name = '';

    public string $short_name = '';

    public string $address = '';

    public string $phone = '';

    public string $email = '';

    public string $website = '';

    /** @var UploadedFile|null */
    public $logo = null;

    public bool $remove_logo = false;

    public function loadValues(SettingsManager $manager): void
    {
        $v = $manager->currentTabValues('college');
        $this->name = (string) $v['college.name'];
        $this->short_name = (string) $v['college.short_name'];
        $this->address = (string) $v['college.address'];
        $this->phone = (string) $v['college.phone'];
        $this->email = (string) $v['college.email'];
        $this->website = (string) $v['college.website'];
        $this->logo = null;
        $this->remove_logo = false;
        $this->resetValidation();
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'short_name' => ['required', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:160'],
            'website' => ['nullable', 'url', 'max:200'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg', 'max:1024'],
            'remove_logo' => ['boolean'],
        ];
    }

    protected function handle(array $validated): mixed
    {
        /** @var User $actor */
        $actor = auth()->user();
        $manager = app(SettingsManager::class);

        $manager->saveTab('college', [
            'college.name' => $validated['name'],
            'college.short_name' => $validated['short_name'],
            'college.address' => $validated['address'] ?? '',
            'college.phone' => $validated['phone'] ?? '',
            'college.email' => $validated['email'] ?? '',
            'college.website' => $validated['website'] ?? '',
        ], $actor);

        if ($this->logo instanceof UploadedFile) {
            $manager->updateLogo($this->logo, $actor);
        } elseif ($this->remove_logo) {
            $manager->removeLogo($actor);
        }

        $this->logo = null;
        $this->remove_logo = false;

        return true;
    }

    protected function successMessage(): string
    {
        return 'College profile saved.';
    }
}
