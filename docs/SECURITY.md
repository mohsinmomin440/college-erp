# Security Architecture & Hardening Verification (Phase 7B)

This document summarizes how the College ERP enforces every control in [docs/roadmap/10-security.md](roadmap/10-security.md), along with the Phase 7B codebase audit findings and the tests that verify them.

## 1. Security Checklist Mapping

| # | Control | Enforcement Mechanism | Primary Evidence & Files | Proving Tests |
|---:|---|---|---|---|
| 1 | **CSRF & Webhook Signature** | Web forms use Laravel CSRF (`PreventRequestForgery`) and Livewire tokens; only `webhooks/*` is excluded (`bootstrap/app.php`). Razorpay webhook checks `X-Razorpay-Signature` on raw payload and deduplicates `event_id` in `webhook_events`. | `bootstrap/app.php`, `routes/web/public.php`, `RazorpayWebhookController`, `OnlinePaymentService::webhook()` | `tests/Feature/Fees/OnlinePaymentTest.php`, `tests/Feature/Auth/LoginTest.php` |
| 2 | **XSS Prevention** | Blade `{{ }}` escaping across views; Markdown content rendered solely through `SafeMarkdown::render()` (`html_input => 'strip'`, `allow_unsafe_links => false`). All 6 `{!! !!}` sites audited (see §2). | `app/Support/SafeMarkdown.php`, `resources/views/**` | `tests/Unit/Support/SafeMarkdownTest.php`, `tests/Feature/Notices/NoticeManagementAndDeliveryTest.php`, `tests/Feature/Assignments/AssignmentAndSubmissionTest.php` |
| 3 | **SQL Injection** | Eloquent / Query Builder parameter bindings everywhere. Codebase scan confirmed zero interpolated user variables in raw SQL (`whereRaw`, `selectRaw`, `orderByRaw`) — all raw fragments are static SQL/aggregates (see §3). | `app/Livewire/Base/BaseDataTable.php`, `app/Livewire/Base/Table/Column.php` | `tests/Feature/Core/BaseDataTableTest.php`, `tests/Feature/Students/StudentManagementTest.php` |
| 4 | **Mass Assignment** | Zero `$guarded = []`; every concrete model under `App\Models` explicitly declares `#[Fillable([...])]` or `$fillable`. Verified automatically via reflection on every CI run. | `app/Models/*.php` | `tests/Unit/ArchitectureTest.php` |
| 5 | **IDOR & Record Scoping** | All routes use `Portal` auth + middleware + Policies (`AppServiceProvider::boot()`), `VisibleTo` model scopes, `Gate::authorize()`, and API `AuthorizesApiStudent` checks returning `404` outside caller scope. | `app/Policies/*.php`, `app/Models/*.php`, `app/Http/Controllers/Api/V1/Concerns/AuthorizesApiStudent.php` | `tests/Feature/Students/StudentManagementTest.php`, `tests/Feature/Fees/FeeCollectionTest.php`, `tests/Feature/Exams/MarksAndResultsTest.php`, `tests/Feature/Api/ApiStudentAndParentTest.php`, `tests/Feature/Api/ApiFacultyAttendanceTest.php` |
| 6 | **Livewire Authorization & `#[Locked]`** | Reflection audit across all Livewire components completed in Phase 7B (7 gaps closed, see §4). Every public write action checks `$this->authorize()` or `abort_unless()`, and sensitive state IDs use `#[Locked]`. | `FeeStructureIndex`, `FeeReports`, `MarkSession`, `TodayLectures`, `Substitutions`, `LeaveApprovals`, `MyLeave`, `ManagesStaffAccounts` | `tests/Feature/System/SecurityHardeningTest.php` |
| 7 | **Passwords, Throttling & 2FA** | `Password::min(10)->mixedCase()->numbers()->symbols()`, password history (`3`), timing-safe dummy hashing, login rate limit (`5/min`), account lockout (`10` failures -> `15 min`), mandatory TOTP + `8` recovery codes for `super-admin`/`admin`/`accountant`, API rate limit (`60/min`). | `AppServiceProvider`, `LoginService`, `TwoFactorService`, `EnsureTwoFactorEnabled` | `tests/Feature/Auth/LoginTest.php`, `tests/Feature/Auth/PasswordTest.php`, `tests/Feature/Auth/SecurityMiddlewareTest.php`, `tests/Feature/Api/ApiAuthTest.php` |
| 8 | **Session Security** | `config/session.php` configures `secure` (true in `production` by default via `SESSION_SECURE_COOKIE`), `http_only = true`, `same_site = 'lax'`; login regenerates session ID; logout invalidates & regenerates CSRF token; `AuthenticateSession` invalidates other devices on password change; `EnsureActiveUser` logs out deactivated accounts. | `config/session.php`, `CompletesLogin`, `LoginController`, `EnsureActiveUser`, `bootstrap/app.php` | `tests/Feature/Auth/LoginTest.php`, `tests/Feature/Auth/PasswordTest.php`, `tests/Feature/Auth/SecurityMiddlewareTest.php` |
| 9 | **Private File Uploads** | Files stored on private `local` disk (`storage/app/private`) using `Str::random(40)` filenames (`UploadService`), never publicly linked; streamed strictly through authorized controllers with `X-Content-Type-Options: nosniff`. Pluggable `FileScanner` interface uses `NullFileScanner` in local/dev (documented in `docs/DECISIONS.md`). | `app/Services/Core/UploadService.php`, `FileController`, `ReportExportController` | `tests/Feature/Students/AdmissionApplyTest.php`, `tests/Feature/Students/StudentPrivacyExportTest.php`, `tests/Feature/Reports/ReportsHubAndExportTest.php` |
| 10 | **Payment Gateway Secrets & Amounts** | `RAZORPAY_KEY`, `RAZORPAY_SECRET`, and `RAZORPAY_WEBHOOK_SECRET` reside only in `.env` (`config/services.php`). Server computes and validates invoice balance inside `DB::transaction()` + `lockForUpdate()`; checkout callback & webhook verify HMAC signatures. | `config/services.php`, `RazorpayGateway`, `OnlinePaymentService`, `PaymentCallbackController`, `RazorpayWebhookController` | `tests/Feature/Fees/OnlinePaymentTest.php` |
| 11 | **HTTPS, Security Headers & Debug Guard** | `URL::forceScheme('https')` in production (`AppServiceProvider`). `SecurityHeaders` sets `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy: camera=(self), microphone=(), geolocation=()`, `Content-Security-Policy-Report-Only`, and `Strict-Transport-Security` (when `production && isSecure()`). `/system/health` alerts if `APP_DEBUG=true` in production. | `App\Http\Middleware\SecurityHeaders`, `AppServiceProvider`, `SystemHealthService`, `bootstrap/app.php` | `tests/Feature/System/SecurityHardeningTest.php`, `tests/Feature/System/SystemHealthAndBackupTest.php` |
| 12 | **Audit Trail** | `HasAuditTrail` + explicit `activity('audit')` events capture auth events, role changes, fee collections/concessions/refunds/waivers, mark edits/verifications/publishes, post-lock attendance overrides, queue retries/forgets, and `privacy_export` events; viewable and exportable at `/system/audit-logs`. | `HasAuditTrail`, `AuthAuditService`, `StudentPrivacyExportService`, `AuditLogIndex`, `HealthPage` | `tests/Feature/System/SettingsAndAuditTest.php`, `tests/Feature/Students/StudentPrivacyExportTest.php`, `tests/Feature/System/SystemHealthAndBackupTest.php` |
| 13 | **Dependency Audit** | `composer audit` executed in `.github/workflows/ci.yml` and before releases (0 advisories reported). | `.github/workflows/ci.yml`, `composer.lock` | `composer audit` |
| 14 | **Personal Data Masking & Privacy Export** | Phone and email masked via `DataMask` on list views for Faculty/Student/Parent while unmasked for Super Admin/Admin/HOD/Accountant (see §5). Super Admin / Admin can export student personal data ZIP archives (`GET /students/{student}/export`); hard deletion is disallowed by retention policy (see §6). | `DataMask`, `StudentIndex`, `StaffIndex`, `StudentPrivacyExportService`, `StudentPrivacyExportController`, `ExportStudentDataJob` | `tests/Unit/Support/DataMaskTest.php`, `tests/Feature/System/SecurityHardeningTest.php`, `tests/Feature/Students/StudentPrivacyExportTest.php` |

---

## 2. Audit of Raw Blade Output (`{!! !!}`)

All 6 `{!! !!}` occurrences across `resources/views/` were inspected:

1. `resources/views/account/two-factor.blade.php:30` (`{!! $qr !!}`): inline SVG generated server-side by `BaconQrCode` inside `TwoFactorService`.
2. `resources/views/livewire/assignments/me.blade.php:73` (`{!! $assignment->descriptionHtml() !!}`): rendered by `SafeMarkdown::render()`.
3. `resources/views/livewire/assignments/show.blade.php:31` (`{!! $assignment->descriptionHtml() !!}`): rendered by `SafeMarkdown::render()`.
4. `resources/views/livewire/notices/show.blade.php:24` (`{!! $notice->bodyHtml() !!}`): rendered by `SafeMarkdown::render()`.
5. `resources/views/livewire/base/data-table.blade.php:84` (`{!! $column->value($row) !!}`): only outputs strings from columns flagged `->html()`, each of which renders `partials.badge` or explicitly escapes URLs/text via `e()`.
6. `resources/views/livewire/base/import.blade.php:21` (`{!! $note !!}`): hardcoded instructional guidance from `BaseImportPage::notes()` subclasses; `MarksImportPage::notes()` wraps database labels in `e()`.

---

## 3. Audit of Raw SQL Expressions

A full scan across `app/` for `whereRaw`, `selectRaw`, `orderByRaw`, and `havingRaw` confirmed every usage is a static literal (`1 = 0`, `1`) or aggregate/CASE projection (`COUNT`, `SUM`, `COALESCE`, `YEAR()`, `MONTH()`). Zero user-supplied variables are concatenated into raw SQL; sorting and searching in `BaseDataTable` whitelist columns declared with `Column::sortable()` / `Column::searchable()`.

---

## 4. Livewire Action & Property Audit

A reflection scan across all concrete components in `App\Livewire\` checked every public action method and mutable public state property:

- **Fixed in Phase 7B:**
  - `App\Livewire\Fees\FeeStructureIndex`: added `#[Locked]` on `$generatingId`.
  - `App\Livewire\Fees\FeeReports`: added `abort_unless(auth()->user()?->canAny(['fees.collect', 'fees.structure.manage']), 403)` to `exportCollection()` and `exportDefaulters()`.
  - `App\Livewire\Attendance\MarkSession`: added `$this->authorize('mark', $this->session())` to `setAll()`, `invert()`, and `refreshRoll()`.
  - `App\Livewire\Attendance\TodayLectures`: added `abort_unless($this->actor()->can('attendance.mark'), 403)` to `open()` and `openExtra()`.
  - `App\Livewire\Attendance\Substitutions`: added `abort_unless($this->actor()->can('attendance.override'), 403)` to `assign()`.
  - `App\Livewire\Leave\LeaveApprovals`: added `abort_unless($this->actor()->can('leave.approve'), 403)` to shared `decide()` handler (`approve()` / `reject()`).
  - `App\Livewire\Leave\MyLeave`: added `abort_unless($this->actor()->student()->exists(), 403)` to `apply()` and `cancel()`.
- **Verified Existing Guards:**
  - `ManagesStaffAccounts` re-queries `User::visibleTo()` and calls `$this->authorize()` before every staff mutation.
  - `AcademicYearIndex`, `BatchIndex` (`MasterDataTable`), `CloneYear`, `StudentPromote`, `StudentShow`, `TimetableBuilder`, `AdmissionReview`, `ExamIndex`, `ExamShow`, `MarkSheetEditor`, `RevaluationQueue`, `CertificateIndex`, `FeeApprovals`, `StudentLedger`, `PayOnline`, `AssignmentIndex`, `AssignmentShow`, `MaterialIndex`, `MyAssignments`, `NoticeManage`, `RoleIndex`, `RoleEdit`, `UserRoles`, `SettingsPage`, `AuditLogIndex`, `HealthPage` enforce policy/permission gates on actions and use `#[Locked]` for model primary IDs.

---

## 5. Personal Data Masking Rules (`DataMask`)

| Column / Context | Super Admin, Admin, HOD, Accountant | Faculty, Student, Parent |
|---|---|---|
| `StudentIndex` Mobile | Full (`9876543210`), searchable | Masked (`98******10`), search disabled |
| `StudentIndex` Email | Full (`user@college.edu`), searchable | Masked (`us***@college.edu`), search disabled |
| `StaffIndex` Email | Full | Masked (`fa***@college.edu`) |

---

## 6. Student Data Export & Deletion / Retention Policy

- **Export on request (Data Portability):**
  - Authorized via `StudentPolicy::exportData()` (**Super Admin** and **Admin** only; `403` for all other roles including HOD, Accountant, Faculty, Student, and Parent).
  - Triggered from `StudentShow` (`Export data (ZIP)` -> `GET /students/{student}/export`).
  - Produces a private ZIP containing `student-data.json` (profile, guardians, enrollments, subject & overall attendance summary, fee invoices/installments/payments/receipts, exam results & subjects, uploaded document metadata) plus stored files (photo and admission documents) under `documents/`.
  - Requests for students with `> 500` historical records automatically queue `ExportStudentDataJob`, store the encrypted-at-rest local archive under `exports/{actor_id}/`, and notify the requester with `ReportReadyNotification`.
  - Every export records an audit entry (`event = 'privacy_export'`) attributed to the acting Admin/Super Admin.
- **Deletion / Erasure Policy:**
  - Student records are **never hard-deleted** because transcripts, mark sheets, fee ledgers, numbered receipts, and statutory attendance registers must remain immutable and auditable.
  - Upon withdrawal, transfer, or approved erasure/retention closure request, the student record transitions to `StudentStatus::Dropped` or `StudentStatus::TcIssued` and the linked `User` account is deactivated (`UserStatus::Inactive`), which revokes web sessions and API tokens immediately while preserving academic/financial integrity.

---

## 7. Security Headers & CSP Rollout Note

`SecurityHeaders` currently emits `Content-Security-Policy-Report-Only` so Livewire inline hydration scripts, Tailwind styles, and Razorpay Checkout scripts can be observed on staging without breaking workflows. Once deployment verification confirms zero violation reports, switch the header name in `App\Http\Middleware\SecurityHeaders` from `Content-Security-Policy-Report-Only` to `Content-Security-Policy` (or add nonce injection if tightening `unsafe-inline`).
