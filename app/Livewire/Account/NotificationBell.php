<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Models\Notice;
use App\Models\User;
use App\Notifications\NoticePostedNotification;
use App\Services\Notices\NoticeService;
use Illuminate\Contracts\View\View;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;
use Livewire\Component;

/** Top-bar notification bell polling every 30 s (Phase 6A §3.4). */
final class NotificationBell extends Component
{
    public function markNotificationRead(string $id): void
    {
        $user = $this->user();

        if ($user === null) {
            return;
        }

        $user->unreadNotifications()->whereKey($id)->update(['read_at' => now()]);
    }

    public function markNoticeRead(int $noticeId, NoticeService $notices): void
    {
        $user = $this->user();

        if ($user === null || ! $user->can('notices.view')) {
            return;
        }

        $notice = Notice::query()->visibleTo($user)->find($noticeId);

        if ($notice !== null) {
            $notices->markRead($notice, $user);
        }
    }

    public function markAllRead(NoticeService $notices): void
    {
        $user = $this->user();

        if ($user === null) {
            return;
        }

        $user->unreadNotifications()->update(['read_at' => now()]);
        $notices->markAllRead($user);
    }

    private function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    public function render(): View
    {
        $user = $this->user();

        if ($user === null) {
            return view('livewire.account.notification-bell', ['unreadCount' => 0, 'items' => []]);
        }

        $canNotices = $user->can('notices.view');

        // NoticePostedNotification is deduplicated with unread live notices when user has notices.view
        // so one unread notice counts as 1 rather than 2.
        $unreadDb = $user->unreadNotifications()
            ->when($canNotices, fn ($q) => $q->where('type', '!=', NoticePostedNotification::class))
            ->count();

        $unreadNotices = $canNotices
            ? Notice::query()->live()->forAudienceOf($user)
                ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->getKey()))
                ->count()
            : 0;

        $dbRows = $user->unreadNotifications()
            ->when($canNotices, fn ($q) => $q->where('type', '!=', NoticePostedNotification::class))
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn (DatabaseNotification $n): array => [
                'kind' => 'notification',
                'id' => $n->id,
                'title' => (string) ($n->data['title'] ?? __('Notification')),
                'message' => Str::limit((string) ($n->data['message'] ?? ''), 90),
                'url' => isset($n->data['url']) ? (string) $n->data['url'] : route('notifications'),
                'time' => $n->created_at->diffForHumans(),
                'ts' => $n->created_at->timestamp,
            ])
            ->all();

        $noticeRows = $canNotices
            ? Notice::query()->live()->forAudienceOf($user)
                ->whereDoesntHave('reads', fn ($q) => $q->where('user_id', $user->getKey()))
                ->orderByDesc('publish_at')
                ->limit(5)
                ->get()
                ->map(fn (Notice $n): array => [
                    'kind' => 'notice',
                    'id' => (string) $n->id,
                    'title' => $n->title,
                    'message' => Str::limit(trim(strip_tags($n->bodyHtml())), 90),
                    'url' => route('notices.show', $n),
                    'time' => $n->publish_at->diffForHumans(),
                    'ts' => $n->publish_at->timestamp,
                ])
                ->all()
            : [];

        $items = [...$dbRows, ...$noticeRows];
        usort($items, fn (array $a, array $b): int => $b['ts'] <=> $a['ts']);
        $items = array_slice($items, 0, 5);

        return view('livewire.account.notification-bell', [
            'unreadCount' => $unreadDb + $unreadNotices,
            'items' => $items,
        ]);
    }
}
