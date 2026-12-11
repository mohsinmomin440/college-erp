<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\DTOs\StaffData;
use App\Enums\StaffType;
use App\Livewire\Base\BaseForm;
use App\Models\User;
use App\Services\Accounts\UserProvisioningService;
use App\Support\Validation\StaffRules;
use Illuminate\Support\Facades\Gate;

/** Create-staff form object (roadmap 5.3-B.1). */
final class StaffForm extends BaseForm
{
    public string $name = '';

    public string $email = '';

    public string $phone = '';

    public string $type = '';

    public string $department_id = '';

    public string $designation = '';

    public string $qualification = '';

    public string $experience_years = '';

    public string $joining_date = '';

    public function rules(): array
    {
        return app(StaffRules::class)->create($this->actor());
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
        $data = StaffData::fromArray($validated);
        Gate::forUser($this->actor())->authorize('createType', [User::class, $data->type, $data->departmentId]);

        return app(UserProvisioningService::class)->createStaff($data);
    }

    protected function successMessage(): string
    {
        return 'Staff member added. An invitation email is on its way.';
    }

    public function isFaculty(): bool
    {
        return $this->type === StaffType::Faculty->value;
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
