<?php

declare(strict_types=1);

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/** User-configurable notification categories (Module 12 / Phase 6A §3.4). */
enum NotificationCategory: string
{
    use HasOptions;

    case Notices = 'notices';
    case Attendance = 'attendance';
    case Leave = 'leave';
    case Fees = 'fees';
    case Exams = 'exams';
    case Certificates = 'certificates';

    public function label(): string
    {
        return match ($this) {
            self::Notices => 'Notices',
            self::Attendance => 'Attendance',
            self::Leave => 'Leave',
            self::Fees => 'Fees',
            self::Exams => 'Exams & results',
            self::Certificates => 'Certificates',
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Notices => 'indigo',
            self::Attendance => 'amber',
            self::Leave => 'sky',
            self::Fees => 'emerald',
            self::Exams => 'indigo',
            self::Certificates => 'slate',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Notices => 'New college, department, course, or class notices (off by default to avoid mass mail).',
            self::Attendance => 'Attendance shortage alerts when subject attendance drops below the minimum.',
            self::Leave => 'Leave approval and rejection decisions.',
            self::Fees => 'Fee payment receipts and upcoming installment reminders.',
            self::Exams => 'Exam results published and revaluation decisions.',
            self::Certificates => 'Certificate issuance notifications.',
        };
    }

    /** Notices email defaults off to avoid mass mail; all other categories default on. */
    public function defaultMailEnabled(): bool
    {
        return $this !== self::Notices;
    }
}
