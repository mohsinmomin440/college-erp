<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Sidebar navigation
|--------------------------------------------------------------------------
| Single source for the sidebar. Each item is shown only when:
|   - its route exists (modules not built yet are hidden automatically), and
|   - the user's active role has the item's permission (null = anyone), and
|   - its `env` (if set) matches the current environment.
| `match` (optional) = route patterns that mark the item active.
| `roles` (optional) = show only when the active role is one of these.
| Adding a module = adding one entry here. Read through App\Support\Navigation.
*/

return [
    [
        'group' => null,
        'items' => [
            ['label' => 'Dashboard', 'route' => 'dashboard', 'icon' => 'home', 'permission' => null, 'match' => ['dashboard', '*.dashboard']],
        ],
    ],
    [
        'group' => 'Academics',
        'items' => [
            ['label' => 'Academic Setup', 'route' => 'academic.index', 'icon' => 'academic-cap', 'permission' => 'academic.view', 'match' => ['academic.*']],
            ['label' => 'Timetable', 'route' => 'timetable.index', 'icon' => 'calendar', 'permission' => 'timetable.manage', 'match' => ['timetable.*']],
            ['label' => 'My Timetable', 'route' => 'timetable.me', 'icon' => 'calendar', 'permission' => 'timetable.view', 'roles' => ['faculty', 'student']],
            ['label' => 'Mark Attendance', 'route' => 'attendance.index', 'icon' => 'check-circle', 'permission' => 'attendance.mark', 'match' => ['attendance.index']],
            ['label' => 'Attendance', 'route' => 'attendance.sessions', 'icon' => 'check-circle', 'permission' => 'attendance.override', 'match' => ['attendance.sessions', 'attendance.session', 'attendance.reports', 'attendance.substitutions']],
            ['label' => 'Attendance Reports', 'route' => 'attendance.reports', 'icon' => 'chart', 'permission' => 'attendance.mark', 'roles' => ['faculty']],
            ['label' => 'My Attendance', 'route' => 'attendance.me', 'icon' => 'check-circle', 'permission' => 'attendance.view', 'roles' => ['student']],
            ['label' => 'Leave', 'route' => 'leave.index', 'icon' => 'calendar', 'permission' => 'leave.apply', 'roles' => ['student']],
            ['label' => 'Leave Approvals', 'route' => 'leave.approvals', 'icon' => 'inbox', 'permission' => 'leave.approve', 'match' => ['leave.approvals']],
            ['label' => 'Assignments', 'route' => 'assignments.index', 'icon' => 'clipboard', 'roles' => ['super-admin', 'admin', 'hod', 'faculty'], 'match' => ['assignments.index', 'assignments.show']],
            ['label' => 'My Assignments', 'route' => 'assignments.me', 'icon' => 'clipboard', 'permission' => 'assignments.submit', 'roles' => ['student']],
            ['label' => 'Assignments', 'route' => 'assignments.me', 'icon' => 'clipboard', 'permission' => 'assignments.view', 'roles' => ['parent']],
            ['label' => 'Study Materials', 'route' => 'materials.index', 'icon' => 'document', 'roles' => ['super-admin', 'admin', 'hod', 'faculty'], 'match' => ['materials.index']],
            ['label' => 'Study Materials', 'route' => 'materials.me', 'icon' => 'document', 'permission' => 'assignments.submit', 'roles' => ['student']],
            ['label' => 'Exams', 'route' => 'exams.index', 'icon' => 'clipboard', 'permission' => 'exams.manage', 'match' => ['exams.*']],
            ['label' => 'My Marks', 'route' => 'marks.index', 'icon' => 'pencil', 'permission' => 'marks.enter', 'match' => ['marks.index', 'marks.sheet', 'marks.import']],
            ['label' => 'Verify Marks', 'route' => 'marks.verify', 'icon' => 'check-circle', 'permission' => 'marks.verify'],
            ['label' => 'Revaluations', 'route' => 'revaluations.index', 'icon' => 'refresh', 'permission' => 'exams.manage'],
            ['label' => 'Result Reports', 'route' => 'results.reports', 'icon' => 'chart-bar', 'permission' => 'exams.manage'],
            ['label' => 'My Results', 'route' => 'results.me', 'icon' => 'academic-cap', 'permission' => 'results.view', 'roles' => ['student', 'parent']],
            ['label' => 'Certificates', 'route' => 'certificates.index', 'icon' => 'document', 'permission' => 'certificates.approve', 'roles' => ['super-admin', 'admin']],
            ['label' => 'Certificates', 'route' => 'certificates.index', 'icon' => 'document', 'permission' => 'certificates.request', 'roles' => ['student', 'parent']],
        ],
    ],
    [
        'group' => 'People',
        'items' => [
            ['label' => 'Admissions', 'route' => 'admissions.index', 'icon' => 'inbox', 'permission' => 'admissions.approve', 'match' => ['admissions.*']],
            ['label' => 'Students', 'route' => 'students.index', 'icon' => 'users', 'permission' => 'students.view', 'match' => ['students.*'],
                'roles' => ['super-admin', 'admin', 'hod', 'faculty', 'accountant']],
            ['label' => 'My Profile', 'route' => 'students.me', 'icon' => 'users', 'permission' => 'students.view', 'roles' => ['student']],
            ['label' => 'My Children', 'route' => 'students.index', 'icon' => 'users', 'permission' => 'students.view', 'match' => ['students.*'], 'roles' => ['parent']],
            ['label' => 'Staff', 'route' => 'staff.index', 'icon' => 'briefcase', 'permission' => 'staff.manage', 'match' => ['staff.*']],
        ],
    ],
    [
        'group' => 'Finance',
        'items' => [
            ['label' => 'Fees', 'route' => 'fees.index', 'icon' => 'currency-rupee', 'permission' => 'fees.view', 'match' => ['fees.index', 'fees.invoices', 'fees.student', 'fees.pay']],
            ['label' => 'Fee Structures', 'route' => 'fees.structures', 'icon' => 'clipboard', 'permission' => 'fees.structure.view', 'match' => ['fees.structures*', 'fees.heads']],
            ['label' => 'Fee Approvals', 'route' => 'fees.approvals', 'icon' => 'inbox', 'permission' => 'fees.refund.approve'],
            ['label' => 'Fee Reports', 'route' => 'fees.reports', 'icon' => 'chart-bar', 'permission' => 'fees.collect'],
        ],
    ],
    [
        'group' => 'Communication',
        'items' => [
            ['label' => 'Notices', 'route' => 'notices.index', 'icon' => 'megaphone', 'permission' => 'notices.view', 'match' => ['notices.index', 'notices.show']],
            ['label' => 'Manage Notices', 'route' => 'notices.manage', 'icon' => 'pencil', 'permission' => 'notices.manage', 'match' => ['notices.manage']],
        ],
    ],
    [
        'group' => 'System',
        'items' => [
            ['label' => 'Reports', 'route' => 'reports.index', 'icon' => 'chart-bar', 'permission' => 'reports.view'],
            ['label' => 'Roles & Permissions', 'route' => 'admin.roles.index', 'icon' => 'key', 'permission' => 'roles.manage', 'match' => ['admin.roles.*', 'admin.users.roles']],
            ['label' => 'Settings', 'route' => 'settings.index', 'icon' => 'cog', 'permission' => 'settings.manage'],
            ['label' => 'System Health', 'route' => 'system.health', 'icon' => 'shield', 'permission' => 'settings.manage'],
            ['label' => 'Audit Log', 'route' => 'audit.index', 'icon' => 'shield', 'permission' => 'audit.view'],
        ],
    ],
    [
        'group' => 'Account',
        'items' => [
            ['label' => 'Security', 'route' => 'account.security', 'icon' => 'lock', 'permission' => null, 'match' => ['account.*']],
            ['label' => 'Notifications', 'route' => 'notifications', 'icon' => 'bell', 'permission' => null],
        ],
    ],
    [
        'group' => 'Developer',
        'items' => [
            ['label' => 'UI Kit', 'route' => 'dev.ui', 'icon' => 'swatch', 'permission' => null, 'env' => ['local', 'testing']],
        ],
    ],
];
