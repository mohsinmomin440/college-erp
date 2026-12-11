# College ERP — Master Roadmap (Laravel)

> **This file is the single source of truth for the whole project.**
> Give this file to an AI coding assistant (Claude Code / Cursor / Copilot) and build the project **phase by phase** (Section 14).
> Product: a complete College ERP covering Academic Setup, Students, Faculty, Timetable, Attendance, Leave, Fees (Razorpay), Exams, Results, Marksheets, Notices, Assignments, Certificates, Reports and APIs.

---

## Table of Contents

0. [AI Working Protocol (READ FIRST)](#0-ai-working-protocol-read-first)
1. [Project Overview & Goals](#1-project-overview--goals)
2. [Tech Stack & Packages](#2-tech-stack--packages)
3. [Architecture & Reusability Rules](#3-architecture--reusability-rules)
4. [Folder Structure](#4-folder-structure)
5. [Roles, Permissions & Account Management](#5-roles-permissions--account-management)
6. [Database Design](#6-database-design)
7. [Modules (Features + Business Rules + Algorithms)](#7-modules)
8. [UI / UX Design System & Screens](#8-ui--ux-design-system--screens)
9. [Backend Cross-Cutting Concerns](#9-backend-cross-cutting-concerns)
10. [Security Checklist](#10-security-checklist)
11. [Bug-Prevention & Testing Strategy](#11-bug-prevention--testing-strategy)
12. [Seed / Demo Data](#12-seed--demo-data)
13. [DevOps, Setup & Deployment](#13-devops-setup--deployment)
14. [Phased Build Plan with Acceptance Criteria](#14-phased-build-plan-with-acceptance-criteria)
15. [Documentation & Viva Preparation](#15-documentation--viva-preparation)
16. [Definition of Done](#16-definition-of-done)

---

## 0. AI Working Protocol (READ FIRST)

These rules apply to every AI session working on this repo.

1. **Build one phase at a time** (Section 14). Never start Phase N+1 until Phase N's acceptance criteria pass and tests are green.
2. **Before writing code in a session**, read: this file, `PROGRESS.md` (create it in Phase 0; update after every task), and the files you will touch.
3. **Never invent requirements.** If something is ambiguous, pick the safest default documented here and record the decision in `docs/DECISIONS.md`.
4. **Business logic lives in Services/Actions, never in controllers, Livewire views or Blade.** (Section 3.)
5. **Reuse before writing.** Check the Reusability Catalogue (3.4). If a similar thing exists, extend it. If you write the same logic twice, refactor into a shared class.
6. **Every feature ships with tests** (Pest): happy path, validation failure, authorization failure, and edge cases listed in the module.
7. **Every state-changing operation** that touches more than one table runs inside `DB::transaction()`.
8. **Money is stored as integer paise** (`bigint`), never float. Use the `Money` cast / value object everywhere.
9. **Use Enums** (PHP 8.1+ backed enums) for every status/type column. No magic strings.
10. **Use Form Requests** for all validation and **Policies** for all authorization. Never trust `request()->all()`; use `$request->validated()`.
11. **No N+1 queries.** Use eager loading; add `Model::preventLazyLoading(! app()->isProduction())` in `AppServiceProvider`.
12. **Run before every commit:** `composer lint` (Pint), `composer analyse` (Larastan level 6+), `php artisan test`. All must pass.
13. **Commit style:** Conventional Commits (`feat(attendance): ...`, `fix(fees): ...`, `test(results): ...`).
14. **Do not add dependencies** beyond Section 2 without recording why in `docs/DECISIONS.md`.
15. **Definition of Done** (Section 16) must be satisfied for each task.

**Session prompt template** (copy for each phase):

```
Read roadmap.md and PROGRESS.md. We are building Phase <N>: <name>.
Implement every task of the phase, following Section 0 rules and Section 3 architecture.
Write Pest tests for each task. When finished: run lint, analyse and tests,
update PROGRESS.md, and list any decisions made in docs/DECISIONS.md.
Do not start the next phase.
```

---

## 1. Project Overview & Goals

**Problem:** Colleges manage admissions, attendance, fees and results in disconnected registers and spreadsheets, causing errors, duplicate work and zero visibility for parents/students.

**Solution:** One web platform where each role gets a tailored dashboard, and every critical workflow (admission → attendance → fees → exams → result → certificate) is automated, auditable and reportable.

### Goals
- Real-life, production-style workflows with correct business rules.
- Clean, layered, testable, reusable codebase.
- Mostly PHP codebase (target **60–65% PHP** in the repository language stats) — see 2.3.
- Zero known bugs at submission: all flows covered by automated tests.

### Out of Scope (v1)
Hostel, transport, payroll, online exam proctoring, multi-college (multi-tenant). (Design keeps `college_id` out of v1 but avoids hard-coded assumptions.)

### Summary of Scale
| Item | Count |
|---|---|
| Roles | 7 (Super Admin, Admin/Principal, HOD, Faculty, Accountant, Student, Parent) |
| Core modules | 16 (+1 optional Library) |
| Database tables | ~60 |
| Scheduled jobs | 6 |
| Queued jobs | 8+ |
| PDFs | Fee receipt, Marksheet, Hall ticket, Certificates, Reports |

---

## 2. Tech Stack & Packages

### 2.1 Core
| Layer | Choice |
|---|---|
| Language | PHP 8.3+ |
| Framework | Laravel (latest stable) |
| Database | MySQL 8 (InnoDB, utf8mb4) |
| Cache / Queue / Session | Redis (fallback: `database` driver for local dev) |
| Frontend | **Blade + Livewire 3 + Alpine.js (bundled with Livewire) + Tailwind CSS** |
| Charts | Chart.js (small JS init only; all data prepared in PHP) |
| PDF | barryvdh/laravel-dompdf |
| Excel | maatwebsite/excel |
| Payments | razorpay/razorpay (test mode) |
| QR | simplesoftwareio/simple-qrcode |
| Auth scaffolding | Laravel Breeze (Livewire stack) or the official Livewire starter kit |
| API auth | Laravel Sanctum |
| RBAC | spatie/laravel-permission |
| Audit | spatie/laravel-activitylog |
| Tests | Pest + pest-plugin-laravel + pest-plugin-livewire |
| Quality | Laravel Pint, Larastan (PHPStan), Rector (optional) |
| Dev tools | Laravel Telescope or Debugbar (dev only), Laravel Sail/Docker |

### 2.2 Optional
- `spatie/laravel-backup` (DB backups), `spatie/laravel-medialibrary` (uploads), `laravel/pulse` (monitoring), `laravel/scout` (search; skip in v1).

### 2.3 Keeping PHP at 60–65% of repo language stats
GitHub counts **Blade** as a separate language. To keep PHP dominant:
- Put logic in PHP classes: Services, Actions, Livewire classes, Policies, Form Requests, Enums, DTOs, Jobs, Notifications, Exports, Tests, Seeders, Factories, Migrations.
- Keep Blade files thin: use class-based Blade components and Livewire components; no logic in Blade.
- Write **extensive Pest tests, factories and seeders** (all PHP).
- Use Tailwind via Vite but **do not commit** `node_modules`, `vendor`, `public/build`, `storage`.
- Keep custom JavaScript minimal (< 150 lines total: Chart.js init + QR scanner helper).
- Do not commit third-party JS/CSS libraries; load Chart.js/QR scanner from a CDN or npm.
- Optionally add `.gitattributes` entries (`public/build/* linguist-generated`, `*.min.js linguist-vendored`) so generated/vendored files are excluded from stats.

---

## 3. Architecture & Reusability Rules

### 3.1 Request lifecycle (strict layering)

```
Route
  → Middleware (auth, verified, must-change-password, role/permission, academic-year context)
    → Controller / Livewire component   (thin: orchestrate only)
      → FormRequest / Livewire Form Object (validation)  → authorize via Policy
        → Service / Action  (business logic, DB transactions)
          → Repository (optional, only for complex queries) → Eloquent Model
            → Events → Listeners / Observers → Jobs (queue) → Notifications
      → Resource / View Model / DTO → Blade view or JSON
```

| Layer | Responsibility | Must NOT |
|---|---|---|
| Controller / Livewire | Receive input, call a Service, return a response | Contain business rules, queries beyond trivial reads |
| FormRequest / Form Object | Validate and normalize input | Perform writes |
| Policy | Who may do what, on which record | Contain business calculations |
| Service | Multi-step business logic, transactions | Touch `request()`, session, or views |
| Action (single-purpose class, `__invoke`/`execute`) | One use case (e.g., `PublishResultAction`) | Be called from Blade |
| Model | Relationships, casts, scopes, small accessors | Large workflows |
| Observer | Side effects of model lifecycle (audit, numbers) | Business decisions |
| Job | Slow work (PDF, mail, bulk import) | Be non-idempotent |

### 3.2 Coding conventions
- `declare(strict_types=1);` in every PHP file.
- Constructor injection; bind interfaces in a Service Provider where swapping is useful (SMS gateway, payment gateway, PDF renderer).
- DTOs (readonly classes) for passing structured data into Services.
- Enums for statuses with helper methods: `label()`, `color()`, `isFinal()`.
- Return typed values; no untyped arrays for domain data.
- Config values (thresholds, grade scale, fine rate) come from `config/erp.php` backed by a `settings` table (editable by Admin), read via `Setting::get('attendance.min_percent')`.

### 3.3 Domain exceptions
Create `App\Exceptions\Domain\*` (e.g., `AttendanceLockedException`, `SlotConflictException`, `PaymentAlreadyCapturedException`, `ResultAlreadyPublishedException`). Services throw them; a central handler converts them into user-friendly messages (HTTP 422/409) for web and API.

### 3.4 Reusability Catalogue (build early, reuse everywhere)

| Reusable piece | Location | Used by |
|---|---|---|
| `HasAuditTrail` trait (activitylog config + `LogsActivity`) | `app/Models/Concerns` | All models |
| `BelongsToAcademicYear` trait + global scope | `app/Models/Concerns` | Attendance, fees, exams, timetable |
| `Searchable` / `Filterable` query scopes | `app/Models/Concerns` | All list screens |
| `VisibleTo` scope contract (`scopeVisibleTo(User $user)`) | Models | Role-based data scoping |
| `Money` value object + `MoneyCast` | `app/Support` / `app/Casts` | Fees, payments, receipts |
| `NumberSequenceService` (row-locked counters: enrollment no, receipt no, certificate no) | `app/Services/Core` | Students, fees, certificates |
| `BaseDataTable` Livewire class (search, sort, filters, pagination, per-page, bulk select, export hook) | `app/Livewire/Base` | Every list page |
| `BaseForm` Livewire form object (validation, save, toast) | `app/Livewire/Base` | Every create/edit page |
| `PdfService` (render Blade view → PDF, stream/download/store, header/footer/QR) | `app/Services/Core` | Receipt, marksheet, certificate, reports |
| `BaseExport` (Excel with styled header, chunked) | `app/Exports` | All reports |
| `BulkImportService` + `BaseImport` (validate rows, collect row errors, dry-run) | `app/Services/Core`, `app/Imports` | Students, faculty, marks, subjects |
| `NotificationDispatcher` (in-app + mail + SMS channel with fallbacks) | `app/Services/Notifications` | Alerts, notices, receipts |
| `SmsGateway` interface (+ `LogSmsGateway`, `Msg91SmsGateway`) | `app/Contracts`, `app/Services/Sms` | Notifications |
| `PaymentGateway` interface (+ `RazorpayGateway`, `FakeGateway` for tests) | `app/Contracts` | Fees |
| `GradeCalculator` (pure class: marks → grade/points) | `app/Services/Exams` | Results |
| `AttendanceCalculator` (pure class) | `app/Services/Attendance` | Attendance, reports, alerts |
| Blade components: `x-ui.button`, `x-ui.card`, `x-ui.modal`, `x-ui.badge`, `x-ui.stat-card`, `x-ui.empty-state`, `x-ui.table`, `x-form.input/select/textarea/date/file`, `x-ui.confirm`, `x-ui.toast`, `x-layout.sidebar` | `resources/views/components` + `app/View/Components` | All screens |
| `Toast` helper (flash → Livewire event → Alpine toast) | `app/Support` | All screens |
| `ApiResponse` helper + API Resources | `app/Http/Resources` | REST API |
| Helper `AcademicContext` (current academic year/semester, switchable by Admin) | `app/Support` | Everywhere |

**Rule:** a Livewire list page should be ~30 lines: extend `BaseDataTable`, define `query()`, `columns()`, `filters()`.

---

## 4. Folder Structure

```
app/
├── Actions/                 # Single-use-case classes
│   ├── Students/ (ApproveAdmissionAction, PromoteStudentsAction)
│   ├── Attendance/ (MarkAttendanceAction, LockSessionAction)
│   ├── Fees/ (GenerateInvoicesAction, RecordPaymentAction)
│   └── Results/ (ComputeResultsAction, PublishResultsAction)
├── Casts/                   # MoneyCast
├── Contracts/               # PaymentGateway, SmsGateway
├── DTOs/
├── Enums/                   # UserStatus, AttendanceStatus, LeaveStatus, PaymentStatus, ...
├── Events/ + Listeners/
├── Exceptions/Domain/
├── Exports/ + Imports/
├── Http/
│   ├── Controllers/ (Web thin controllers, Api/V1/*, PdfController, PublicVerifyController, WebhookController)
│   ├── Middleware/ (EnsurePasswordChanged, SetAcademicContext, EnsureActiveUser)
│   ├── Requests/ (per module)
│   └── Resources/
├── Jobs/
├── Livewire/
│   ├── Base/ (BaseDataTable, BaseForm)
│   ├── Admin/ Faculty/ Student/ Parent/ Accountant/ Hod/ Shared/
├── Models/ + Models/Concerns/
├── Notifications/
├── Observers/
├── Policies/
├── Providers/
├── Repositories/            # Only where queries are complex (reports)
├── Services/
│   ├── Core/ (NumberSequence, Pdf, BulkImport, Settings)
│   ├── Accounts/ (UserProvisioningService, InviteService)
│   ├── Academic/ Students/ Faculty/ Timetable/ Attendance/ Fees/ Exams/ Certificates/ Reports/
│   └── Notifications/ Sms/
├── Support/                 # Money, AcademicContext, Toast, helpers
└── View/Components/
config/erp.php               # defaults for thresholds, grades, fine, formats
database/
├── factories/ migrations/ seeders/ (RolePermissionSeeder, DemoDataSeeder, ...)
resources/views/
├── components/ layouts/ livewire/ pdf/ emails/ public/
routes/ web.php  api.php  console.php  (split by role: routes/web/admin.php etc.)
tests/ Feature/<Module>/  Unit/  Pest.php
docs/ DECISIONS.md  ERD.md  API.md  USER_MANUAL.md
docker/ Dockerfile  docker-compose.yml  nginx.conf
.github/workflows/ci.yml
PROGRESS.md  roadmap.md  README.md
```

---

## 5. Roles, Permissions & Account Management

### 5.1 Roles

| Role | Created by | Login ID | Scope of data |
|---|---|---|---|
| **Super Admin** | Seeder / `php artisan erp:create-super-admin` | email | Everything, including settings, roles, audit |
| **Admin (Principal/Office)** | Super Admin | email / employee code | Whole college |
| **HOD** | Admin (promotes an existing Faculty; a Faculty with the `hod` role + `departments.hod_faculty_id`) | employee code | Own department |
| **Faculty** | Admin or HOD (own department) | employee code / email | Only allocated subjects/divisions |
| **Accountant** | Admin | employee code / email | Fees, payments, fee reports |
| **Student** | Created automatically when Admin approves an admission | enrollment no / email | Own records only |
| **Parent** | Created automatically on student approval (or linked if guardian already exists) | phone / email | Linked children only |

A user may hold multiple roles (e.g., Faculty + HOD). The UI shows a role switcher in the top bar when more than one role exists; the active role is stored in session and drives the sidebar.

### 5.2 Account tables (summary)
- `users`: identity + credentials + status (`active`, `inactive`, `suspended`, `invited`), `login_id` (unique), `must_change_password`, `last_login_at`, `two_factor_*`.
- Profile tables: `students`, `faculties`, `staff_profiles` (admin/accountant), `guardians`. Each has a one-to-one `user_id`.
- Spatie tables: `roles`, `permissions`, `model_has_roles`, `role_has_permissions`, `model_has_permissions`.

### 5.3 Account lifecycle (how accounts are created)

**A. Super Admin** — seeded once; forced to set a strong password and enable 2FA on first login.

**B. Faculty / HOD / Accountant / Admin staff** (created from *Admin → Staff → Add*):
1. Admin fills a single form (name, email, phone, department, designation, qualification, joining date, role(s)). Bulk Excel import is also supported.
2. `UserProvisioningService::createStaff()` runs in one transaction: create `users` row (status `invited`, random unusable password) → assign Spatie role → create `faculties`/`staff_profiles` row with auto employee code (`NumberSequenceService`, format `EMP-{YY}-{0001}`) → dispatch `StaffInvited` event.
3. Listener sends an **invite email with a signed, expiring (48h) set-password link** (never email a plain password). On first login: user sets password → status becomes `active`.
4. Admin can resend invite, deactivate, or reset password. Deactivation never deletes (soft delete + status) and invalidates all sessions/tokens.
5. HOD can create Faculty only inside their own department (Policy-enforced).

**C. Students** (admission pipeline, see Module 5):
`Application submitted → Documents verified → Merit/Approval → Admission approved`.
On approval, `ApproveAdmissionAction` (transaction): create `users` (role student) → generate enrollment number → create `students` row → assign Division → generate fee invoice → create or link Parent account → send welcome email/SMS. Idempotent: approving twice must not create duplicates (unique constraints + status check).

**D. Parents:** keyed by phone (primary) / email. If a `guardians` row with the same phone exists, link via `guardian_student` pivot (siblings share one parent login). Parents never register themselves.

**E. Password & session rules:** min 10 chars, mixed; login rate limit 5/min per login_id+IP; lockout 15 min after 10 failures; email verification for staff; optional TOTP 2FA (mandatory for Super Admin/Admin/Accountant); `must_change_password` middleware blocks everything except the change-password page; "log out other devices" on password change.

### 5.4 Permission matrix (granular permissions; roles are just bundles)

Naming: `<resource>.<action>`. Seeded by `RolePermissionSeeder` (idempotent: uses `firstOrCreate` + `syncPermissions`).

| Permission group | Super Admin | Admin | HOD | Faculty | Accountant | Student | Parent |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| `settings.manage`, `roles.manage`, `audit.view` | ✔ | audit only | – | – | – | – | – |
| `academic.manage` (year, dept, course, semester, subject, division) | ✔ | ✔ | view | view | – | – | – |
| `staff.manage` | ✔ | ✔ | dept faculty | – | – | – | – |
| `students.manage` / `admissions.approve` | ✔ | ✔ | view dept | view allocated | view | own | children |
| `timetable.manage` | ✔ | ✔ | dept | view own | – | view own | view child |
| `attendance.mark` | – | – | – | allocated | – | – | – |
| `attendance.override` (after lock) | ✔ | ✔ | dept | – | – | – | – |
| `attendance.view` | all | all | dept | allocated | – | own | children |
| `leave.apply` / `leave.approve` | – / ✔ | – / ✔ | – / dept | apply (own) / approve students | – | apply | – |
| `fees.structure.manage` | ✔ | ✔ | – | – | ✔ (view) | – | – |
| `fees.collect`, `fees.refund.request` | – | – | – | – | ✔ | – | – |
| `fees.refund.approve`, `fees.concession.approve` | ✔ | ✔ | – | – | – | – | – |
| `fees.view` | all | all | – | – | all | own (pay online) | children (pay online) |
| `exams.manage` (schedule) | ✔ | ✔ | dept | – | – | view | view |
| `marks.enter` | – | – | – | allocated | – | – | – |
| `marks.verify` | – | – | dept | – | – | – | – |
| `results.publish` | ✔ | ✔ | – | – | – | – | – |
| `results.view` | all | all | dept | allocated | – | own (published) | children (published) |
| `notices.manage` | ✔ | ✔ | dept | class | – | view | view |
| `assignments.manage` | – | – | – | allocated | – | submit | view |
| `certificates.approve` | ✔ | ✔ | – | – | – | request | request |
| `reports.view`, `reports.export` | all | all | dept | limited | fees | – | – |

### 5.5 Data scoping (prevents data leaks — the #1 ERP bug)
- Every model with ownership implements `scopeVisibleTo(Builder $q, User $user)`:
  - Super Admin/Admin: no filter.
  - HOD: `department_id = hod's department`.
  - Faculty: only rows linked through `subject_allocations`.
  - Student: `student_id = own`.
  - Parent: `student_id IN (linked children)`.
- All list queries call `->visibleTo(auth()->user())`. Policies re-check on single-record access (`view`, `update`).
- Feature tests must assert: *Faculty A cannot open Faculty B's attendance session (403)*; *Student cannot open another student's receipt (403/404)*.

---

## 6. Database Design

**Conventions:** `bigint unsigned` PKs, `timestamps`, `softDeletes` on business entities, FKs with explicit `onDelete` (`restrict` for history-bearing tables, `cascade` only for pure children), money in **paise (bigint)**, dates as `date`/`datetime`, all status columns backed by Enums, indexes on every FK and on every filter column, unique constraints for every business uniqueness rule (never rely on app-level checks alone).

### 6.1 Core & Settings
- `users` (id, name, email unique nullable, phone unique nullable, login_id unique, password, status, must_change_password, email_verified_at, two_factor_secret, two_factor_confirmed_at, last_login_at, locale, timestamps, softDeletes)
- `settings` (key unique, value json, group)
- `number_sequences` (key, scope e.g. `ENR-2026-CS`, last_number; **unique(key, scope)**; always incremented with `lockForUpdate()`)
- `activity_log` (Spatie), `notifications` (Laravel), `jobs`, `failed_jobs`, `personal_access_tokens`
- `uploads` (id, uploadable_type/id, disk, path, original_name, mime, size, uploaded_by)

### 6.2 Academic structure
- `academic_years` (name `2026-27`, start_date, end_date, is_current; only one current — enforced in service + partial uniqueness via transaction)
- `departments` (name, code unique, hod_faculty_id nullable)
- `courses` (department_id, name, code unique, duration_years, total_semesters, credits_required)
- `semesters` (course_id, number, name; unique(course_id, number))
- `subjects` (course_id, semester_id, code unique, name, type `theory|practical|elective`, credits, internal_max, external_max, internal_pass, external_pass, total_pass)
- `divisions` (course_id, semester_id, academic_year_id, name, capacity; unique(semester_id, academic_year_id, name))
- `batches` (division_id, name) — practical sub-groups
- `student_batches` (batch_id, student_id)
- `subject_allocations` (academic_year_id, subject_id, division_id, batch_id nullable, faculty_id; **unique(academic_year_id, subject_id, division_id, batch_id)**)
- `grade_scales` (min_percent, max_percent, grade, grade_point, is_pass) — editable
- `holidays` (date, title, type, academic_year_id)

### 6.3 People
- `faculties` (user_id, employee_code unique, department_id, designation, qualification, experience_years, joining_date, status)
- `staff_profiles` (user_id, employee_code unique, designation, joining_date)
- `students` (user_id, enrollment_no unique, admission_id, course_id, current_semester_id, division_id, academic_year_id (admission year), dob, gender, category `general|obc|sc|st|ews`, blood_group, address fields, status `active|detained|passed_out|dropped|tc_issued`)
- `guardians` (user_id, name, relation, phone, email, occupation)
- `guardian_student` (guardian_id, student_id, is_primary; unique pair)
- `student_enrollments` (student_id, academic_year_id, semester_id, division_id, status; **unique(student_id, academic_year_id, semester_id)**) — history of promotion

### 6.4 Admissions
- `admissions` (application_no unique, academic_year_id, course_id, applicant fields, category, previous_marks, status `submitted|under_review|documents_pending|approved|rejected|waitlisted`, reviewed_by, reviewed_at, remarks, student_id nullable)
- `admission_documents` (admission_id, type, upload_id, verified_by, verified_at, status)

### 6.5 Timetable & Attendance
- `periods` (name, start_time, end_time, is_break)
- `rooms` (name, type, capacity)
- `timetable_entries` (academic_year_id, semester_id, division_id, batch_id nullable, day_of_week 1–6, period_id, subject_allocation_id, room_id, effective_from, effective_to)
  - **unique** (academic_year_id, day_of_week, period_id, faculty_id) and (…, room_id) — a faculty or a room can't be in two places. Division/batch overlap validated in `TimetableService` (a whole-division entry conflicts with any batch entry of the same slot).
- `attendance_sessions` (timetable_entry_id nullable, subject_allocation_id, division_id, batch_id nullable, date, period_id, marked_by faculty_id, status `open|locked`, locked_at, is_extra bool, topic, **unique(subject_allocation_id, division_id, batch_id, date, period_id)**)
- `attendance_records` (session_id, student_id, status `present|absent|late|leave`, remarks; **unique(session_id, student_id)**)
- `attendance_overrides` (record_id, old_status, new_status, reason, changed_by) — audit of post-lock edits
- `leave_requests` (student_id, from_date, to_date, type `medical|personal|event|other`, reason, attachment_id, status `pending|approved|rejected|cancelled`, decided_by, decided_at, decision_remarks)
- `attendance_alert_logs` (student_id, subject_id nullable, percent, sent_at, channel) — prevents duplicate alerts

### 6.6 Fees
- `fee_heads` (name `Tuition|Exam|Library|Lab|Transport`, is_refundable)
- `fee_structures` (academic_year_id, course_id, semester_id nullable, category nullable, name, due_policy json) 
- `fee_structure_items` (fee_structure_id, fee_head_id, amount_paise)
- `fee_installment_templates` (fee_structure_id, sequence, percent or amount_paise, due_date)
- `student_fees` / invoices (student_id, academic_year_id, fee_structure_id, invoice_no unique, gross_paise, concession_paise, net_paise, paid_paise, status `pending|partial|paid|overdue|cancelled`)
- `student_fee_items` (student_fee_id, fee_head_id, amount_paise)
- `fee_installments` (student_fee_id, sequence, due_date, amount_paise, paid_paise, fine_paise, status)
- `concessions` (student_id, type `scholarship|waiver|sibling`, amount_paise or percent, status `requested|approved|rejected`, approved_by, reason)
- `payments` (student_fee_id, mode `cash|cheque|dd|online|upi`, amount_paise, status `initiated|captured|failed|refunded`, razorpay_order_id, razorpay_payment_id **unique nullable**, razorpay_signature, collected_by, paid_at, reference_no)
- `payment_allocations` (payment_id, fee_installment_id, amount_paise, fine_paise) — which installment each payment cleared
- `receipts` (receipt_no unique per fiscal year, payment_id unique, pdf_upload_id, issued_at)
- `refunds` (payment_id, amount_paise, reason, status, approved_by)
- `webhook_events` (provider, event_id **unique**, payload json, processed_at) — idempotency

### 6.7 Exams & Results
- `exams` (academic_year_id, semester_id, name, type `internal|external|practical|supplementary`, start_date, end_date, status `draft|scheduled|marks_entry|verification|published`)
- `exam_schedules` (exam_id, subject_id, date, start_time, end_time, room_id, max_marks)
- `marks` (exam_schedule_id or (exam_id, subject_id), student_id, internal_marks decimal, external_marks decimal, is_absent bool, status `draft|submitted|verified|published`, entered_by, verified_by, **unique(exam_id, subject_id, student_id)**)
- `mark_revisions` (mark_id, old_values json, new_values json, reason, changed_by) — revaluation/audit
- `results` (student_id, exam_id/semester_id, total_marks, percentage, sgpa, result_status `pass|fail|atkt|absent|withheld`, backlog_count, published_at; unique(student_id, semester_id, exam_id))
- `result_subjects` (result_id, subject_id, internal, external, total, grade, grade_point, credits_earned, is_pass, attempt_no)
- `cgpa_snapshots` (student_id, semester_id, cgpa, total_credits)
- `hall_tickets` (student_id, exam_id, ticket_no unique)
- `revaluation_requests` (student_id, subject_id, exam_id, fee_payment_id, status)

### 6.8 Communication & content
- `notices` (title, body, audience_type `all|role|department|course|division`, audience_ids json, attachment_id, publish_at, expires_at, is_pinned, created_by)
- `notice_reads` (notice_id, user_id, read_at)
- `assignments` (subject_allocation_id, title, description, due_at, max_marks, attachment_id, allow_late bool)
- `assignment_submissions` (assignment_id, student_id, upload_id, submitted_at, is_late, marks, feedback; unique pair)
- `study_materials` (subject_id, title, upload_id, uploaded_by)
- `certificate_requests` (student_id, type `bonafide|character|tc|marksheet_copy`, purpose, status `requested|approved|rejected|issued`, certificate_no unique, issued_at, pdf_upload_id, verification_token unique)
- `events` (title, date, description) — calendar

### 6.9 Optional Library
- `books`, `book_copies`, `book_issues` (member user_id, issued_at, due_at, returned_at, fine_paise)

### 6.10 Required indexes (examples)
`attendance_records(student_id, session_id)`, `attendance_sessions(date, division_id)`, `payments(student_fee_id, status)`, `fee_installments(due_date, status)`, `marks(student_id, exam_id)`, `students(division_id, status)`, `notices(publish_at)`.

---

## 7. Modules

Legend: **Rules** = business rules the code MUST enforce. **Edge cases** = each needs a test.

### Module 1 — Authentication & Account Security
- Login with `login_id` (enrollment no/employee code) or email + password; "remember me"; logout; forgot/reset password; invite/set-password via signed link; change password; optional TOTP 2FA; session management (list/revoke devices); login history.
- **Rules:** rate-limit; inactive/suspended users cannot log in (message must not reveal whether the account exists); `must_change_password` forces redirect; password history (last 3) cannot be reused.
- **Edge cases:** expired invite link; reused link; two tabs; login while suspended; role removed mid-session (next request must reflect it — don't cache permissions beyond 5 min and clear on change).

### Module 2 — Role & Permission Management (Super Admin)
- UI to view roles, edit permission bundles (grouped checkboxes), create custom roles, assign/revoke roles per user, view "effective permissions" of a user.
- **Rules:** `super-admin` role cannot be deleted or stripped from the last super admin; system roles are locked (rename disabled); every change is audit-logged; permission cache flushed on change.

### Module 3 — Academic Setup
- CRUD: Academic Year (with "set current"), Department, Course, Semester, Subject, Division, Batch, Period, Room, Grade scale, Holidays. Subject Allocation screen (assign faculty to subject+division(+batch)).
- **Rules:** only one current academic year; cannot delete an entity that has dependent records (show "in use by N records", offer deactivate instead); subject code unique; allocation unique per (year, subject, division, batch); copying allocations/timetable from previous year ("Clone year" action).
- **Edge cases:** deleting a department with courses → blocked; changing the current year while attendance sessions are open.

### Module 4 — Faculty / Staff Management
- Admin/HOD create staff (single + Excel import), profile, department move, deactivate, workload view (hours/week from timetable), assign HOD.
- **Rules:** see 5.3-B. Faculty cannot be deactivated while having *open* attendance sessions or unverified marks — show blockers list; reassigning allocations required first (`ReassignAllocationsAction`).
- **Edge cases:** duplicate email/phone; import with 1 bad row among 100 (report row errors, import nothing if `all-or-nothing` selected, else partial with error file).

### Module 5 — Student & Admission Management
- **Admission:** public application form (guarded by rate limit + captcha-ready) → documents upload → Admin reviews each document → approve/reject/waitlist → on approval, account provisioning (5.3-C). Seat capacity check per course/division.
- **Students:** list/filter/search, profile (tabs: personal, academics, attendance, fees, results, documents), edit with audit, bulk import, ID card PDF, category management.
- **Promotion:** `PromoteStudentsAction` at semester end: for each active student, check result status — pass/ATKT-allowed → create new `student_enrollments` row + new division; fail-beyond-limit → `detained` (stays). Runs as a **dry-run preview first**, then confirm. Idempotent per (student, year, semester).
- **Rules:** enrollment number format `{AdmYear}{CourseCode}{0001}` via `NumberSequenceService` (scope = year+course); a student belongs to exactly one division per semester; capacity cannot be exceeded.
- **Edge cases:** double click on Approve; approval when seats are full; same guardian phone for siblings; promotion run twice.

### Module 6 — Timetable
- Admin/HOD builds weekly grid per division (drag-free: select cell → pick subject allocation + room). View per faculty, per room, per student.
- **Conflict algorithm** (`TimetableService::assertNoConflict()`), executed in a transaction with `lockForUpdate` on the slot's rows:
  1. Same `faculty` in same (year, day, period) → `SlotConflictException('Faculty busy')`.
  2. Same `room` same slot → `Room busy`.
  3. Same `division`: whole-division entry conflicts with any entry; batch entry conflicts with whole-division entry or same-batch entry; different batches of the same division may share a period.
  4. Respect `periods.is_break` (cannot schedule on a break).
  5. Respect `effective_from/to` ranges (overlap check).
  Additionally the DB unique indexes (6.5) are the final safety net; catch `QueryException` 1062 and convert to the domain exception.
- **Substitution:** HOD assigns a substitute faculty for a date → creates an attendance session owned by the substitute (`marked_by`), original allocation unchanged.

### Module 7 — Attendance (core, high-risk — extra care)
- **Marking flow (Faculty):** *Today's lectures* list (from timetable for today, excluding holidays) → open session → class list with default **Present** → toggle exceptions (Absent/Late/Leave) → Submit. Bulk actions: all present / all absent / invert. Extra lectures allowed (`is_extra`).
- **QR attendance (advanced):** faculty opens a session → system shows a rotating QR (token valid 60s, HMAC of session id + timestamp) → student scans in their logged-in portal → record set to Present if token valid, student belongs to the division/batch, session open, and within lecture time window. Duplicate scan is idempotent.
- **Rules:**
  - One session per (allocation, division, batch, date, period) — DB unique.
  - Only the allocated faculty (or substitute) can mark; Policy-enforced.
  - Cannot mark for future dates, holidays or Sundays (configurable).
  - **Edit window:** faculty can edit own session for 48h (setting). After that status = `locked`; only `attendance.override` holders (HOD/Admin) can change, with mandatory reason → row in `attendance_overrides`.
  - Students with an **approved leave** covering the date are pre-marked `leave` when a session is created (listener on session creation) and counted per setting `attendance.leave_counts_as_present` (default true).
  - Late = counted as present (setting).
- **Percentage formula** (`AttendanceCalculator`):
  ```
  held      = number of locked/open sessions for student's division/batch & subject in range (exclude sessions cancelled)
  attended  = present + late + (leave ? 1 : 0 if leave_counts_as_present)
  percent   = held == 0 ? null : round(attended / held * 100, 2)
  ```
  Provide overall % and subject-wise %. Return `null` (shown as "—") when `held = 0` (never divide by zero).
- **Shortage alert (scheduled daily 18:00):** `CheckAttendanceShortageJob` computes subject-wise % for active students; if `percent < threshold` (default 75) **and** no alert was sent in the last 7 days (`attendance_alert_logs`) → notify student + primary guardian (mail + SMS + in-app) and list in HOD's "shortage report". Also a warning band at `threshold + 5`.
- **Edge cases:** faculty submits twice (idempotent upsert, not duplicate rows); student shifts division mid-semester (attendance history kept per `student_enrollments`; percentage uses sessions of the division the student belonged to on that date); session created for division with 0 students; two faculty open the same session simultaneously (unique constraint → second one is redirected to edit).

### Module 8 — Leave Management
- Student applies (dates, reason, optional medical certificate) → pending → Faculty/HOD approves/rejects with remarks → notifications → attendance auto-adjust (approved leave → existing `absent` records in range flip to `leave` through `ApplyLeaveToAttendanceAction`, logged as system override).
- **Rules:** `from_date <= to_date`; no overlapping active leave requests; can't apply for dates older than 7 days (setting); cancellation allowed while pending or before start date; approver must be in student's department.
- **Edge cases:** leave approved after attendance already locked; leave spanning a holiday.

### Module 9 — Fee Management
- **Setup (Admin/Accountant view):** fee heads → fee structure per (year, course, semester/year, category) with items → installment template (e.g., 50% at admission, 50% on 1 Jan) → concession rules.
- **Invoice generation:** `GenerateInvoicesAction` for a student/division: copies structure items into `student_fee_items`, applies approved concessions, creates `fee_installments`. Idempotent: unique(student_id, academic_year_id, fee_structure_id).
- **Collecting payment (Accountant):** search student by enrollment/name → see dues (installments, fine) → choose mode (cash/cheque/DD/UPI ref) and amount → `RecordPaymentAction` (transaction):
  1. Lock the student's `student_fees` row (`lockForUpdate`).
  2. Recompute fines up to today.
  3. Allocate the amount **oldest installment first**: fine first, then principal (record in `payment_allocations`).
  4. Reject if amount ≤ 0 or > total outstanding (no overpayment; show max).
  5. Update installment/fee statuses (`partial`/`paid`).
  6. Create `payments` row + `receipts` row (sequential number `REC/{FY}/{000001}` from `NumberSequenceService`).
  7. Fire `PaymentRecorded` event → listener queues PDF receipt generation + email/SMS + activity log.
- **Online payment (Student/Parent, Razorpay):**
  1. Student clicks *Pay now* (selects amount ≤ outstanding) → server creates a Razorpay **order** and a `payments` row with status `initiated`.
  2. Checkout runs on client; on success the callback posts `order_id, payment_id, signature` to the server.
  3. Server **verifies signature (HMAC SHA256)**; only then marks `captured` and runs the same allocation logic as above.
  4. **Webhook** (`payment.captured`, `payment.failed`) is the source of truth: verify webhook signature, store event id in `webhook_events` (unique) → process once. If callback and webhook both arrive, whichever comes second is a no-op (check `razorpay_payment_id` unique + status).
  5. Abandoned orders: scheduled job marks `initiated` > 30 min as `failed` after verifying with the gateway.
- **Late fine:** policy stored per structure: `fine_per_day_paise`, `grace_days`, `max_fine_paise`. Daily job `RecalculateFinesJob` sets `fine_paise = min(max, max(0, days_overdue - grace) * per_day)` for unpaid installments — **overwrites, never increments** (so rerunning is safe). Paid installments never accrue fine. Admin can waive fine (reason + audit).
- **Refunds/concessions:** request → Admin approval → reverses allocations, creates `refunds` row and a credit-note receipt. Concession approval recalculates remaining installments proportionally.
- **Reports:** daily collection (by mode, by accountant), outstanding/defaulters (by course, by aging 0–30/31–60/60+ days), head-wise collection, installment forecast; Excel + PDF export.
- **Edge cases:** two accountants collecting for the same student simultaneously (row lock); network retry of the same request (idempotency key on the form → unique `payments.reference_no` per attempt); partial payments; payment on the due date (not overdue); concession approved after partial payment; fee structure changed after invoices generated (existing invoices unchanged; changes only affect new invoices).

### Module 10 — Exams & Marks Entry
- Admin creates **Exam** → adds **schedule** (subject/date/time/room) with clash validation (a student/division can't have two papers at the same time; room capacity) → generates **hall tickets** (PDF with QR; blocked if fee defaulter or attendance < minimum when the setting `exam.block_if_defaulter` is on, with Admin override).
- **Marks entry (Faculty)**: grid of students for allocated subject; fields: internal, external, absent flag. Auto-save draft; validations: `0 ≤ marks ≤ max`; absent ⇒ marks null. Submit → status `submitted` → HOD **verifies** (or sends back with comment) → `verified`.
- Excel template download/upload for marks with row-level error report.
- **Rules:** faculty can edit only while `draft` or `returned`; after `verified` only HOD can reopen (reason logged in `mark_revisions`); no marks edit after `published` except via formal **revaluation** workflow.
- **Edge cases:** student absent in external but present in internal; marks entered for a student not enrolled; decimal precision (store 2 decimals); late-added student after marks entry started.

### Module 11 — Results & Marksheets
- **Processing** (`ComputeResultsAction`, runs as a chunked queued job; **idempotent & re-runnable until published**):
  1. For each student & subject: `total = internal + external`; pass iff `internal ≥ internal_pass` AND `external ≥ external_pass` AND `total ≥ total_pass` AND not absent.
  2. `percent = total / (internal_max + external_max) * 100` → look up `grade_scales` → `grade`, `grade_point` (failed ⇒ grade `F`, point 0).
  3. `credits_earned = pass ? subject.credits : 0`.
  4. **SGPA** = `Σ(grade_point × credits) / Σ(credits of all subjects in the semester)` (failed subjects stay in the denominator with 0 points). Round to 2 decimals (round-half-up, in one `GradeCalculator` method).
  5. **Result status:** all pass → `pass`; fails ≤ `exam.atkt_limit` (default 2) → `atkt`; more → `fail`; all absent → `absent`; admin may set `withheld`.
  6. **CGPA** = `Σ(all earned grade_point × credits across semesters, using the latest attempt for cleared backlogs) / Σ(credits registered across semesters)`; stored in `cgpa_snapshots`.
  7. Backlog exams: supplementary exam results replace the failed subject's row (`attempt_no + 1`); cleared backlog updates CGPA.
- **Publishing:** Admin only. `PublishResultsAction` checks every mark is `verified`, no student is missing marks (or explicitly marked absent), then in a transaction sets results & marks to `published`, locks editing, and notifies students/parents. Students see results **only after publish**.
- **Marksheet PDF:** college header, student details, subject table, SGPA/CGPA, result status, issue date, signature block, **QR → public verify URL** `/verify/result/{signed-token}` showing minimal confirmation (name, enrollment, semester, SGPA, status). Token is HMAC-signed, no sequential IDs exposed.
- **Rank list / toppers / subject-wise analysis** reports.
- **Edge cases:** a grade boundary (e.g., 59.99 → rounding rule must be defined: compare un-rounded percent); changing grade scale after publish (does not alter published results; requires re-process with Admin override + audit); student with zero credits; revaluation updating a published mark (new `result_subjects` revision, re-publish single student, notification).

### Module 12 — Notices & Notifications
- Notice board: create with audience (all / role / department / course / division), schedule publish & expiry, pin, attachment. Unread badge; "mark read".
- Notification center (bell icon, database notifications, Livewire polling 30s). Channels: in-app, mail, SMS (queue), preferences per user.
- Triggers (event → notification): admission approved, invite, leave decision, attendance shortage, payment received, fee due reminder (3 days before due & on due date), marks published, notice posted, certificate issued.

### Module 13 — Assignments & Study Material
- Faculty creates assignment (due date, file) → students submit (file ≤ 10 MB, allowed types pdf/doc/docx/zip/jpg/png, virus-scan hook) → faculty grades + feedback → student sees marks. Late submission flagged. Study material upload per subject.
- **Rules:** only students of that division/batch; one submission per student (resubmit before due date replaces previous); files stored on private disk, served via signed temp URLs.

### Module 14 — Certificates
- Types: Bonafide, Character, Transfer Certificate (TC), Marksheet copy. Student requests → Admin approves (TC requires **no-dues check**: fees fully paid, library clear) → system generates numbered PDF with QR verification → status `issued` → student downloads. TC marks the student `tc_issued` and deactivates the account at the configured date.
- **Rules:** certificate number unique & sequential per type/year; reissue creates a duplicate-copy marking ("DUPLICATE"); verification page `/verify/certificate/{token}`.

### Module 15 — Reports & Analytics
- **Dashboards** (Section 8.4) and **reports** (all with filters, Excel/PDF export, queued when > 2000 rows):
  - Attendance: student/subject/division/month-wise, shortage list, faculty-wise marking compliance.
  - Fees: daily collection, defaulters, head-wise, aging.
  - Academics: result analysis (pass %, toppers, subject difficulty), CGPA distribution.
  - Admissions: funnel and category-wise counts.
- **At-Risk Student detection** (rule-based `RiskScoreService`): `risk = 40·(attendance below threshold) + 30·(≥ 1 failed subject last exam) + 20·(fee overdue > 30 days) + 10·(≥ 3 pending assignments)`; ≥ 50 ⇒ "High", 30–49 ⇒ "Medium". Shown to HOD/Admin; configurable weights in `config/erp.php`.

### Module 16 — Audit, Settings & System
- **Audit log** viewer (who/what/when/old→new, filter by user/model/date) from Spatie activitylog.
- **Settings** UI: college profile (name, logo, address, signatory), attendance threshold & edit window, fee fine policy defaults, grade scale, ATKT limit, SMS/mail config check, feature toggles. Cached; cache cleared on save.
- **System:** backups (scheduled), health page (queue lag, failed jobs, last scheduler run), maintenance mode, data export for a student (privacy).

### Module 17 — REST API (v1, Sanctum)
- Prefix `/api/v1`. Token login (`POST /auth/login` → token with abilities per role), `GET /me`, student: attendance, fees, results, notices, timetable; parent: same for children; faculty: today's sessions, mark attendance. Uniform JSON envelope `{success, data, message, errors}`, pagination meta, API Resources, rate limit 60/min, OpenAPI/Markdown docs in `docs/API.md`.

### Module 18 (optional) — Library
- Book catalog, copies, issue/return, due dates, fine per day, member limit (e.g., 4 books), no-dues integration with Module 14.

---

## 8. UI / UX Design System & Screens

### 8.1 Principles
Role-based, task-first screens; max 3 clicks to any frequent action; consistent patterns (every list page = search + filters + table + bulk actions + export; every form page = sections + sticky save bar); every screen has **loading, empty, error and success states**; fully responsive (mobile-first for Student/Parent/Faculty attendance marking); accessible (labels, focus rings, contrast ≥ 4.5:1, keyboard operable modals, `aria-live` for toasts).

### 8.2 Design tokens (Tailwind config)
- Brand primary `indigo-600`, success `emerald-600`, warning `amber-500`, danger `rose-600`, neutral `slate`.
- Font: Inter (system fallback). Radius `rounded-xl` cards, `rounded-lg` inputs. Spacing scale 4/8/16/24.
- Light and dark mode via `dark:` classes with a toggle (persisted in user settings).
- Status badge colours come from Enum `color()` so they are consistent everywhere.

### 8.3 Layout
```
┌────────────────────────────────────────────────────────────┐
│ Topbar: ☰  Breadcrumb      🔍 Search   Academic Year ▾  🔔  👤 Role ▾ │
├───────────┬────────────────────────────────────────────────┤
│ Sidebar   │  Page header: Title + primary action button     │
│ (per role,│  ───────────────────────────────────────────── │
│ collapsible│  Filters bar                                   │
│ groups)   │  Content: cards / table / form                  │
│           │  Pagination                                     │
└───────────┴────────────────────────────────────────────────┘
```
Sidebar groups are built from a single `config/navigation.php` array filtered by permission, so adding a module = one config entry. Mobile: sidebar becomes a slide-over; tables become stacked cards.

### 8.4 Dashboards (per role)
| Role | Widgets |
|---|---|
| Admin/Principal | KPI cards (students, faculty, today's attendance %, fees collected today/month, pending admissions), fee collection line chart, department attendance bar chart, result pass-% chart, recent activity, at-risk count |
| HOD | Department attendance heat-map by subject, pending marks verification, pending leave approvals, shortage list, at-risk students |
| Faculty | *Today's lectures* (with "Mark attendance" CTA), pending marks entry, assignments to grade, notices |
| Accountant | Today's collection (by mode), defaulters count, quick "Collect fee" search box, recent receipts |
| Student | Attendance ring (overall + per subject with 75% marker), fee due card with **Pay now**, next exam, latest result/SGPA, notices, today's timetable |
| Parent | Child switcher; same cards as Student (read-only except pay fee) |

### 8.5 Screen inventory (route → screen)

**Common:** Login, Forgot/Reset password, Set password (invite), Change password, 2FA setup, Profile, Notification center, Notice board, Error pages (403/404/419/500).

**Admin:** Dashboard • Academic Years • Departments • Courses • Semesters • Subjects • Divisions/Batches • Subject Allocation • Periods & Rooms • Timetable Builder • Staff list/create/import/view • Admissions (list, review, approve) • Students (list, create, import, profile, promote) • Fee Heads • Fee Structures • Concession/Refund approvals • Exams • Exam Schedule • Hall Tickets • Result Processing & Publish • Certificate Requests • Reports hub • Settings • Roles & Permissions (Super Admin) • Audit Log.

**HOD:** Dashboard • Dept Faculty • Dept Students • Dept Timetable • Attendance overrides • Marks verification • Leave approvals • Shortage & At-risk • Dept reports.

**Faculty:** Dashboard • My Timetable • Mark Attendance (list → session) • Attendance history/edit • QR session screen • Marks Entry • Assignments (create/grade) • Study Material • Leave approvals (students) • My students.

**Accountant:** Dashboard • Collect Fee • Receipts (search/reprint) • Defaulters • Collection reports • Refund requests.

**Student:** Dashboard • My Attendance (subject-wise + calendar view) • Apply Leave / Leave history • Fees (invoice, installments, pay online, receipts) • Results (semester-wise, download marksheet) • Timetable • Assignments (submit) • Study Material • Certificates (request/download) • Exam schedule & hall ticket • QR scan page.

**Parent:** Child switcher • Attendance • Fees (pay) • Results • Notices • Leave status.

**Public:** Admission form • Result/Certificate verification page • Login.

### 8.6 Key screen wireframes

**Mark Attendance (Faculty, mobile-friendly)**
```
CS-301 · Data Structures · Div A · Period 2 · 12 Dec 2026
[All Present] [All Absent] [Invert]            Present 58 / 62
┌───────────────────────────────────────────────────────┐
│ 01  Aarav Patel      2601CS0012     (● P) ( A) ( L) ( LV) │
│ 02  Bhavna Shah      2601CS0013     ( P) (● A) ( L) ( LV) │
│ …                                                       │
└───────────────────────────────────────────────────────┘
Topic: [____________]               [Save draft] [Submit]
```
**Collect Fee (Accountant)**: left = student search & profile card; right = dues table (installment, due, amount, fine, paid, balance) + payment form (mode, amount with "Pay full due" button, reference) + live "allocation preview" before confirming; success → receipt PDF opens in new tab.

**Marks Entry**: spreadsheet-like grid with keyboard navigation (Tab/Enter), per-cell validation (red border + message), progress "42/62 entered", auto-save indicator, Submit disabled until all rows filled or marked absent.

**Student Dashboard**: top row — attendance ring, fee-due card, SGPA card; below — today's timetable timeline, notices list, upcoming exam card.

### 8.7 UX details
- Toasts for success/error (Livewire dispatch → Alpine); confirm modal for destructive actions; form errors under fields + summary; `wire:loading` skeletons; disable buttons while submitting (prevents double submission); remember filters in session; breadcrumb on every page; date format `dd MMM yyyy`; currency `₹1,23,456.00` (Indian grouping) via one helper `Money::format()`.
- Localization: `lang/en`, `lang/gu`; all UI strings through `__()`; language switcher in profile menu; dates/numbers localized.

### 8.8 Frontend technical approach
- **Blade layouts** (`app.blade.php`, `guest.blade.php`, `pdf.blade.php`), **class-based Blade components** for UI primitives, **Livewire 3** components for all interactive pages (tables, forms, attendance, marks grid, notifications), **Alpine** only for UI micro-interactions (dropdowns, modals, toasts), **Chart.js** initialised from a single `charts.js` reading `data-*` JSON that PHP prepared.
- No SPA, no React/Vue. Assets via Vite + Tailwind; production build ignored by git.

---

## 9. Backend Cross-Cutting Concerns

### 9.1 Routing
- `routes/web.php` includes role files: `routes/web/admin.php`, `hod.php`, `faculty.php`, `accountant.php`, `student.php`, `parent.php`, `public.php`. Each group: `Route::middleware(['auth','verified','active','password.changed','role:...'])->prefix('admin')->name('admin.')`.
- Resource routes named consistently (`admin.students.index`). Route model binding uses **route keys that are not guessable** for public links (signed tokens/UUIDs), numeric IDs only behind auth + Policy.
- `routes/api.php` → `/api/v1/*` with `auth:sanctum`, `throttle:api`, ability checks.
- Webhook route `/webhooks/razorpay`: no CSRF, signature-verified, rate-limited, logs raw payload.

### 9.2 Events → Listeners (examples)
| Event | Listeners |
|---|---|
| `StaffInvited` | SendInviteMail |
| `AdmissionApproved` | CreateStudentAccount (inside action), GenerateInvoice, SendWelcome |
| `AttendanceSubmitted` | UpdateAttendanceCache, DispatchShortageCheck (for affected students) |
| `LeaveDecided` | NotifyStudent, ApplyLeaveToAttendance |
| `PaymentRecorded` | GenerateReceiptPdf (queued), SendReceiptMail/SMS, LogActivity |
| `MarksVerified` | NotifyAdmin |
| `ResultsPublished` | NotifyStudentsAndParents (chunked), GenerateMarksheets (queued, lazy) |
| `CertificateIssued` | NotifyStudent |

### 9.3 Queue jobs
`SendNotificationJob`, `GenerateReceiptPdfJob`, `GenerateMarksheetPdfJob`, `ComputeResultsJob` (chunk 200), `BulkImportJob`, `ExportReportJob`, `CheckAttendanceShortageJob`, `RecalculateFinesJob`.
**All jobs must be idempotent**, have `$tries = 3`, `backoff = [60, 300, 900]`, `failed()` handler logging, and unique locks (`ShouldBeUnique`) where double-run is harmful.

### 9.4 Scheduler (`routes/console.php`)
| Time | Task |
|---|---|
| every 5 min | Expire abandoned online payments |
| daily 00:30 | `RecalculateFinesJob` |
| daily 08:00 | Fee due reminders (3 days before / on due date) |
| daily 18:00 | `CheckAttendanceShortageJob` |
| daily 01:00 | Auto-lock attendance sessions older than the edit window |
| daily 02:00 | DB backup + prune old logs (`activitylog:clean`, `queue:prune-failed`) |
`withoutOverlapping()` + `onOneServer()` on all tasks; heartbeat row for the health page.

### 9.5 File handling
Private disk by default; validate MIME + extension + size; random stored names; serve through authorized controller (`Storage::temporaryUrl` or streamed response after Policy check); thumbnails not needed.

### 9.6 Caching
Cache settings, grade scale, current academic year, permission tables, dashboard aggregates (5 min TTL with tags where driver supports). **Never cache per-user authorization decisions longer than the session**; clear on role/permission/setting change.

### 9.7 Error handling & logging
Domain exceptions → friendly flash/422. Unexpected exceptions → generic message with reference id, logged with context (user id, route). Separate log channels: `payments`, `audit`, `jobs`.

### 9.8 API specifics
API Resources for every model; consistent error format; `Accept: application/json` forced on `/api/*`; abilities `student:read`, `faculty:attendance`, etc.

---

## 10. Security Checklist

- [ ] CSRF on all web forms (Livewire handles); webhook exempt + signature verified
- [ ] XSS: escape output (`{{ }}`); never `{!! !!}` with user input; sanitize rich-text notices (HTMLPurifier or restrict to plain text + Markdown)
- [ ] SQL injection: Eloquent/query builder bindings only; no raw string concatenation
- [ ] Mass assignment: `$fillable` explicit on every model (no `$guarded = []`)
- [ ] IDOR: every route with an id is protected by Policy + `visibleTo` scope (tests prove it)
- [ ] Authorization on Livewire actions (Livewire public methods are endpoints!) — call `$this->authorize()` in each action; lock sensitive public properties with `#[Locked]`
- [ ] Passwords hashed (bcrypt/argon), password rules, rate limits, lockout, 2FA for privileged roles
- [ ] Session: secure, httpOnly, SameSite=Lax, regenerate on login, invalidate on password change/deactivation
- [ ] File uploads validated and stored privately; no execution of uploaded files
- [ ] Razorpay secret only in `.env`; amounts always computed **server-side**, never trusted from client
- [ ] HTTPS enforced in production, HSTS, security headers (CSP report-only → enforce), `APP_DEBUG=false`
- [ ] Audit logs for all sensitive operations (login, role change, payment, marks edit, result publish, override)
- [ ] Dependency audit in CI (`composer audit`)
- [ ] Personal data: mask phone/email in lists for roles that don't need full values; student data export/delete on request process documented

---

## 11. Bug-Prevention & Testing Strategy

### 11.1 Root causes of ERP bugs and the guard for each
| Typical bug | Guard |
|---|---|
| Double submission / duplicate rows | DB unique constraints + idempotent actions + disabled buttons + idempotency keys |
| Race conditions (two users, same record) | `DB::transaction` + `lockForUpdate`, optimistic `updated_at` check on edit forms |
| Wrong totals (float rounding) | Integer paise, single `Money` class, single `GradeCalculator`/`AttendanceCalculator` |
| Data leaks between roles | `visibleTo` scopes + Policies + IDOR tests |
| Partial writes | Transactions around every multi-table operation |
| Divide-by-zero / null percentages | Calculators return `null` and UI shows "—" |
| Timezone/date bugs | App timezone `Asia/Kolkata`, store dates as `date`, use `Carbon` immutably (`CarbonImmutable`) |
| N+1 / slow pages | `preventLazyLoading`, eager loading, indexes, pagination everywhere |
| Stale cache | Cache keys cleared in the same service that changes the data |
| Orphan records on delete | Soft deletes + restrict FKs + "in use" checks |
| Job runs twice | Idempotent jobs + `ShouldBeUnique` |
| Payment mismatches | Server-side amounts, signature verify, webhook idempotency, reconciliation report |
| Silent failures | Domain exceptions, failed-job handler, health page |

### 11.2 Test pyramid (Pest)
- **Unit (fast, pure):** `GradeCalculator`, `AttendanceCalculator`, `Money`, `RiskScoreService`, fine calculation, installment allocation, number formatting, enum helpers.
- **Feature (HTTP + DB):** every Action/Service and every route: happy path, validation errors, 403/404 for unauthorized, edge cases from Section 7. Use factories and `RefreshDatabase`.
- **Livewire tests:** list pages (search/sort/filter), forms, attendance grid, marks grid.
- **Integration:** payment flow with `FakeGateway` (callback + webhook race), result processing → publish → marksheet PDF generated, admission approval → account creation → invoice → welcome notification (use `Notification::fake()`, `Queue::fake()`, `Event::fake()` selectively).
- **Browser (optional, Pest v4 / Dusk):** login → mark attendance → logout smoke tests.
- **Coverage target:** ≥ 80% lines overall, **100% on calculators and money/allocation code**. CI fails below the threshold.

### 11.3 Mandatory test cases (minimum)
1. Faculty A cannot mark/see attendance for Faculty B's allocation.
2. Attendance cannot be marked twice; resubmission updates, not duplicates.
3. Locked session blocks faculty edit; HOD override requires reason and logs.
4. Attendance % with 0 sessions → `null`; with leave counted/not counted per setting.
5. Fee payment allocates fine → oldest installment → next; overpayment rejected.
6. Concurrent payments for the same student produce correct totals (simulate with two transactions).
7. Razorpay callback with a bad signature is rejected; duplicate webhook processed once.
8. Late fine recalculation is idempotent (run 3×, same value) and stops after payment.
9. Timetable: faculty/room/division/batch conflicts rejected; different batches in the same slot allowed.
10. Marks > max rejected; absent handling; faculty cannot edit after verify; only Admin publishes; students cannot see unpublished results.
11. SGPA/CGPA golden-value tests (hand-calculated sample sheets, including failed subject and cleared backlog).
12. Admission approval twice → one student, one user; sibling shares parent account.
13. Deactivated user cannot log in and existing sessions/tokens die.
14. Promotion dry-run changes nothing; real run is idempotent; detained students stay.
15. Public verification token cannot be forged or enumerated.

### 11.4 CI pipeline (`.github/workflows/ci.yml`)
Checkout → PHP 8.3 + extensions → composer install (cache) → copy `.env.ci` → MySQL service → `php artisan key:generate && migrate --seed` → `composer lint -- --test` → `composer analyse` → `php artisan test --coverage --min=80` → `composer audit` → (optional) build assets.

### 11.5 Manual QA checklist before submission
Run through each role's full journey on a fresh `migrate:fresh --seed`; test on mobile width; test with 500+ students for performance; try every form with empty, huge, and malicious input; verify every PDF opens and QR verifies; verify emails (use Mailpit) and queue worker running.

---

## 12. Seed / Demo Data

`php artisan migrate:fresh --seed` must give a fully demo-able system:
- `RolePermissionSeeder` (idempotent), `SettingsSeeder`, `GradeScaleSeeder`, `PeriodSeeder`.
- `DemoDataSeeder` (guard: only in non-production): 1 academic year, 3 departments, 5 courses, 6 semesters each, ~40 subjects, 4 divisions, 12 faculty, 1 accountant, 1 admin, **240 students** with guardians, timetable, 6 weeks of attendance with realistic variance (some below 75%), fee structures + invoices with some paid/partial/overdue, one exam with marks, one published result.
- Known demo logins listed in `README.md` (e.g., `admin@demo.test / Password@123`), **only seeded when `APP_ENV != production`**.
- Factories for every model with realistic Indian names/phones (`fakerphp` locale `en_IN`).

---

## 13. DevOps, Setup & Deployment

### 13.1 Local setup (document in README)
```bash
git clone <repo> && cd college-erp
cp .env.example .env
composer install
php artisan key:generate
# Docker (recommended): docker compose up -d   (app, mysql, redis, mailpit, queue, scheduler)
php artisan migrate:fresh --seed
php artisan storage:link
npm install && npm run dev
php artisan queue:work   # or via docker service
php artisan schedule:work
```
### 13.2 Docker services
`app` (php-fpm 8.3), `nginx`, `mysql:8`, `redis`, `mailpit` (mail testing), `queue` (artisan queue:work), `scheduler` (schedule:work), `node` (vite dev).

### 13.3 Environment variables (`.env.example` must list all)
`APP_*`, `DB_*`, `REDIS_*`, `QUEUE_CONNECTION=redis`, `CACHE_STORE=redis`, `SESSION_DRIVER=redis`, `MAIL_*`, `RAZORPAY_KEY`, `RAZORPAY_SECRET`, `RAZORPAY_WEBHOOK_SECRET`, `SMS_DRIVER=log`, `SMS_API_KEY`, `APP_TIMEZONE=Asia/Kolkata`, `COLLEGE_NAME`, `FILESYSTEM_DISK=private`.

### 13.4 Production checklist
`APP_DEBUG=false`; `php artisan config:cache route:cache view:cache event:cache`; Supervisor for queue workers; cron for scheduler; HTTPS; backups tested by restoring; log rotation; error monitoring (Sentry/Flare optional).

---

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

## 15. Documentation & Viva Preparation

**Deliverables:** `README.md` (setup, demo logins, architecture summary), `docs/ERD.md` (Mermaid ER diagram), `docs/API.md`, `docs/USER_MANUAL.md` (role-wise with screenshots), `docs/DECISIONS.md`, test report (coverage screenshot), demo video script.

**Likely viva questions — be ready:**
1. Why Service/Action layer instead of fat controllers? (testability, reuse, single responsibility)
2. How do you prevent two users from creating a conflicting timetable slot or paying twice? (unique indexes, transactions, row locks, idempotency)
3. Why store money as integer paise? (floating-point errors)
4. How is a student's data protected from other students/parents? (Policies, `visibleTo` scopes, tests)
5. How does the Razorpay flow ensure the amount can't be tampered? (server-side amount, signature verify, webhook)
6. How are SGPA/CGPA calculated? (formula in Module 11)
7. What runs in background and why? (queues: PDFs, mail/SMS, result processing; scheduler: fines, alerts)
8. How would you scale this? (Redis, read replicas, queue workers, caching, indexing, chunked jobs)
9. How do you audit sensitive changes? (activitylog + override/revision tables)
10. What would you add next? (multi-college tenancy, mobile app on the API, biometric/face attendance integration)

---

## 16. Definition of Done

A task is done only when **all** are true:
- [ ] Meets the module's Rules and handles listed Edge cases
- [ ] Logic in Service/Action (no business logic in controller/Blade/Livewire view)
- [ ] FormRequest/Form Object validation + Policy authorization implemented
- [ ] Multi-table writes wrapped in transactions; unique constraints present
- [ ] Reusable components used (no copy-pasted logic)
- [ ] Pest tests written and passing (happy, validation, authorization, edge)
- [ ] Pint + Larastan clean; no N+1 (lazy-loading prevention doesn't throw)
- [ ] UI has loading/empty/error/success states and works on mobile width
- [ ] Audit log / notifications wired where the module requires
- [ ] `PROGRESS.md` updated; decisions recorded in `docs/DECISIONS.md`

---

### Appendix A — Enum reference (create in `app/Enums`)
`UserStatus {Invited, Active, Inactive, Suspended}` • `AttendanceStatus {Present, Absent, Late, Leave}` • `SessionStatus {Open, Locked}` • `LeaveStatus {Pending, Approved, Rejected, Cancelled}` • `AdmissionStatus {Submitted, UnderReview, DocumentsPending, Approved, Rejected, Waitlisted}` • `StudentStatus {Active, Detained, PassedOut, Dropped, TcIssued}` • `FeeStatus {Pending, Partial, Paid, Overdue, Cancelled}` • `PaymentMode {Cash, Cheque, Dd, Upi, Online}` • `PaymentStatus {Initiated, Captured, Failed, Refunded}` • `ExamType {Internal, External, Practical, Supplementary}` • `ExamStatus {Draft, Scheduled, MarksEntry, Verification, Published}` • `MarkStatus {Draft, Submitted, Returned, Verified, Published}` • `ResultStatus {Pass, Fail, Atkt, Absent, Withheld}` • `CertificateType {Bonafide, Character, Tc, MarksheetCopy}` • `AudienceType {All, Role, Department, Course, Division}`

### Appendix B — Default settings (`config/erp.php`, overridable in Settings UI)
```php
return [
    'attendance' => ['min_percent' => 75, 'warn_buffer' => 5, 'edit_window_hours' => 48,
                     'leave_counts_as_present' => true, 'late_counts_as_present' => true,
                     'alert_cooldown_days' => 7, 'qr_token_ttl_seconds' => 60],
    'fees'       => ['fine_per_day_paise' => 1000, 'grace_days' => 3, 'max_fine_paise' => 500000,
                     'reminder_days_before' => 3],
    'exams'      => ['atkt_limit' => 2, 'block_hall_ticket_if_defaulter' => true],
    'leave'      => ['backdate_days' => 7],
    'risk'       => ['attendance' => 40, 'failed_subject' => 30, 'fee_overdue' => 20, 'pending_assignments' => 10,
                     'high' => 50, 'medium' => 30],
    'grades'     => [ // percent_min => [grade, points]
        90 => ['O', 10], 80 => ['A+', 9], 70 => ['A', 8], 60 => ['B+', 7],
        55 => ['B', 6], 50 => ['C', 5], 40 => ['P', 4], 0 => ['F', 0],
    ],
    'timezone' => 'Asia/Kolkata',
];
```

### Appendix C — Sample golden test (SGPA)
Semester with 3 subjects: S1 (4 credits, grade A+, 9), S2 (3 credits, grade B, 6), S3 (3 credits, **F**, 0).
`SGPA = (4×9 + 3×6 + 3×0) / (4+3+3) = 54 / 10 = 5.40`; result = `atkt` (1 failure ≤ limit 2). Credits earned = 7.

### Appendix D — Sample golden test (fee allocation)
Installments: #1 ₹25,000 due 01-Jul (paid ₹0, fine ₹500), #2 ₹25,000 due 01-Jan. Payment ₹26,000 → fine ₹500 → #1 principal ₹25,000 → ₹500 to #2. Result: #1 `paid`, #2 `partial` (₹24,500 left). Overpayment of ₹60,000 on a ₹50,500 outstanding → rejected.

---
*End of roadmap. Build phase by phase, keep tests green, and keep this file updated if decisions change.*
