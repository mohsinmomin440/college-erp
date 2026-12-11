<?php

declare(strict_types=1);

namespace App\Livewire\Concerns;

use App\Actions\Accounts\AssignHodAction;
use App\Exceptions\Domain\DomainException;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Support\Toast;
use Closure;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * Staff account actions shared by the staff list and profile page. Every
 * public method is an endpoint: it re-loads the record through visibleTo and
 * authorizes through UserPolicy before calling a Service.
 */
trait ManagesStaffAccounts
{
    public function deactivate(int $id): void
    {
        $this->staffAction($id, 'deactivate', fn (User $u, User $me) => app(AccountService::class)->deactivate($u, $me), 'Account deactivated.');
    }

    public function reactivate(int $id): void
    {
        $this->staffAction($id, 'reactivate', fn (User $u, User $me) => app(AccountService::class)->reactivate($u, $me), 'Account reactivated.');
    }

    public function resendInvite(int $id): void
    {
        $this->staffAction($id, 'resendInvite', fn (User $u, User $me) => app(AccountService::class)->resendInvite($u, $me), 'Invitation sent again.');
    }

    public function sendPasswordReset(int $id): void
    {
        $this->staffAction($id, 'sendPasswordReset', fn (User $u, User $me) => app(AccountService::class)->sendPasswordReset($u, $me), 'Password reset link sent.');
    }

    public function assignHod(int $id): void
    {
        $this->staffAction($id, 'assignHod', fn (User $u, User $me) => app(AssignHodAction::class)->execute($u, $me), 'HOD assigned.');
    }

    /**
     * @param  Closure(User, User): mixed  $action
     */
    private function staffAction(int $id, string $ability, Closure $action, string $success): void
    {
        /** @var User $me */
        $me = auth()->user();

        $target = User::query()->visibleTo($me)->with(['roles', 'faculty'])->find($id);
        abort_if($target === null, 404);
        $this->authorize($ability, $target);

        try {
            $action($target, $me);
            Toast::success($success, $this);
        } catch (DomainException $e) {
            Toast::error($e->getMessage(), $this);
        }
    }

    protected function actor(): User&Authorizable
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }
}
