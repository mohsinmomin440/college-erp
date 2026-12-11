<?php

declare(strict_types=1);

namespace App\Services\Academic;

use App\Enums\SessionStatus;
use App\Exceptions\Domain\AcademicSetupException;
use App\Models\AcademicYear;
use App\Models\AttendanceSession;
use App\Models\User;
use App\Services\Core\SettingsService;
use Illuminate\Support\Facades\DB;

/**
 * "Set current" for academic years (Module 3: only one current year).
 * The flag lives on academic_years (unique generated column) and is mirrored to
 * the academic.current_year_id setting that AcademicContext reads.
 */
final class AcademicYearService
{
    public function __construct(private readonly SettingsService $settings) {}

    /**
     * @throws AcademicSetupException
     */
    public function setCurrent(AcademicYear $year, User $actor): AcademicYear
    {
        return DB::transaction(function () use ($year, $actor): AcademicYear {
            /** @var AcademicYear $year */
            $year = AcademicYear::query()->whereKey($year->getKey())->lockForUpdate()->firstOrFail();
            $previous = AcademicYear::query()->where('is_current', true)->lockForUpdate()->first();

            if ($previous?->is($year)) {
                return $year;
            }

            if (! $year->is_active) {
                throw new AcademicSetupException('An inactive academic year cannot be made current. Activate it first.');
            }

            if (($blockers = $this->changeBlockers($previous)) !== []) {
                throw new AcademicSetupException('The current year cannot be changed yet: '.implode('; ', $blockers).'.');
            }

            // Clear the old flag first: the unique index allows only one current row.
            $previous?->forceFill(['is_current' => false])->save();
            $year->forceFill(['is_current' => true])->save();
            $this->settings->set('academic.current_year_id', $year->id);

            activity('audit')->causedBy($actor)->performedOn($year)->event('set_current')
                ->withProperties(['previous_year_id' => $previous?->id])
                ->log('Academic year set as current: '.$year->name);

            return $year;
        });
    }

    /**
     * Reasons the current year cannot change yet. Module 3 edge case "changing the
     * current year while attendance sessions are open": filled in with Phase 3.
     *
     * @return list<string>
     */
    public function changeBlockers(?AcademicYear $current): array
    {
        if ($current === null) {
            return [];
        }

        $open = AttendanceSession::query()->where('status', SessionStatus::Open)->whereNull('submitted_at')
            ->whereHas('allocation', fn ($q) => $q->where('academic_year_id', $current->id))->count();

        return $open > 0 ? [$open.' attendance session(s) of '.$current->name.' are started but not submitted'] : [];
    }
}
