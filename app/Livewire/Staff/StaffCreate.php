<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Enums\StaffType;
use App\Models\Department;
use App\Models\User;
use App\Services\Accounts\StaffScope;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Component;

final class StaffCreate extends Component
{
    public StaffForm $form;

    public function mount(StaffScope $scope): void
    {
        $this->authorize('create', User::class);

        $types = $scope->allowedTypes($this->actor());

        if (count($types) === 1) {
            $this->form->type = $types[0]->value;
        }

        $departments = $scope->allowedDepartmentIds($this->actor());

        if ($departments !== null && count($departments) === 1) {
            $this->form->department_id = (string) $departments[0];
        }
    }

    public function save(): void
    {
        $this->authorize('create', User::class);
        $user = $this->form->submit();

        Toast::success('Staff member added. An invitation email is on its way.');
        $this->redirectRoute('staff.show', ['user' => $user], navigate: true);
    }

    public function render(StaffScope $scope): View
    {
        $allowedDepartments = $scope->allowedDepartmentIds($this->actor());
        $departments = Department::options(activeOnly: true);

        if ($allowedDepartments !== null) {
            $departments = array_intersect_key($departments, array_flip($allowedDepartments));
        }

        return view('livewire.staff.create', [
            'types' => array_column(array_map(fn (StaffType $t): array => [$t->value, $t->label()], $scope->allowedTypes($this->actor())), 1, 0),
            'departments' => $departments,
            'departmentLocked' => $allowedDepartments !== null,
        ])->title('Add staff');
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
