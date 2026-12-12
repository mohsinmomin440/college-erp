<?php

declare(strict_types=1);

namespace App\Livewire\Notices;

use App\Models\Notice;
use App\Models\User;
use App\Services\Notices\NoticeService;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Notice detail page (/notices/{notice}); marks the notice as read on open. */
final class NoticeShow extends Component
{
    #[Locked]
    public int $noticeId;

    public function mount(Notice $notice, NoticeService $notices): void
    {
        $this->authorize('view', $notice);
        $this->noticeId = $notice->id;

        /** @var User $actor */
        $actor = auth()->user();
        $notices->markRead($notice, $actor);
    }

    public function render(): View
    {
        $notice = Notice::query()->with(['creator:id,name', 'attachment:id,original_name,size,mime'])->findOrFail($this->noticeId);

        return view('livewire.notices.show', [
            'notice' => $notice,
        ])->title($notice->title);
    }
}
