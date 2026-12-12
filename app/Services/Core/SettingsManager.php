<?php

declare(strict_types=1);

namespace App\Services\Core;

use App\Contracts\FileScanner;
use App\Exceptions\Domain\SettingsException;
use App\Mail\TestMail;
use App\Models\Setting;
use App\Models\Upload;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Validated, transactional settings persistence, logo management, defaults reset,
 * and old -> new audit logging (Phase 6C §5.1).
 */
final class SettingsManager
{
    public const MAX_LOGO_BYTES = 1024 * 1024;

    /** @var array<string, list<string>> */
    public const ALLOWED_LOGO_MIMES = [
        'png' => ['image/png'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
    ];

    /**
     * Allowed keys grouped by UI tab, mapped to expected scalar type.
     *
     * @var array<string, array<string, 'string'|'int'|'bool'>>
     */
    public const TAB_SCHEMA = [
        'college' => [
            'college.name' => 'string',
            'college.short_name' => 'string',
            'college.address' => 'string',
            'college.phone' => 'string',
            'college.email' => 'string',
            'college.website' => 'string',
        ],
        'attendance' => [
            'attendance.min_percent' => 'int',
            'attendance.warn_buffer' => 'int',
            'attendance.edit_window_hours' => 'int',
            'attendance.leave_counts_as_present' => 'bool',
            'attendance.late_counts_as_present' => 'bool',
            'attendance.alert_cooldown_days' => 'int',
            'attendance.allow_sunday' => 'bool',
            'attendance.qr_token_ttl_seconds' => 'int',
            'attendance.qr_window_minutes' => 'int',
        ],
        'fees' => [
            'fees.fine_per_day_paise' => 'int',
            'fees.grace_days' => 'int',
            'fees.max_fine_paise' => 'int',
            'fees.reminder_days_before' => 'int',
            'fees.online_expiry_minutes' => 'int',
        ],
        'exams' => [
            'exams.atkt_limit' => 'int',
            'exams.block_hall_ticket_if_defaulter' => 'bool',
            'exams.revaluation_window_days' => 'int',
            'certificates.tc_deactivate_after_days' => 'int',
            'leave.backdate_days' => 'int',
        ],
        'risk' => [
            'risk.attendance' => 'int',
            'risk.failed_subject' => 'int',
            'risk.fee_overdue' => 'int',
            'risk.pending_assignments' => 'int',
            'risk.high' => 'int',
            'risk.medium' => 'int',
        ],
    ];

    public function __construct(
        private readonly SettingsService $settings,
        private readonly UploadService $uploads,
        private readonly FileScanner $scanner,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function currentTabValues(string $tab): array
    {
        $schema = self::TAB_SCHEMA[$tab] ?? null;

        if ($schema === null) {
            throw new SettingsException("Unknown settings tab [{$tab}].");
        }

        $values = [];

        foreach ($schema as $key => $type) {
            $values[$key] = $this->castValue($type, $this->settings->get($key));
        }

        return $values;
    }

    /**
     * @param  array<string, mixed>  $values
     * @return list<string> changed keys
     *
     * @throws SettingsException
     */
    public function saveTab(string $tab, array $values, User $actor): array
    {
        $this->assertAuthorized($actor);

        $schema = self::TAB_SCHEMA[$tab] ?? null;

        if ($schema === null) {
            throw new SettingsException("Unknown settings tab [{$tab}].");
        }

        $normalized = [];

        foreach ($schema as $key => $type) {
            if (! array_key_exists($key, $values)) {
                throw new SettingsException("Missing required setting [{$key}].");
            }

            $normalized[$key] = $this->castValue($type, $values[$key]);
        }

        $this->validateTabConstraints($tab, $normalized);

        $changed = [];

        DB::transaction(function () use ($normalized, $schema, $actor, &$changed): void {
            foreach ($normalized as $key => $newValue) {
                $oldValue = $this->castValue($schema[$key], $this->settings->get($key));

                if ($oldValue === $newValue) {
                    continue;
                }

                $this->settings->set($key, $newValue);
                $setting = Setting::query()->where('key', $key)->firstOrFail();

                activity('audit')
                    ->performedOn($setting)
                    ->causedBy($actor)
                    ->event('updated')
                    ->withProperties([
                        'old' => [$key => $oldValue],
                        'attributes' => [$key => $newValue],
                    ])
                    ->log("Updated setting {$key}");

                $changed[] = $key;
            }
        });

        return $changed;
    }

    /**
     * @return list<string> reset keys
     *
     * @throws SettingsException
     */
    public function resetTab(string $tab, User $actor): array
    {
        $this->assertAuthorized($actor);

        $schema = self::TAB_SCHEMA[$tab] ?? null;

        if ($schema === null) {
            throw new SettingsException("Unknown settings tab [{$tab}].");
        }

        $keys = array_keys($schema);

        if ($tab === 'college') {
            $keys[] = 'college.logo_upload_id';
        }

        $oldUpload = null;
        $resetKeys = [];

        DB::transaction(function () use ($tab, $keys, $schema, $actor, &$oldUpload, &$resetKeys): void {
            $existingRows = Setting::query()->whereIn('key', $keys)->get()->keyBy('key');

            if ($existingRows->isEmpty()) {
                return;
            }

            $oldProps = [];
            $newProps = [];

            foreach ($existingRows as $key => $row) {
                $default = config('erp.'.$key);
                $type = $schema[$key] ?? 'int';
                $oldVal = $key === 'college.logo_upload_id' ? $row->value : $this->castValue($type, $row->value);
                $newVal = $key === 'college.logo_upload_id' ? $default : $this->castValue($type, $default);

                if ($oldVal === $newVal) {
                    continue;
                }

                $oldProps[$key] = $oldVal;
                $newProps[$key] = $newVal;
                $resetKeys[] = $key;
            }

            if ($tab === 'college') {
                $logoRow = $existingRows->get('college.logo_upload_id');
                $logoId = $logoRow instanceof Setting && is_numeric($logoRow->value) ? (int) $logoRow->value : 0;

                if ($logoId > 0) {
                    $oldUpload = Upload::query()->find($logoId);
                }
            }

            Setting::query()->whereIn('key', $keys)->delete();
            $this->settings->flush();

            if ($oldProps !== []) {
                activity('audit')
                    ->causedBy($actor)
                    ->event('reset')
                    ->withProperties([
                        'old' => $oldProps,
                        'attributes' => $newProps,
                    ])
                    ->log("Reset {$tab} settings to defaults");
            }
        });

        if ($oldUpload instanceof Upload) {
            $this->uploads->deleteFiles($oldUpload);
            $oldUpload->delete();
        }

        return $resetKeys;
    }

    /**
     * @throws SettingsException
     */
    public function updateLogo(UploadedFile $file, User $actor): Upload
    {
        $this->assertAuthorized($actor);
        $this->validateLogo($file);

        $stored = null;
        $oldUpload = null;

        try {
            $result = DB::transaction(function () use ($file, $actor, &$oldUpload, &$stored): Upload {
                $oldId = $this->settings->int('college.logo_upload_id');

                if ($oldId > 0) {
                    $oldUpload = Upload::query()->find($oldId);
                }

                $stored = $this->uploads->store($file, 'college/logo', null, $actor->getKey());
                $this->settings->set('college.logo_upload_id', $stored->id);
                $setting = Setting::query()->where('key', 'college.logo_upload_id')->firstOrFail();

                activity('audit')
                    ->performedOn($setting)
                    ->causedBy($actor)
                    ->event('updated')
                    ->withProperties([
                        'old' => ['college.logo_upload_id' => $oldId > 0 ? $oldId : null],
                        'attributes' => ['college.logo_upload_id' => $stored->id],
                    ])
                    ->log('Updated college logo');

                return $stored;
            });
        } catch (Throwable $e) {
            if ($stored instanceof Upload) {
                $this->uploads->deleteFiles($stored);
            }

            throw $e;
        }

        if ($oldUpload instanceof Upload) {
            $this->uploads->deleteFiles($oldUpload);
            $oldUpload->delete();
        }

        return $result;
    }

    /**
     * @throws SettingsException
     */
    public function removeLogo(User $actor): void
    {
        $this->assertAuthorized($actor);

        $oldUpload = null;

        DB::transaction(function () use ($actor, &$oldUpload): void {
            $oldId = $this->settings->int('college.logo_upload_id');

            if ($oldId <= 0) {
                return;
            }

            $oldUpload = Upload::query()->find($oldId);
            $this->settings->forget('college.logo_upload_id');

            activity('audit')
                ->causedBy($actor)
                ->event('updated')
                ->withProperties([
                    'old' => ['college.logo_upload_id' => $oldId],
                    'attributes' => ['college.logo_upload_id' => null],
                ])
                ->log('Removed college logo');
        });

        if ($oldUpload instanceof Upload) {
            $this->uploads->deleteFiles($oldUpload);
            $oldUpload->delete();
        }
    }

    /**
     * @throws SettingsException
     */
    public function sendTestEmail(string $recipient, User $actor): void
    {
        $this->assertAuthorized($actor);
        $email = trim($recipient);

        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new SettingsException('Enter a valid recipient email address.');
        }

        $collegeName = trim((string) $this->settings->get('college.name', config('erp.college.name', config('app.name'))));

        Mail::to($email)->queue(new TestMail(
            triggeredBy: $actor->name,
            collegeName: $collegeName !== '' ? $collegeName : (string) config('app.name'),
            sentAt: now()->format((string) config('erp.formats.datetime')),
        ));

        activity('audit')
            ->causedBy($actor)
            ->event('test_email')
            ->withProperties(['recipient' => $email])
            ->log('Dispatched test email');
    }

    private function assertAuthorized(User $actor): void
    {
        if (! $actor->can('settings.manage')) {
            throw new SettingsException('You are not authorized to manage system settings.');
        }
    }

    private function validateLogo(UploadedFile $file): void
    {
        if ((int) $file->getSize() > self::MAX_LOGO_BYTES) {
            throw new SettingsException('College logo must not exceed 1 MB.');
        }

        $ext = strtolower($file->getClientOriginalExtension());
        $mime = strtolower((string) $file->getMimeType());
        $allowed = self::ALLOWED_LOGO_MIMES[$ext] ?? null;

        if ($allowed === null || ! in_array($mime, $allowed, true)) {
            throw new SettingsException('College logo must be a valid PNG or JPG image.');
        }

        if (! $this->scanner->scan($file)) {
            throw new SettingsException('College logo failed security scan.');
        }
    }

    private function castValue(string $type, mixed $value): string|int|bool
    {
        return match ($type) {
            'int' => is_numeric($value) ? (int) $value : 0,
            'bool' => filter_var($value, FILTER_VALIDATE_BOOL),
            default => trim((string) $value),
        };
    }

    /**
     * @param  array<string, string|int|bool>  $v
     *
     * @throws SettingsException
     */
    private function validateTabConstraints(string $tab, array $v): void
    {
        match ($tab) {
            'college' => $this->validateCollege($v),
            'attendance' => $this->validateAttendance($v),
            'fees' => $this->validateFees($v),
            'exams' => $this->validateExams($v),
            'risk' => $this->validateRisk($v),
            default => null,
        };
    }

    /** @param  array<string, string|int|bool>  $v */
    private function validateCollege(array $v): void
    {
        if ($v['college.name'] === '') {
            throw new SettingsException('College name is required.');
        }

        if ($v['college.short_name'] === '') {
            throw new SettingsException('Short name is required.');
        }

        $email = (string) $v['college.email'];

        if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new SettingsException('Enter a valid college contact email.');
        }

        $website = (string) $v['college.website'];

        if ($website !== '' && filter_var($website, FILTER_VALIDATE_URL) === false) {
            throw new SettingsException('Enter a valid website URL (including https://).');
        }
    }

    /** @param  array<string, string|int|bool>  $v */
    private function validateAttendance(array $v): void
    {
        $min = (int) $v['attendance.min_percent'];
        $warn = (int) $v['attendance.warn_buffer'];

        if ($min < 1 || $min > 100) {
            throw new SettingsException('Minimum attendance percentage must be between 1 and 100.');
        }

        if ($warn < 0 || $warn > 50 || ($min + $warn) > 100) {
            throw new SettingsException('Warning buffer must be between 0 and 50, and minimum + buffer must not exceed 100.');
        }

        if ((int) $v['attendance.edit_window_hours'] < 0 || (int) $v['attendance.edit_window_hours'] > 720) {
            throw new SettingsException('Edit window hours must be between 0 and 720.');
        }

        if ((int) $v['attendance.alert_cooldown_days'] < 1 || (int) $v['attendance.alert_cooldown_days'] > 90) {
            throw new SettingsException('Alert cooldown days must be between 1 and 90.');
        }

        if ((int) $v['attendance.qr_token_ttl_seconds'] < 15 || (int) $v['attendance.qr_token_ttl_seconds'] > 600) {
            throw new SettingsException('QR token TTL must be between 15 and 600 seconds.');
        }

        if ((int) $v['attendance.qr_window_minutes'] < 0 || (int) $v['attendance.qr_window_minutes'] > 120) {
            throw new SettingsException('QR scan window must be between 0 and 120 minutes.');
        }
    }

    /** @param  array<string, string|int|bool>  $v */
    private function validateFees(array $v): void
    {
        $fine = (int) $v['fees.fine_per_day_paise'];
        $max = (int) $v['fees.max_fine_paise'];

        if ($fine < 0 || $max < 0) {
            throw new SettingsException('Fee fine amounts cannot be negative.');
        }

        if ($max > 0 && $max < $fine) {
            throw new SettingsException('Maximum fine cannot be less than daily fine.');
        }

        if ((int) $v['fees.grace_days'] < 0 || (int) $v['fees.grace_days'] > 90) {
            throw new SettingsException('Grace days must be between 0 and 90.');
        }

        if ((int) $v['fees.reminder_days_before'] < 0 || (int) $v['fees.reminder_days_before'] > 60) {
            throw new SettingsException('Reminder days before due date must be between 0 and 60.');
        }

        if ((int) $v['fees.online_expiry_minutes'] < 5 || (int) $v['fees.online_expiry_minutes'] > 1440) {
            throw new SettingsException('Online order expiry must be between 5 and 1440 minutes.');
        }
    }

    /** @param  array<string, string|int|bool>  $v */
    private function validateExams(array $v): void
    {
        if ((int) $v['exams.atkt_limit'] < 0 || (int) $v['exams.atkt_limit'] > 10) {
            throw new SettingsException('ATKT limit must be between 0 and 10.');
        }

        if ((int) $v['exams.revaluation_window_days'] < 0 || (int) $v['exams.revaluation_window_days'] > 90) {
            throw new SettingsException('Revaluation window must be between 0 and 90 days.');
        }

        if ((int) $v['certificates.tc_deactivate_after_days'] < 0 || (int) $v['certificates.tc_deactivate_after_days'] > 365) {
            throw new SettingsException('TC deactivation grace days must be between 0 and 365.');
        }

        if ((int) $v['leave.backdate_days'] < 0 || (int) $v['leave.backdate_days'] > 90) {
            throw new SettingsException('Leave backdate limit must be between 0 and 90 days.');
        }
    }

    /** @param  array<string, string|int|bool>  $v */
    private function validateRisk(array $v): void
    {
        $weights = [
            (int) $v['risk.attendance'],
            (int) $v['risk.failed_subject'],
            (int) $v['risk.fee_overdue'],
            (int) $v['risk.pending_assignments'],
        ];

        foreach ($weights as $w) {
            if ($w < 0 || $w > 100) {
                throw new SettingsException('Risk weights must be between 0 and 100.');
            }
        }

        if (array_sum($weights) !== 100) {
            throw new SettingsException('The four risk weights must sum to exactly 100.');
        }

        $high = (int) $v['risk.high'];
        $medium = (int) $v['risk.medium'];

        if ($high < 1 || $high > 100 || $medium < 0 || $medium > 99 || $high <= $medium) {
            throw new SettingsException('Risk thresholds must satisfy 0 ≤ Medium < High ≤ 100.');
        }
    }
}
