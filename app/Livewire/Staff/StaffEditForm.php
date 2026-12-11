<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\DTOs\StaffData;
use App\Enums\RoleName;
use App\Enums\StaffType;
use App\Livewire\Base\BaseForm;
use App\Models\User;
use App\Services\Accounts\UserProvisioningService;
use App\Support\Validation\StaffRules;
use Illuminate\Support\Facades\Gate;
use LogicException;

/** Edit-staff form object. The target id lives on the component (#[Locked]). */
final class StaffEditForm extends BaseForm
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $department_id = '';

    public string $designation = '';

    public string $qualification = '';

    public string $experience_years = '';

    public string $joining_date = '';

    public function fillFrom(User $user): void
    {
        $profile = $user->faculty ?? $user->staffProfile;

        $this->name = $user->name;
        $this->email = (string) $user->email;
        $this->phone = (string) $user->phone;
        $this->department_id = (string) ($user->faculty->department_id ?? '');
        $this->designation = (string) $profile?->designation;
        $this->qualification = (string) $user->faculty?->qualification;
        $this->experience_years = (string) ($user->faculty->experience_years ?? '');
        $this->joining_date = (string) $profile?->joining_date?->toDateString();
    }

    public function rules(): array
    {
        $target = $this->target();

        return app(StaffRules::class)->update($this->actor(), $target, $this->actor()->can('moveDepartment', $target));
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return StaffRules::messages();
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    protected function handle(array $validated): User
    {
        $target = $this->target();
        $gate = Gate::forUser($this->actor());
        $gate->authorize('update', $target);

        $type = $target->faculty !== null ? StaffType::Faculty
            : ($target->hasRole(RoleName::Admin->value) ? StaffType::Admin : StaffType::Accountant);

        if (! $gate->allows('moveDepartment', $target)) {
            unset($validated['department_id']);
        }

        return app(UserProvisioningService::class)->updateStaff($target, StaffData::fromArray($validated + ['type' => $type]));
    }

    protected function successMessage(): string
    {
        return 'Staff details saved.';
    }

    private function target(): User
    {
        $component = $this->getComponent();

        if (! $component instanceof StaffEdit) {
            throw new LogicException('StaffEditForm must be used by StaffEdit.');
        }

        return User::query()->with(['faculty', 'staffProfile', 'roles'])->findOrFail($component->userId);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
