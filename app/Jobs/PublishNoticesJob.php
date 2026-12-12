<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Events\NoticePosted;
use App\Models\Notice;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/**
 * Scheduled every 5 minutes (Phase 6A §3.3): finds live notices not yet notified,
 * marks `notified_at` inside a locked transaction first so repeat runs never double-notify,
 * then dispatches NoticePosted.
 */
final class PublishNoticesJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function handle(): void
    {
        $now = now();

        $ids = Notice::query()
            ->whereNull('notified_at')
            ->where('publish_at', '<=', $now)
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $now))
            ->orderBy('id')
            ->pluck('id');

        foreach ($ids as $id) {
            $published = DB::transaction(function () use ($id): ?Notice {
                /** @var Notice|null $locked */
                $locked = Notice::query()->whereKey($id)->lockForUpdate()->first();

                if ($locked === null || $locked->notified_at !== null || ! $locked->isLive()) {
                    return null;
                }

                $locked->forceFill(['notified_at' => now()])->save();

                activity('audit')
                    ->performedOn($locked)
                    ->causedBy($locked->created_by)
                    ->event('published')
                    ->withProperties(['audience_type' => $locked->audience_type->value])
                    ->log('Notice published: '.$locked->title);

                return $locked;
            });

            if ($published !== null) {
                NoticePosted::dispatch($published);
            }
        }
    }
}
