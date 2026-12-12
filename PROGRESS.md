# PROGRESS

Detail: `docs/roadmap/14-phases.md`. Update after every task.

## Phases
- [x] Phase 0 — Foundation (2026-12-11)
- [x] Phase 1 — Auth, Roles, Accounts, Academic Setup (2026-12-11)
  - [x] 1A — Auth, Roles, Accounts (2026-12-11)
  - [x] 1B — Academic Setup (years, departments CRUD, courses, semesters, subjects, divisions, batches, periods, rooms, grade scale, holidays, subject allocation, clone year) (2026-12-11)
- [x] Phase 2 — Students & Admissions (2026-12-11)
  - [x] 2A — public admission form, review, approval (accounts, enrollment no., parent link), students list/profile/add/edit (2026-12-11)
  - [x] 2B — student import, promotion (preview → run), ID card PDF (2026-12-11)
- [x] Phase 3 — Timetable, Attendance, Leave (2026-12-11)
  - [x] 3A — timetable builder with conflict engine, faculty/room/division/student views, workload (2026-12-11)
  - [x] 3B — attendance marking, lock + override, substitution, QR, AttendanceCalculator, reports (2026-12-11)
  - [x] 3C — student leave workflow, shortage alert job, in-app notifications (2026-12-11)
- [x] Phase 4 — Fees & Payments (2026-12-11)
  - [x] 4A — fee heads, structures (items, installments, fine policy), invoice generation, counter collection, receipts with QR, fines job (2026-12-11)
  - [x] 4B — Razorpay order / callback / webhook (idempotent), abandoned-order job, FakeGateway (2026-12-11)
  - [x] 4C — concessions, refunds with credit notes, reminders, fee reports + reconciliation (2026-12-11)
- [x] Phase 5 — Exams, Marks, Results, Marksheets, Certificates (2026-12-12)
  - [x] 5A — exams, schedule (4 clash rules, capacity), hall tickets (defaulter/attendance block + Admin override, PDF + QR) (2026-12-12)
  - [x] 5B — mark sheets workflow, GradeCalculator (pure integer hundredths), results (compute job + idempotent merge + publish), marksheets (PDF + HMAC QR) (2026-12-12)
  - [x] 5C — revaluation requests, certificates (TC no-dues, frozen PDFs, duplicate reissue, daily TC deactivation job), rank list & subject analysis reports, seeder (2026-12-12)
- [x] Phase 6 — Notices, Assignments, Dashboards, Reports, Analytics (2026-12-12)
  - [x] 6A — Notices (all/role/department/course/division audience, scheduling, pinning, SafeMarkdown), notification bell (30s poll), notification center & preferences (2026-12-12)
  - [x] 6B — Assignments (create/edit/delete, canonical batch-aware roster, replace before due, late once, graded lock, FileScanner, submissions & grading), study materials library (2026-12-12)
  - [x] 6C — System settings UI (+ college logo in PDF `_header` partial, reset defaults, queued test email), audit log viewer & diff modal + dual-gated Excel export (2026-12-12)
  - [x] 6D — Unified Reports Hub (15 reports), sync & queued (>2,000 rows) Excel/PDF exports (`exports:prune`), `AdmissionReportService`, attendance/CGPA extensions, pure `RiskScoreService` + `RiskReportService` (`/reports/at-risk`) (2026-12-12)
  - [x] 6E — 6 role dashboards (`Admin`, `HOD`, `Faculty`, `Accountant`, `Student`, `Parent`) with Chart.js (`charts.js`), 5-min aggregate caching, `CommunicationDemoSeeder` (2026-12-12)
- [ ] Phase 7 — API, Hardening, Docs, Polish
- [ ] Phase 8 (optional) — Library, Hostel-lite, PWA, Email digest

## Current phase
Phase 6 done. Next: Phase 7 — API, Hardening, Docs, Polish, not started.
Phase 5 acceptance: mandatory tests 10, 11 (exact golden values in integer hundredths), and 15 pass (`tests/Unit/Exams`, `tests/Feature/Exams`); exam schedules enforce all 4 clash rules; hall tickets and marksheets and certificates carry HMAC-SHA256 signed QR verification URLs; TC blocks on dues and triggers post-grace deactivation; all Phase 5 checks (`pint`, `phpstan` at 0 errors, full `pest` suite) green.
Phase 3 acceptance: mandatory tests 1–4 and 9 pass (`tests/Feature/Attendance`, `tests/Feature/Timetable`,
`tests/Unit/Attendance`); the shortage alert fires once per 7 days; the QR token expires after 60 s.
Phase 2 acceptance: approving an admission creates exactly one student + user + parent link and a
second approval is a no-op; siblings share one parent login; division capacity is enforced on every
path; bulk import reports row errors (all-or-nothing and partial); promotion dry run changes nothing,
the real run is idempotent and detained students stay (`tests/Feature/Students`).
Phase 1 acceptance: invite → set password → faculty dashboard (1A tests); HOD limited to own
department (staff + allocations); deleting used entities blocked (1B); IDOR tests for staff and
subject allocations pass. The 5.5 attendance/receipt IDOR cases belong to Phases 3–4.

## Phase 0 — what exists
- Laravel 13, Livewire 4, Tailwind 4 (Vite), MySQL `college_erp` / tests on `college_erp_test`; cache/queue/session = database.
- Packages: dompdf, maatwebsite/excel, razorpay, simple-qrcode, sanctum, spatie permission + activitylog; dev: Pest 5 (+laravel, +livewire), Larastan, Debugbar.
- Tooling: `composer lint` (Pint, strict types), `composer analyse` (Larastan level 6), `composer test`; `.github/workflows/ci.yml` + `.env.ci`.
- Core: `App\Support\Money` + `App\Casts\MoneyCast`, `Services\Core\NumberSequenceService` (row-locked), `Services\Core\SettingsService` + `setting()` helper, `Support\AcademicContext`, `Support\Toast` + `ToastType` enum, `Support\Navigation`.
- Config: `config/erp.php` (Appendix B + formats/ui/academic), `config/navigation.php`.
- Tables: `settings`, `number_sequences` (+ permission, activity_log, personal_access_tokens).
- UI: `layouts::app` (sidebar, topbar, dark mode, mobile slide-over); components `x-ui.button/card/badge/stat-card/empty-state/table/modal/confirm/toast`, `x-form.input/select/textarea/date/file`, `x-layout.sidebar`.
- Livewire base: `Livewire\Base\BaseDataTable` (+ `Table\Column`, `Table\Filter`), `Livewire\Base\BaseForm`; reference examples in `Livewire\Dev\DemoTable` / `DemoForm`.
- `/dev/ui` (local/testing only, now behind login) renders every component.
- `Model::preventLazyLoading()` outside production.

## Phase 1A — what exists
- **Tables:** `users` (login_id, phone, status, must_change_password, 2FA secret/recovery codes (encrypted), invite_token hash, last_login_*, soft deletes), `password_histories`, `departments` (minimal; CRUD in 1B), `faculties`, `staff_profiles`, `guardians`, `guardian_student` (FK to students added in Phase 2).
- **Enums:** `UserStatus`, `RoleName`, `StaffType`, `EmploymentStatus`, `GuardianRelation`, `ImportMode`.
- **Auth** (controllers in `Http/Controllers/Auth`, logic in `Services/Auth`): login by login_id or email (`LoginService`: 5/min per login+IP, 15-min lockout after 10 failures, generic message for unknown/invited/inactive/suspended), logout, forgot/reset (`PasswordResetService`, active accounts only), invite set-password (`InviteService`: signed 48h link, single-use hashed token, resend invalidates), change password (`PasswordService`: last 3 + current blocked, other sessions revoked), TOTP 2FA (`TwoFactorService`: QR, encrypted secret, 8 recovery codes, replay guard; challenge at login).
- **Middleware group `portal`:** auth → AuthenticateSession → `active` (EnsureActiveUser) → `password.changed` → `2fa` (mandatory for super-admin/admin/accountant). Spatie `role`/`permission` aliases.
- **Roles:** `PermissionMatrix` (5.4) → `RolePermissionSeeder` (idempotent); `php artisan erp:create-super-admin`; permission cache 5 min + flushed on change.
- **Accounts:** `UserProvisioningService::createStaff()/updateStaff()` (EMP-{YY}-{0001}), `StaffInvited` (after commit) → `SendInviteMail` → `StaffInviteNotification` (queued, no password), `AccountService` (deactivate/reactivate/resend invite/send reset link), `AssignHodAction`, `RoleService` (custom roles, system-role locks, last super admin guard, audit).
- **Scoping:** `Contracts\VisibleTo` + `User::scopeVisibleTo()`; `StaffScope` (who may create/manage which staff); `UserPolicy`, `RolePolicy`; shared rules `Support\Validation\StaffRules`.
- **Import:** `Services\Core\BulkImportService` + `Imports\BaseImport` (row errors, in-file duplicates, dry-run, all-or-nothing/partial) → `Imports\StaffImport`.
- **UI:** guest layout + login/2FA/forgot/reset/set-password pages; Account security/password/2FA pages; user menu with role switcher (`Support\ActiveRole`, drives sidebar + dashboard); Livewire `Staff\StaffIndex/Create/Edit/Show/Import`, `Admin\Roles\RoleIndex/RoleEdit/UserRoles`; skeleton dashboards per role (`/admin|hod|faculty|accountant|student|parent/dashboard`).
- **Audit:** `HasAuditTrail` trait (spatie activitylog, secrets excluded) on users/faculties/staff/guardians/departments; auth events in log `auth`.
- **Demo logins** (`php artisan migrate:fresh --seed`, non-production only), password `Password@123`: superadmin@demo.test, admin@demo.test, accountant@demo.test (these three set up 2FA at first login), hod@demo.test (HOD of CS), faculty@demo.test.

## Phase 1B — what exists
- **Tables:** `academic_years` (unique generated `current_marker` = one current year), `courses`, `semesters` (cascade with course), `subjects`, `divisions`, `batches` (cascade with division), `subject_allocations` (unique year+subject+division+`batch_key`), `periods`, `rooms`, `grade_scales`, `holidays`; `departments` gained `is_active` and lost `deleted_at`. All master data has `is_active` except grade bands and holidays.
- **Enums:** `SubjectType`, `RoomType`, `HolidayType`.
- **Logic:** `Services\Academic\MasterDataService` (save, delete-only-when-unused with "in use by N records", activate/deactivate; `Contracts\HasDependents` + `Models\Concerns\IsMasterData`), `AcademicYearService::setCurrent()` (+ `changeBlockers()` hook for Phase 3), `CourseService` (semesters follow `total_semesters`), `SubjectAllocationService` (consistency + duplicate → domain error), `GradeScaleService` (gaps, defaults from config), `Actions\Academic\CloneYearAction` (dry run, idempotent), `Rules\NoOverlappingRange` (years, periods, grade bands).
- **Access:** `Policies\AcademicPolicy` for all academic models (`academic.manage` writes, `academic.view` reads); `SubjectAllocation::scopeVisibleTo()` (admin all, HOD dept, faculty own).
- **UI** (`/academic`, routes `academic.*`): hub with counts; list + modal form pages for years (Set current), departments, courses, semesters, subjects, divisions (→ batches), batches, subject allocation, periods, rooms, grade scale (gap warnings), holidays; Clone year page (preview → clone). Base classes `Livewire\Academic\MasterDataTable` + `Forms\MasterDataForm`. Lists of divisions/batches/allocations/holidays open on the year in view (`AcademicContext`).
- **Seeders:** `GradeScaleSeeder` (all envs, empty table only), `PeriodSeeder` + `AcademicDemoSeeder` (non-production, idempotent). Factories for every new model.

## Phase 2 — what exists
- **Tables:** `uploads` (private files, polymorphic owner), `admissions`, `admission_documents`, `students` (soft deletes, never deleted from the UI), `student_enrollments` (history; unique student+year+semester), `student_batches`; `guardian_student` got its FK.
- **Enums:** `AdmissionStatus`, `StudentStatus`, `StudentCategory`, `Gender`, `DocumentType`, `DocumentStatus`, `EnrollmentStatus` (+ `Enums\Concerns\HasOptions`).
- **Logic:** `Services\Students\StudentProvisioningService` (the one way a student is created), `DivisionSeatService`, `GuardianService` (link by phone), `AdmissionReviewService`, `StudentService` (edit, change division, drop/re-admit); `Actions\Students\SubmitAdmissionAction`, `ApproveAdmissionAction`, `PromoteStudentsAction`; `Services\Core\UploadService`, `Services\Core\PdfService`; event `StudentAdmitted` → `SendStudentInvites`; `Imports\StudentImport`; DTOs `StudentData`, `GuardianData`, `PromotionResult`.
- **Access:** `AdmissionPolicy` (`admissions.approve`), `StudentPolicy` (`students.view` scoped by `Student::scopeVisibleTo`, `students.manage` for writes).
- **UI:** public `/apply`; `/admissions` (list, review page with document verify/reject, approve into a division); `/students` (list, add, profile with academic history + guardians + division/status actions, edit, import, promote, ID card PDF, photo), `/students/me`. Shared `Livewire\Base\BaseImportPage` (staff import moved onto it).
- **Seeders:** `StudentDemoSeeder` (non-production): 8 students in BCA Sem 1 · A, `student@demo.test` + `parent@demo.test` (Password@123), 3 applications to review. Factories: `Student`, `Guardian`, `Admission`.

## Phase 3 — what exists
- **Tables:** `timetable_entries` (unique faculty and room per slot + effective_from), `attendance_sessions` (unique allocation+division+`batch_key`+date+period; `submitted_at`, `locked_at`), `attendance_records` (unique session+student, `via_qr`), `attendance_overrides`, `leave_requests`, `attendance_alert_logs`, `notifications`.
- **Enums:** `AttendanceStatus`, `SessionStatus`, `LeaveStatus`, `LeaveType`, `Weekday`.
- **Logic:** `Services\Timetable\TimetableService` (conflict engine, faculty reassignment, grids); `Services\Attendance\AttendanceService` (lectures of the day, open, roster, defaults, submit, override, lock), `SubstitutionService`, `QrAttendanceService`, `AttendanceCalculator`, `AttendanceReportService` (student, division sheet, shortages, compliance), `LeaveService`; `Actions\Attendance\ApplyLeaveToAttendanceAction`; `Jobs\CheckAttendanceShortageJob` (18:00) and `attendance:lock` (01:00) in `routes/console.php`; event `LeaveDecided` → `NotifyLeaveDecision`; notifications `LeaveDecidedNotification`, `AttendanceShortageNotification`.
- **Access:** `TimetablePolicy` (build: Admin all, HOD department), `AttendanceSessionPolicy` (mark: allocated faculty or substitute; override: Admin, HOD department), `AttendanceSession::scopeVisibleTo`; leave approvers by department in `LeaveService::canDecide`.
- **UI:** `/timetable` (builder), `/timetable/{faculty|room|division|student}/{id}`, `/timetable/me`; `/attendance` (today's lectures + extra lecture), `/attendance/sessions` and `/attendance/sessions/{id}` (roll, bulk actions, QR, override), `/attendance/scan`, `/attendance/students/{id}`, `/attendance/me`, `/attendance/substitutions`, `/attendance/reports` (division sheet, shortage list, compliance); `/leave`, `/leave/approvals`; `/notifications`. Student profile links to attendance and timetable.
- **Seeders:** `AttendanceDemoSeeder` (non-production): 12 lectures for BCA Sem 1 · A, two weeks of submitted attendance, one pending leave of the demo student.

## Phase 4 — what exists
- **Tables:** `fee_heads`, `fee_structures` (fine policy columns; unique year+course+semester_key+category_key), `fee_structure_items`, `fee_installment_templates` (percent_bp), `student_fees` (invoices; unique student+year+structure), `student_fee_items`, `fee_installments` (paid, fine, fine_paid, waiver), `concessions`, `payments` (reference_no idempotency, razorpay ids unique), `payment_allocations` (negative rows for refunds), `refunds`, `receipts` (REC / CN; one payment receipt per payment), `webhook_events` (unique provider+event_id).
- **Enums:** `FeeStatus`, `PaymentMode`, `PaymentStatus`, `ConcessionType`, `ApprovalStatus`, `ReceiptType`.
- **Logic:** `Services\Fees\FeeMath` (split, fine, allocate — pure), `FeeSetupService`, `FeeLedgerService` (lock, fines, statuses, concessions, waiver), `ReceiptService` (numbers, PDF, signed verify URL), `OnlinePaymentService` (initiate, confirm, webhook, capture, expire), `ConcessionService`, `RefundService`, `FeeReportService`; `Actions\Fees\GenerateInvoicesAction`, `RecordPaymentAction`; gateways `PaymentGateway` → `RazorpayGateway` / `FakeGateway`; jobs `RecalculateFinesJob` (00:30), `SendFeeRemindersJob` (08:00), `ExpireOnlinePaymentsJob` (every 5 min); event `PaymentRecorded` → `SendPaymentReceipt`; `StudentAdmitted` → `GenerateAdmissionInvoice`.
- **Access:** `FeePolicy` (setup: fees.structure.*; ledger and receipts: fees.view + Student::visibleTo; pay: fees.pay).
- **UI:** `/fees` (role-based landing), `/fees/invoices`, `/fees/heads`, `/fees/structures` (+ create/edit, generate invoices), `/fees/students/{id}` (ledger: collect, concession, refund, waive fine, pay online), `/fees/invoices/{id}/pay`, `/fees/approvals`, `/fees/reports` (collection, defaulters, head-wise, forecast, reconciliation; Excel export), `/fees/receipts/{id}` (PDF); public `/receipts/{id}/verify` (signed) and `POST /webhooks/razorpay`. Student profile links to fees.
- **Seeders:** `FeeHeadSeeder` (all environments), `FeeDemoSeeder` (non-production: a structure per course, invoices, mixed payments).

## Phase 5 — what exists
- **Tables:** `exams`, `exam_schedules` (nullable `room_id`, clash-checked), `hall_tickets` (`HT/{exam}/0001`, unique exam+student, override tracking), `mark_sheets` (workflow unit: unique exam+subject+division, optimistic check on `updated_at`), `marks` (integer hundredths, external-only `is_absent`), `mark_revisions` (audit trail after reopen), `results` (per exam+student, withhold/publish, HMAC verify URL), `result_subjects` (integer hundredths, un-rounded grade matching), `cgpa_snapshots`, `revaluation_requests`, `certificate_requests` (`{prefix}/{year}/0001`, frozen stored PDF, `DUPLICATE` copy).
- **Enums:** `ExamType`, `ExamStatus`, `MarkStatus`, `ResultStatus`, `RevaluationStatus`, `CertificateType`, `CertificateStatus`.
- **Logic:** `Support\VerificationToken` (HMAC-SHA256), `Services\Exams\ExamService`, `ExamScheduleService` (4 clash rules + room capacity + Supplementary filter), `HallTicketService`, `GradeCalculator` (pure integer hundredths, half-up rounding), `MarksService` + `Imports\MarksImport`, `CgpaSnapshotService`, `MarksheetService`, `RevaluationService`, `CertificateService`, `ResultReportService`; `Actions\Exams\{ComputeResultsAction,PublishResultsAction}`; jobs `ComputeResultsJob`, `DeactivateTcStudentsJob` (daily 01:30); events/listeners/notifications `MarksVerified` → `NotifyMarksVerified`, `ResultsPublished` → `SendResultsPublishedNotifications`, `RevaluationDecidedNotification`, `CertificateIssued` → `SendCertificateIssued`.
- **Access:** `ExamPolicy`, `HallTicketPolicy`, `MarkSheetPolicy`, `ResultPolicy`, `RevaluationPolicy`, `CertificatePolicy` + `Student::visibleTo` scoping; faculty marks entry scoped via `subject_allocations`.
- **UI:** `/exams`, `/exams/{exam}` (overview, schedules, hall tickets, mark sheets, results tabs), `/marks`, `/marks/verify`, `/marks/sheets/{sheet}`, `/marks/sheets/{sheet}/import`, `/results/me`, `/results/reports` (rank list with competition ties & subject analysis), `/results/{result}/marksheet` (PDF), `/exams/hall-tickets/{ticket}/download` (PDF), `/revaluations`, `/certificates`, `/certificates/{certificate}/download` (PDF); public signed verification pages `/verify/hall-ticket/{token}`, `/verify/result/{token}`, `/verify/certificate/{token}`; Student profile links and published results card.
- **Seeders:** `ExamDemoSeeder` (idempotent demo exam, schedules, hall tickets, mark sheets, results, and pending certificate).
- **Review fixes:** `ExamService::supplementaryCandidates()` drives the supplementary roster, mark sheets, hall tickets and room capacity (promoted ATKT students, later-year exams); `ComputeResultsAction::recomputeSinglePublished()` re-grades only the revalued subject and carries it into later supplementary results; `MarksService::resultStudentIds()` + `ComputeResultsAction::pruneStale()` keep dropped students out of compute/publish; certificate PDFs are deleted on rollback; import notes escaped. Tests: `tests/Feature/Exams/SupplementaryAndRevaluationFixesTest.php`.

## Phase 6 — what exists
- **Tables & columns:** `notices`, `notice_reads`, `users.notification_settings`, `assignments`, `assignment_submissions`, `study_materials`.
- **Enums:** `AudienceType`, `NotificationCategory`, `ReportCategory`, `RiskLevel`.
- **Logic:** `Support\SafeMarkdown` (raw HTML stripped), `Contracts\FileScanner` → `Services\Core\NullFileScanner`, `Services\Notices\{NoticeAudience,NoticeService}`, `Services\Notifications\{NotificationDispatcher,NotificationPreferenceService}`, `Jobs\PublishNoticesJob` (every 5 min), `Services\Assignments\{AssignmentService,SubmissionService,StudyMaterialService}`, `Services\Core\{SettingsManager,PdfService::collegeLogoDataUri}`, `Mail\TestMail`, `Services\Admissions\AdmissionReportService`, `Services\Attendance\AttendanceReportService::{subjectWise,monthWise,overallPercentsForStudents}`, `Services\Exams\ResultReportService::cgpaDistribution`, `Reports\{ReportRegistry,Contracts\Report,Classes\*}` (15 reports), `Services\Reports\{ReportExportService,RiskScoreService,RiskReportService}`, `Jobs\ExportReportJob`, `Console\Commands\PruneExportsCommand` (`exports:prune` daily 03:00), `Services\Dashboard\{Admin,Hod,Faculty,Accountant,Student}DashboardService`, `resources/js/charts.js` + `components/ui/chart.blade.php`.
- **Access:** `NoticePolicy`, `AssignmentPolicy`, `AssignmentSubmissionPolicy`, `StudyMaterialPolicy`; `settings.manage` (Super Admin only), `audit.view` (export gated by `audit.view` + `reports.export`), `reports.view` + per-report role/department scoping, parent `?student_id`/`?child` ownership validation (403 on tamper).
- **UI:** `/notices`, `/notices/manage`, `/notices/{notice}`, notification bell + `/notifications` + `/account/notifications/preferences`; `/assignments`, `/assignments/me`, `/assignments/{assignment}`, `/materials`, `/materials/me`; `/settings`, `/audit`; `/reports`, `/reports/at-risk`, `/reports/{key}`, `/reports/exports/{upload}`; `/admin|hod|faculty|accountant|student|parent/dashboard`.
- **Seeders:** `CommunicationDemoSeeder` (idempotent demo notices, assignments, graded/pending submissions, study material PDFs).

## Log
<!-- YYYY-MM-DD — phase/task — what was done — tests status -->
- 2026-12-11 — Phase 0 — foundation complete — lint ✅, Larastan ✅ (0 errors), Pest ✅ 74 tests / 168 assertions. Coverage not measured locally (no pcov/xdebug); CI enforces ≥ 80%.
- 2026-12-11 — Phase 1A — auth, roles, staff accounts, role UI, dashboards — lint ✅, Larastan ✅ (0 errors), Pest ✅ 181 tests / 652 assertions. Local dev DB was rebuilt with `migrate:fresh --seed` (users migration changed).
- 2026-12-11 — Phase 1B — academic setup (years, departments, courses, semesters, subjects, divisions, batches, allocations, periods, rooms, grade scale, holidays, clone year) — lint ✅, Larastan ✅ (0 errors), Pest ✅ 288 tests / 1071 assertions. Dev DB migrated (`php artisan migrate`) and seeded with GradeScale/Period/AcademicDemo seeders.
- 2026-12-11 — Repo — code pushed to github.com/mohsinmomin440/college-erp (`main`); first GitHub Actions CI run ✅ (lint, Larastan, tests with coverage ≥ 80%).
- 2026-12-11 — Phase 2 — students & admissions (public form, review, approval, students CRUD/profile, import, promotion, ID card) — lint ✅, Larastan ✅ (0 errors), Pest ✅ 339 tests / 1347 assertions. Dev DB migrated and seeded with StudentDemoSeeder. Branch `phase-2-students`.
- 2026-12-11 — Phase 3 — timetable, attendance (marking, lock\/override, substitution, QR, reports), leave, shortage alerts, in-app notifications — lint ✅, Larastan ✅ (0 errors), Pest ✅ 402 tests / 1643 assertions. Branch `phase-3-attendance`. Note: the dev DB `college_erp` was wiped by mistake (`migrate:fresh --env=testing` — there is no .env.testing) and reseeded with the demo data.
- 2026-12-11 — Phase 4 — fees: setup, invoices, counter + Razorpay payments, receipts with QR, fines, concessions, refunds, reminders, reports — lint ✅, Larastan ✅ (0 errors), Pest ✅ 457 tests / 1930 assertions. Branch `phase-4-fees`.
- 2026-12-12 — Phase 5 — exams, schedules, hall tickets, marks, GradeCalculator, results, marksheets, revaluation, certificates, reports — lint ✅, Larastan ✅ (0 errors), Pest ✅ 475 tests / 2212 assertions. Branch `phase-5-exams`.
- 2026-12-12 — Phase 5 review fixes — supplementary exams for promoted ATKT students and later years, revaluation carried into supplementary results/CGPA (one subject re-graded), absent papers not revaluable, dropped students excluded from results, certificate PDF cleanup on rollback, escaped import notes — lint ✅, Larastan ✅ (0 errors), Pest ✅ 483 tests / 2253 assertions.
- 2026-12-12 — Phase 6 — notices (scheduled, pinned, attachments, SafeMarkdown, bell & notification preferences), assignments & study materials (`FileScanner`), system settings (+ PDF logo `_header` partial) & audit log diff viewer, unified Reports Hub (15 reports, sync & >2,000-row queued exports, `exports:prune`, `RiskScoreService` + `RiskReportService`), and 6 role dashboards with Chart.js (`CommunicationDemoSeeder`); fixed `AttendanceService::label()` lazy-loading `SubjectAllocation::$division` — lint ✅, Larastan ✅ (0 errors), Pest ✅ 513 tests / 2695 assertions, `npm run build` ✅. Branch `phase-6-dashboards`.
- 2026-12-12 — Phase 6 review fixes — risk score now counts only pending assignments from the evaluated academic year (`pendingCountsForStudents($ids, $yearId)`), regression test added; "Current phase" line updated — lint ✅, Larastan ✅ (0 errors), Pest ✅ 514 tests / 2698 assertions.
