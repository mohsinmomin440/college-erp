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
            ['label' => 'Timetable', 'route' => 'timetable.index', 'icon' => 'calendar', 'permission' => 'timetable.manage'],
            ['label' => 'Attendance', 'route' => 'attendance.index', 'icon' => 'check-circle', 'permission' => 'attendance.view'],
            ['label' => 'Exams', 'route' => 'exams.index', 'icon' => 'clipboard', 'permission' => 'exams.manage'],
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
            ['label' => 'Fees', 'route' => 'fees.index', 'icon' => 'currency-rupee', 'permission' => 'fees.view'],
        ],
    ],
    [
        'group' => 'System',
        'items' => [
            ['label' => 'Reports', 'route' => 'reports.index', 'icon' => 'chart-bar', 'permission' => 'reports.view'],
            ['label' => 'Roles & Permissions', 'route' => 'admin.roles.index', 'icon' => 'key', 'permission' => 'roles.manage', 'match' => ['admin.roles.*', 'admin.users.roles']],
            ['label' => 'Settings', 'route' => 'settings.index', 'icon' => 'cog', 'permission' => 'settings.manage'],
            ['label' => 'Audit Log', 'route' => 'audit.index', 'icon' => 'shield', 'permission' => 'audit.view'],
        ],
    ],
    [
        'group' => 'Account',
        'items' => [
            ['label' => 'Security', 'route' => 'account.security', 'icon' => 'lock', 'permission' => null, 'match' => ['account.*']],
        ],
    ],
    [
        'group' => 'Developer',
        'items' => [
            ['label' => 'UI Kit', 'route' => 'dev.ui', 'icon' => 'swatch', 'permission' => null, 'env' => ['local', 'testing']],
        ],
    ],
];
