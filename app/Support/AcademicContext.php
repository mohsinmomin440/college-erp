<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\Core\SettingsService;
use Illuminate\Contracts\Session\Session;

/**
 * The academic year / semester the current request works in.
 *
 * Default comes from settings (academic.current_year_id / current_semester_id).
 * An Admin can switch the year for their own session (stored in the session),
 * so viewing an old year never changes the college-wide default.
 * Academic years are created in Phase 1; until then both ids are null.
 */
final class AcademicContext
{
    public const SESSION_YEAR = 'academic_context.year_id';

    public const SESSION_SEMESTER = 'academic_context.semester_id';

    public function __construct(
        private readonly SettingsService $settings,
        private readonly ?Session $session = null,
    ) {}

    public function yearId(): ?int
    {
        return $this->fromSession(self::SESSION_YEAR) ?? $this->fromSettings('academic.current_year_id');
    }

    public function semesterId(): ?int
    {
        return $this->fromSession(self::SESSION_SEMESTER) ?? $this->fromSettings('academic.current_semester_id');
    }

    public function hasYear(): bool
    {
        return $this->yearId() !== null;
    }

    /** True when the user is looking at a year other than the college default. */
    public function isOverridden(): bool
    {
        return $this->fromSession(self::SESSION_YEAR) !== null;
    }

    /** Switch for this session only (Admin "Academic Year ▾" switcher). */
    public function switchTo(int $yearId, ?int $semesterId = null): void
    {
        $this->session?->put(self::SESSION_YEAR, $yearId);

        if ($semesterId === null) {
            $this->session?->forget(self::SESSION_SEMESTER);
        } else {
            $this->session?->put(self::SESSION_SEMESTER, $semesterId);
        }
    }

    public function reset(): void
    {
        $this->session?->forget([self::SESSION_YEAR, self::SESSION_SEMESTER]);
    }

    private function fromSession(string $key): ?int
    {
        $value = $this->session?->get($key);

        return is_numeric($value) ? (int) $value : null;
    }

    private function fromSettings(string $key): ?int
    {
        $value = $this->settings->get($key);

        return is_numeric($value) ? (int) $value : null;
    }
}
