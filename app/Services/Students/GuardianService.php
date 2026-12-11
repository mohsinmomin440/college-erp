<?php

declare(strict_types=1);

namespace App\Services\Students;

use App\DTOs\GuardianData;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Models\Guardian;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * Parents (roadmap 5.3-D): keyed by phone. If a guardian with the phone exists
 * the student is linked to it (siblings share one parent login); otherwise a
 * guardian and a parent account are created. Parents never register themselves.
 */
final class GuardianService
{
    /**
     * Link $student to the guardian for $data. Returns the guardian and whether
     * a new parent account was created (it then needs an invite).
     *
     * @return array{0: Guardian, 1: bool}
     */
    public function link(Student $student, GuardianData $data): array
    {
        $guardian = Guardian::withTrashed()->where('phone', $data->phone)->lockForUpdate()->first();
        $newAccount = false;

        if ($guardian === null) {
            [$user, $newAccount] = $this->parentAccount($data);
            $guardian = Guardian::query()->create([
                'user_id' => $user->id,
                'name' => $data->name,
                'relation' => $data->relation,
                'phone' => $data->phone,
                'email' => $data->email,
                'occupation' => $data->occupation,
            ]);
        } else {
            if ($guardian->trashed()) {
                $guardian->restore();
            }

            // An existing guardian keeps their details; only empty ones are filled.
            $guardian->fill(array_filter(['email' => $guardian->email ?? $data->email, 'occupation' => $guardian->occupation ?? $data->occupation]))->save();

            if ($guardian->user_id === null) {
                [$user, $newAccount] = $this->parentAccount($data);
                $guardian->forceFill(['user_id' => $user->id])->save();
            }
        }

        $isPrimary = ! $student->guardians()->wherePivot('is_primary', true)->exists();
        $student->guardians()->syncWithoutDetaching([$guardian->id => ['is_primary' => $isPrimary]]);

        return [$guardian, $newAccount];
    }

    /**
     * The parent login for this phone: an existing account with the same phone
     * (e.g. a staff member who is also a parent) gets the parent role; otherwise
     * a new invited account with login ID = phone.
     *
     * @return array{0: User, 1: bool}
     */
    private function parentAccount(GuardianData $data): array
    {
        $user = User::query()->where('phone', $data->phone)->orWhere('login_id', $data->phone)->first();
        $created = false;

        if ($user === null) {
            $emailFree = $data->email !== null && ! User::withTrashed()->where('email', $data->email)->exists();
            $user = User::query()->create([
                'name' => $data->name,
                'email' => $emailFree ? $data->email : null,
                'phone' => $data->phone,
                'login_id' => $data->phone,
                'password' => Str::random(64),
                'status' => UserStatus::Invited,
                'must_change_password' => false,
            ]);
            $created = true;
        }

        $user->assignRole(RoleName::Parent->value);

        return [$user, $created];
    }
}
