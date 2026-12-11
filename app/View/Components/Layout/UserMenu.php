<?php

declare(strict_types=1);

namespace App\View\Components\Layout;

use App\Enums\RoleName;
use App\Models\User;
use App\Support\ActiveRole;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** Top-bar user menu: role switcher (when the user has 2+ roles), security, logout. */
final class UserMenu extends Component
{
    /** @var array<string, string> role name => label */
    public array $roles = [];

    public ?string $active = null;

    public ?User $user;

    public function __construct(ActiveRole $activeRole)
    {
        $user = auth()->user();
        $this->user = $user instanceof User ? $user : null;

        if ($this->user !== null) {
            $this->active = $activeRole->name($this->user);
            $this->roles = $activeRole->rolesOf($this->user)
                ->mapWithKeys(fn ($role): array => [$role->name => RoleName::tryFrom($role->name)?->label() ?? $role->name])
                ->all();
        }
    }

    public function shouldRender(): bool
    {
        return $this->user !== null;
    }

    public function render(): View
    {
        return view('components.layout.user-menu');
    }
}
