## 14. Phased Build Plan with Acceptance Criteria

> Estimated effort assumes a student team using AI assistance. Each phase ends with a demo + green CI.

### Phase 0 — Foundation (0.5–1 week)
**Tasks:** Create Laravel project; install packages (Section 2); Docker; Pint/Larastan/Pest config + composer scripts; CI workflow; `PROGRESS.md`, `docs/DECISIONS.md`; base layout, Tailwind, Blade UI components; `BaseDataTable`, `BaseForm`; `Money`, `MoneyCast`, `NumberSequenceService`, `Settings` service, `AcademicContext`; Toast helper; `config/erp.php`; `config/navigation.php`.
**Accept:** `php artisan test` green with sample tests; UI kit page `/dev/ui` renders every component; CI passes.

### Phase 1 — Auth, Roles, Accounts, Academic Setup (1–1.5 weeks)
**Tasks:** Auth (login by login_id/email, reset, 2FA, must-change-password, rate limits); RolePermissionSeeder; `UserProvisioningService` + invite flow; Staff CRUD + import; Role/Permission management UI; Academic Year/Dept/Course/Semester/Subject/Division/Batch/Period/Room/Grade scale/Holiday CRUD; Subject allocation; audit logging; per-role dashboards (skeleton).
**Accept:** Admin can invite a faculty who sets a password and logs in to a faculty-only dashboard; HOD limited to own department; deleting used entities is blocked; tests 5.5 IDOR cases pass.

### Phase 2 — Students & Admissions (1–1.5 weeks)
**Tasks:** Public admission form → review → approve (account provisioning, enrollment number, parent link/create, invoice stub); student CRUD/profile/import; promotion dry-run + execute; ID card PDF.
**Accept:** Approving an admission creates exactly one student + user + parent link; repeat approval is a no-op; capacity enforced; bulk import reports row errors.

### Phase 3 — Timetable, Attendance, Leave (1.5–2 weeks)
**Tasks:** Timetable builder with conflict engine; substitution; attendance marking UI; locking & overrides; QR attendance; leave workflow; `AttendanceCalculator`; shortage alert job + notifications; student/parent attendance views; attendance reports.
**Accept:** Mandatory tests 1–4, 9 pass; shortage alert fires once per 7 days; QR token expires.

### Phase 4 — Fees & Payments (1.5–2 weeks)
**Tasks:** Fee heads/structures/templates; invoice generation; counter collection with allocation; Razorpay order/callback/webhook; fines job; concessions/refunds; PDF receipts; reminders; fee reports.
**Accept:** Mandatory tests 5–8 pass; receipt PDF has QR; reconciliation report matches payments; webhook idempotency proven.

### Phase 5 — Exams, Marks, Results, Marksheets, Certificates (2 weeks)
**Tasks:** Exam + schedule + hall tickets; marks entry/verify/publish workflow; Excel import of marks; `GradeCalculator`, `ComputeResultsAction`, CGPA; marksheet PDF + public verification; revaluation; certificates incl. no-dues check.
**Accept:** Mandatory tests 10–11 pass with golden values; unpublished results invisible to students; verification URLs work and cannot be forged.

### Phase 6 — Notices, Assignments, Dashboards, Reports, Analytics (1–1.5 weeks)
**Tasks:** Notices & notification center; assignments & materials; role dashboards with charts; reports hub with Excel/PDF; at-risk detection; audit viewer; settings UI.
**Accept:** All dashboards show correct numbers vs. raw SQL checks; exports open correctly; risk score unit-tested.

### Phase 7 — API, Hardening, Docs, Polish (1 week)
**Tasks:** REST API v1 + docs; Gujarati localization; performance pass (indexes, caching, N+1 audit); security checklist sign-off; full manual QA; seed data finalization; README, ERD, user manual, screenshots; demo script.
**Accept:** Coverage ≥ 80%; Larastan clean; checklist 10 & 11.5 fully ticked; fresh install works from README in < 10 minutes.

### Phase 8 (optional bonus) — Library, Hostel-lite, PWA, Email digest
Only if time remains.

---

