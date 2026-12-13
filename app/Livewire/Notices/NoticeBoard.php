<?php

declare(strict_types=1);

namespace App\Livewire\Notices;

use App\Models\Notice;
use App\Models\User;
use App\Services\Notices\NoticeService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/** Notice board for everyone with `notices.view` (/notices). */
final class NoticeBoard extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    public function mount(): void
    {
        abort_unless($this->actor()->can('notices.view'), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function markAllRead(NoticeService $notices): void
    {
        abort_unless($this->actor()->can('notices.view'), 403);
        $notices->markAllRead($this->actor());
        Toast::success(__('All notices marked as read.'), $this);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(): View
    {
        $user = $this->actor();
        $term = trim($this->search);

        $query = Notice::query()
            ->live()
            ->visibleTo($user)
            ->with([
                'creator:id,name',
                'attachment:id,original_name',
                'reads' => fn ($q) => $q->where('user_id', $user->getKey()),
            ])
            ->when($term !== '', function (Builder $q) use ($term): void {
                $like = '%'.addcslashes($term, '%_\\').'%';
                $q->where(fn (Builder $w) => $w->where('title', 'like', $like)->orWhere('body', 'like', $like));
            })
            ->ordered();

        $unreadCount = Notice::query()
            ->live()
            ->forAudienceOf($user)
            ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->getKey()))
            ->count();

        return view('livewire.notices.board', [
            'notices' => $query->paginate(15),
            'unreadCount' => $unreadCount,
            'canManage' => $user->can('notices.manage'),
        ])->title(__('Notices'));
    }
}
