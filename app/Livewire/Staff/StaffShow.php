<?php

declare(strict_types=1);

namespace App\Livewire\Staff;

use App\Livewire\Concerns\ManagesStaffAccounts;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Staff profile. Visible to the person themself or staff managers in scope (UserPolicy@view). */
final class StaffShow extends Component
{
    use ManagesStaffAccounts;

    #[Locked]
    public int $userId;

    public function mount(User $user): void
    {
        $this->authorize('view', $user);
        $this->userId = $user->id;
    }

    public function render(): View
    {
        $user = User::query()
            ->with(['faculty.department.hod', 'staffProfile', 'roles'])
            ->findOrFail($this->userId);

        $this->authorize('view', $user);

        return view('livewire.staff.show', [
            'user' => $user,
            'isHod' => $user->faculty !== null && $user->faculty->department->hod_faculty_id === $user->faculty->id,
        ])->title($user->name);
    }
}
