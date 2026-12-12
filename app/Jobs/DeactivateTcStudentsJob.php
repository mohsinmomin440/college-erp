<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\CertificateRequest;
use App\Models\User;
use App\Services\Accounts\AccountService;
use App\Services\Core\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Daily job (01:30): deactivate accounts of students whose TC was issued and
 * leaving_date + certificates.tc_deactivate_after_days <= today (§5.2). Idempotent.
 */
final class DeactivateTcStudentsJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(AccountService $accounts, SettingsService $settings): void
    {
        $graceDays = max(0, $settings->int('certificates.tc_deactivate_after_days', 0));
        $cutoffDate = today()->subDays($graceDays)->toDateString();

        $fallbackActor = User::role([RoleName::SuperAdmin->value, RoleName::Admin->value])
            ->where('status', UserStatus::Active)
            ->first();

        CertificateRequest::query()
            ->with(['student.user', 'decider'])
            ->where('type', CertificateType::Tc)
            ->where('status', CertificateStatus::Issued)
            ->whereNotNull('leaving_date')
            ->whereDate('leaving_date', '<=', $cutoffDate)
            ->whereHas('student.user', fn ($q) => $q->where('status', '!=', UserStatus::Inactive->value))
            ->orderBy('id')
            ->chunkById(100, function ($certificates) use ($accounts, $fallbackActor): void {
                foreach ($certificates as $certificate) {
                    $studentUser = $certificate->student->user;

                    if ($studentUser->status === UserStatus::Inactive) {
                        continue;
                    }

                    $actor = $certificate->decider ?? $fallbackActor;

                    if ($actor === null || $actor->is($studentUser)) {
                        continue;
                    }

                    $accounts->deactivate($studentUser, $actor);
                }
            });
    }
}
