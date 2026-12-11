## 12. Seed / Demo Data

`php artisan migrate:fresh --seed` must give a fully demo-able system:
- `RolePermissionSeeder` (idempotent), `SettingsSeeder`, `GradeScaleSeeder`, `PeriodSeeder`.
- `DemoDataSeeder` (guard: only in non-production): 1 academic year, 3 departments, 5 courses, 6 semesters each, ~40 subjects, 4 divisions, 12 faculty, 1 accountant, 1 admin, **240 students** with guardians, timetable, 6 weeks of attendance with realistic variance (some below 75%), fee structures + invoices with some paid/partial/overdue, one exam with marks, one published result.
- Known demo logins listed in `README.md` (e.g., `admin@demo.test / Password@123`), **only seeded when `APP_ENV != production`**.
- Factories for every model with realistic Indian names/phones (`fakerphp` locale `en_IN`).

---

