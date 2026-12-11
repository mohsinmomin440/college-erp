<?php

declare(strict_types=1);

namespace App\Support\Authorization;

use App\Enums\RoleName;

/**
 * Single source of the permission matrix (roadmap 5.4). Used by the seeder,
 * the Roles UI (grouped checkboxes) and tests. Scope differences in the matrix
 * ("dept", "allocated", "own", "children") are enforced by visibleTo scopes and
 * Policies, not by separate permissions.
 */
final class PermissionMatrix
{
    /**
     * Permission groups for the UI: group label => [permission => description].
     *
     * @return array<string, array<string, string>>
     */
    public static function groups(): array
    {
        return [
            'System' => [
                'settings.manage' => 'Manage settings',
                'roles.manage' => 'Manage roles & permissions',
                'audit.view' => 'View audit log',
            ],
            'Academics' => [
                'academic.manage' => 'Manage academic setup',
                'academic.view' => 'View academic setup',
            ],
            'People' => [
                'staff.manage' => 'Manage staff',
                'students.manage' => 'Manage students',
                'students.view' => 'View students',
                'admissions.approve' => 'Approve admissions',
            ],
            'Timetable & attendance' => [
                'timetable.manage' => 'Manage timetable',
                'timetable.view' => 'View timetable',
                'attendance.mark' => 'Mark attendance',
                'attendance.override' => 'Override locked attendance',
                'attendance.view' => 'View attendance',
                'leave.apply' => 'Apply for leave',
                'leave.approve' => 'Approve leave',
            ],
            'Fees' => [
                'fees.structure.manage' => 'Manage fee structures',
                'fees.structure.view' => 'View fee structures',
                'fees.collect' => 'Collect fees',
                'fees.refund.request' => 'Request refunds',
                'fees.refund.approve' => 'Approve refunds',
                'fees.concession.approve' => 'Approve concessions',
                'fees.view' => 'View fees',
                'fees.pay' => 'Pay fees online',
            ],
            'Exams & results' => [
                'exams.manage' => 'Manage exams',
                'exams.view' => 'View exams',
                'marks.enter' => 'Enter marks',
                'marks.verify' => 'Verify marks',
                'results.publish' => 'Publish results',
                'results.view' => 'View results',
            ],
            'Communication' => [
                'notices.manage' => 'Manage notices',
                'notices.view' => 'View notices',
                'assignments.manage' => 'Manage assignments',
                'assignments.submit' => 'Submit assignments',
                'assignments.view' => 'View assignments',
                'certificates.approve' => 'Approve certificates',
                'certificates.request' => 'Request certificates',
            ],
            'Reports' => [
                'reports.view' => 'View reports',
                'reports.export' => 'Export reports',
            ],
        ];
    }

    /** @return list<string> */
    public static function all(): array
    {
        return array_merge(...array_map(array_keys(...), array_values(self::groups())));
    }

    /**
     * Permissions per system role.
     *
     * @return array<string, list<string>>
     */
    public static function roles(): array
    {
        $admin = [
            'audit.view', 'academic.manage', 'academic.view', 'staff.manage',
            'students.manage', 'students.view', 'admissions.approve',
            'timetable.manage', 'timetable.view', 'attendance.override', 'attendance.view', 'leave.approve',
            'fees.structure.manage', 'fees.structure.view', 'fees.refund.approve', 'fees.concession.approve', 'fees.view',
            'exams.manage', 'exams.view', 'results.publish', 'results.view',
            'notices.manage', 'notices.view', 'certificates.approve', 'reports.view', 'reports.export',
        ];

        return [
            RoleName::SuperAdmin->value => ['settings.manage', 'roles.manage', ...$admin],
            RoleName::Admin->value => $admin,
            RoleName::Hod->value => [
                'academic.view', 'staff.manage', 'students.view', 'timetable.manage', 'timetable.view',
                'attendance.override', 'attendance.view', 'leave.approve', 'exams.manage', 'exams.view',
                'marks.verify', 'results.view', 'notices.manage', 'notices.view', 'reports.view', 'reports.export',
            ],
            RoleName::Faculty->value => [
                'academic.view', 'students.view', 'timetable.view', 'attendance.mark', 'attendance.view',
                'leave.apply', 'leave.approve', 'marks.enter', 'results.view', 'notices.manage', 'notices.view',
                'assignments.manage', 'reports.view',
            ],
            RoleName::Accountant->value => [
                'students.view', 'fees.structure.view', 'fees.collect', 'fees.refund.request', 'fees.view',
                'reports.view', 'reports.export',
            ],
            RoleName::Student->value => [
                'students.view', 'timetable.view', 'attendance.view', 'leave.apply', 'fees.view', 'fees.pay',
                'exams.view', 'results.view', 'notices.view', 'assignments.submit', 'certificates.request',
            ],
            RoleName::Parent->value => [
                'students.view', 'timetable.view', 'attendance.view', 'fees.view', 'fees.pay', 'exams.view',
                'results.view', 'notices.view', 'assignments.view', 'certificates.request',
            ],
        ];
    }
}
