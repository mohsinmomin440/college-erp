<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| College ERP defaults
|--------------------------------------------------------------------------
| Defaults for thresholds, grades, fines and formats. Every key can be
| overridden at runtime from the `settings` table (Settings UI) and is read
| via setting('attendance.min_percent') / SettingsService::get().
| Money values are integer paise.
*/

return [
    'college' => [
        'name' => env('APP_NAME', 'College ERP'),
        'short_name' => 'ERP',
        'address' => '',
        'phone' => '',
        'email' => '',
        'website' => '',
        'logo_upload_id' => null,
    ],

    'attendance' => [
        'min_percent' => 75,
        'warn_buffer' => 5,
        'edit_window_hours' => 48,
        'leave_counts_as_present' => true,
        'late_counts_as_present' => true,
        'alert_cooldown_days' => 7,
        'qr_token_ttl_seconds' => 60,
        // Not in roadmap Appendix B (see DECISIONS, Phase 3):
        'allow_sunday' => false,          // mark attendance on Sundays
        'qr_window_minutes' => 15,        // QR scans accepted from this long before the period starts until this long after it ends
    ],

    'fees' => [
        'fine_per_day_paise' => 1000,
        'grace_days' => 3,
        'max_fine_paise' => 500000,
        'reminder_days_before' => 3,
        'online_expiry_minutes' => 30,   // abandoned online orders are closed after this
    ],

    'exams' => [
        'atkt_limit' => 2,
        'block_hall_ticket_if_defaulter' => true,
        'revaluation_window_days' => 15,
    ],

    'certificates' => [
        'tc_deactivate_after_days' => 0,
    ],

    'leave' => [
        'backdate_days' => 7,
    ],

    'risk' => [
        'attendance' => 40,
        'failed_subject' => 30,
        'fee_overdue' => 20,
        'pending_assignments' => 10,
        'high' => 50,
        'medium' => 30,
    ],

    // percent_min => [grade, points]
    'grades' => [
        90 => ['O', 10], 80 => ['A+', 9], 70 => ['A', 8], 60 => ['B+', 7],
        55 => ['B', 6], 50 => ['C', 5], 40 => ['P', 4], 0 => ['F', 0],
    ],

    'timezone' => 'Asia/Kolkata',

    'supported_locales' => [
        'en' => 'English',
        'gu' => 'ગુજરાતી',
    ],

    'formats' => [
        'date' => 'd-m-Y',
        'datetime' => 'd-m-Y h:i A',
        'currency_symbol' => '₹',
        'sequence_padding' => 4,
    ],

    'ui' => [
        'per_page_options' => [10, 25, 50, 100],
        'default_per_page' => 25,
    ],

    'security' => [
        // Roadmap 5.3-E: TOTP is mandatory for these roles.
        'two_factor_roles' => ['super-admin', 'admin', 'accountant'],
        'invite_ttl_hours' => 48,
        'password_history' => 3,
        'login_max_attempts_per_minute' => 5, // per login_id + IP
        'lockout_after_failures' => 10,       // per login_id, any IP
        'lockout_minutes' => 15,
        'two_factor_challenge_ttl_minutes' => 5,
        'recovery_codes' => 8,
    ],

    'staff' => [
        'employee_code_key' => 'employee',
        'employee_code_prefix' => 'EMP', // EMP-{YY}-{0001}
    ],

    'import' => [
        'max_rows' => 1000,
        'max_file_kb' => 2048,
    ],

    'academic' => [
        // Set from the Settings UI once academic years exist (Phase 1).
        'current_year_id' => null,
        'current_semester_id' => null,
    ],

    'backup' => [
        'mysqldump_path' => env('MYSQLDUMP_PATH', 'mysqldump'),
        'keep_days' => 14,
    ],
];
