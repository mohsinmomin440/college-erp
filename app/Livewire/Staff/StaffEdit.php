<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Exceptions\Domain\DomainException;
use App\Models\Department;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

final class StaffEdit extends Component
{
    #[Locked]
    public int $userId;

    public StaffEditForm $form;

    public function mount(User $user): void
    {
        $this->authorize('update', $user);
        $user->load(['faculty', 'staffProfile']);

        $this->userId = $user->id;
        $this->form->fillFrom($user);
    }

    public function save(): void
    {
        $user = $this->target();
        $this->authorize('update', $user);

        try {
            $this->form->submit();
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    public function render(): View
    {
        $user = $this->target();

        return view('livewire.staff.edit', [
            'user' => $user,
            'canMoveDepartment' => $user->faculty !== null && auth()->user()?->can('moveDepartment', $user) === true,
            'departments' => Department::options(),
        ])->title('Edit '.$user->name);
    }

    private function target(): User
    {
        return User::query()->with(['faculty.department', 'staffProfile'])->findOrFail($this->userId);
    }
}
