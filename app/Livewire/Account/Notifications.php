<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

/** In-app notifications of the signed-in user (database channel). */
final class Notifications extends Component
{
    use WithPagination;

    public function markAllRead(): void
    {
        $this->user()->unreadNotifications()->update(['read_at' => now()]);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(): View
    {
        return view('livewire.account.notifications', [
            'notifications' => $this->user()->notifications()->paginate(20),
            'unread' => $this->user()->unreadNotifications()->count(),
        ])->title('Notifications');
    }
}
