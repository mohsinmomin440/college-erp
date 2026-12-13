<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Models\User;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** In-app notifications of the signed-in user (database channel). */
final class Notifications extends Component
{
    use WithPagination;

    #[Url(except: 'all')]
    public string $filter = 'all';

    public function updatedFilter(): void
    {
        if (! in_array($this->filter, ['all', 'unread', 'read'], true)) {
            $this->filter = 'all';
        }

        $this->resetPage();
    }

    public function markRead(string $id): void
    {
        $notification = $this->user()->notifications()->whereKey($id)->firstOrFail();

        if ($notification->read_at === null) {
            $notification->markAsRead();
        }
    }

    public function markAllRead(): void
    {
        $this->user()->unreadNotifications()->update(['read_at' => now()]);
        Toast::success(__('All notifications marked as read.'), $this);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(): View
    {
        $user = $this->user();

        $query = match ($this->filter) {
            'unread' => $user->unreadNotifications(),
            'read' => $user->readNotifications(),
            default => $user->notifications(),
        };

        return view('livewire.account.notifications', [
            'notifications' => $query->paginate(20),
            'unread' => $user->unreadNotifications()->count(),
        ])->title(__('Notifications'));
    }
}
