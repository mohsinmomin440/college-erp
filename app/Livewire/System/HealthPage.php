<?php

declare(strict_types=1);

namespace App\Livewire\System;

use App\Models\User;
use App\Services\System\SystemHealthService;
use App\Support\Toast;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Super Admin system health & failed jobs viewer (/system/health, Module 16).
 */
final class HealthPage extends Component
{
    public function mount(): void
    {
        abort_unless($this->actor()->can('settings.manage'), 403);
    }

    public function retryJob(string $uuid, SystemHealthService $health): void
    {
        abort_unless($this->actor()->can('settings.manage'), 403);

        if ($health->retryFailedJob($uuid)) {
            activity('audit')->causedBy($this->actor())->withProperties(['uuid' => $uuid])->event('queue_retry')->log('Retried failed job');
            Toast::success('Job queued for retry.', $this);

            return;
        }

        Toast::error('Failed job not found.', $this);
    }

    public function forgetJob(string $uuid, SystemHealthService $health): void
    {
        abort_unless($this->actor()->can('settings.manage'), 403);

        if ($health->forgetFailedJob($uuid)) {
            activity('audit')->causedBy($this->actor())->withProperties(['uuid' => $uuid])->event('queue_forget')->log('Removed failed job');
            Toast::success('Failed job removed.', $this);

            return;
        }

        Toast::error('Failed job not found.', $this);
    }

    private function actor(): User
    {
        /** @var User $user */
        $user = auth()->user();

        return $user;
    }

    public function render(SystemHealthService $health): View
    {
        $summary = $health->summary();

        return view('livewire.system.health', [
            'summary' => $summary,
            'failedJobs' => $health->failedJobs(),
        ])->title('System Health');
    }
}
