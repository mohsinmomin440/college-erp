<?php

declare(strict_types=1);

namespace App\Services\Accounts;

use App\Enums\EmploymentStatus;
use App\Enums\ExamStatus;
use App\Enums\MarkStatus;
use App\Enums\RoleName;
use App\Enums\SessionStatus;
use App\Enums\UserStatus;
use App\Events\StaffInvited;
use App\Exceptions\Domain\LastSuperAdminException;
use App\Exceptions\Domain\StaffActionNotAllowedException;
use App\Models\AttendanceSession;
use App\Models\MarkSheet;
use App\Models\User;
use App\Services\Auth\AuthAuditService;
use App\Services\Auth\PasswordResetService;
use App\Services\Auth\SessionService;
use Illuminate\Support\Facades\DB;

/**
 * Account lifecycle actions available to Admin/HOD (roadmap 5.3-B.4).
 * Deactivation never deletes: status → inactive, sessions + tokens revoked.
 */
final class AccountService
{
    public function __construct(
        private readonly SessionService $sessions,
        private readonly AuthAuditService $audit,
        private readonly PasswordResetService $resets,
    ) {}

    public function deactivate(User $user, User $actor): void
    {
        if ($user->is($actor)) {
            throw new StaffActionNotAllowedException('You cannot deactivate your own account.');
        }

        $blockers = $this->deactivationBlockers($user);

        if ($blockers !== []) {
            throw new StaffActionNotAllowedException('Cannot deactivate: '.implode('; ', $blockers));
        }

        DB::transaction(function () use ($user, $actor): void {
            $locked = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            if ($locked->isSuperAdmin() && $this->activeSuperAdminCount() <= 1) {
                throw new LastSuperAdminException;
            }

            $user->forceFill(['status' => UserStatus::Inactive])->save();
            $user->faculty()->update(['status' => EmploymentStatus::Inactive->value]);
            $this->audit->record('deactivated', 'Account deactivated', $user, $actor);
        });

        $this->sessions->revokeAll($user, tokens: true);
    }

    public function reactivate(User $user, User $actor): void
    {
        if ($user->status === UserStatus::Active || $user->status === UserStatus::Invited) {
            return;
        }

        DB::transaction(function () use ($user, $actor): void {
            // Never set a password (invite not accepted) → back to invited so the invite flow still applies.
            $user->forceFill([
                'status' => $user->passwordHistories()->exists() ? UserStatus::Active : UserStatus::Invited,
            ])->save();
            $user->faculty()->update(['status' => EmploymentStatus::Active->value]);
            $this->audit->record('reactivated', 'Account reactivated', $user, $actor);
        });
    }

    public function resendInvite(User $user, User $actor): void
    {
        if ($user->status !== UserStatus::Invited) {
            throw new StaffActionNotAllowedException('Only accounts that have not accepted their invite can be re-invited.');
        }

        $this->audit->record('invite_resent', 'Invitation resent', $user, $actor);
        StaffInvited::dispatch($user);
    }

    /** Admin "reset password": email a reset link; a password is never set or emailed by an admin. */
    public function sendPasswordReset(User $user, User $actor): void
    {
        if ($user->status !== UserStatus::Active || $user->email === null) {
            throw new StaffActionNotAllowedException('A reset link can only be sent to an active account with an email address.');
        }

        $this->resets->sendLink($user->email);
        $this->audit->record('password_reset_sent', 'Password reset link sent by staff', $user, $actor);
    }

    /**
     * Reasons the account cannot be deactivated yet (Module 4). Open attendance
     * sessions and unverified marks are added here when those modules exist (Phases 3 and 5).
     *
     * @return list<string>
     */
    public function deactivationBlockers(User $user): array
    {
        $facultyId = $user->faculty()->value('id');
        $blockers = [];

        if ($facultyId !== null) {
            $pending = AttendanceSession::query()->where('marked_by', $facultyId)
                ->where('status', SessionStatus::Open)->whereNull('submitted_at')->count();

            if ($pending > 0) {
                $blockers[] = $pending.' attendance session(s) started but not submitted';
            }

            $unverifiedMarks = MarkSheet::query()
                ->whereIn('status', [MarkStatus::Draft, MarkStatus::Submitted, MarkStatus::Returned])
                ->whereHas('exam', fn ($q) => $q->whereIn('status', [ExamStatus::MarksEntry, ExamStatus::Verification]))
                ->whereExists(function ($q) use ($facultyId): void {
                    $q->selectRaw('1')
                        ->from('subject_allocations as sa')
                        ->join('exams as e', 'e.academic_year_id', '=', 'sa.academic_year_id')
                        ->whereColumn('e.id', 'mark_sheets.exam_id')
                        ->whereColumn('sa.subject_id', 'mark_sheets.subject_id')
                        ->whereColumn('sa.division_id', 'mark_sheets.division_id')
                        ->where('sa.faculty_id', $facultyId);
                })
                ->count();

            if ($unverifiedMarks > 0) {
                $blockers[] = $unverifiedMarks.' unverified mark sheet(s)';
            }
        }

        return $blockers;
    }

    public function activeSuperAdminCount(): int
    {
        return User::role(RoleName::SuperAdmin->value)->where('status', UserStatus::Active->value)->count();
    }
}
