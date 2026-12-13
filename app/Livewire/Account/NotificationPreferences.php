<?php

declare(strict_types=1);

namespace App\Livewire\Account;

use App\Enums\NotificationCategory;
use App\Models\User;
use App\Services\Notifications\NotificationPreferenceService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Per-category email notification preferences (/account/notifications/preferences). */
final class NotificationPreferences extends Component
{
    /** @var array<string, bool> */
    public array $mail = [];

    public function mount(NotificationPreferenceService $preferences): void
    {
        $this->mail = $preferences->mailPreferences($this->user());
    }

    public function save(NotificationPreferenceService $preferences): void
    {
        $clean = [];

        foreach (NotificationCategory::cases() as $category) {
            $clean[$category->value] = (bool) ($this->mail[$category->value] ?? $category->defaultMailEnabled());
        }

        $preferences->updateMailPreferences($this->user(), $clean);
        Toast::success(__('Notification preferences saved.'), $this);
    }

    private function user(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(): View
    {
        return view('livewire.account.notification-preferences', [
            'categories' => NotificationCategory::cases(),
        ])->title(__('Notification Preferences'));
    }
}
