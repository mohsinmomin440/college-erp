# Phase 6: Notices, Assignments, Dashboards, Reports, Analytics (build brief)

You are building **Phase 6** of a Laravel College ERP. Phases 0–5 are finished, merged into `main` and green (483 tests).
This brief has every rule you need. Where it is silent, take the **safest** option and record it in `docs/DECISIONS.md`.
**Do not start Phase 7.**

---

## 0. Read first (in this order, and only these)

1. `CLAUDE.md` (project rules: binding)
2. `docs/roadmap/00-protocol.md`, `docs/roadmap/14-phases.md`, `PROGRESS.md` (root)
3. `docs/roadmap/03-architecture.md` (layering + Reusability Catalogue §3.4)
4. `docs/roadmap/06-database.md` §6.8, `docs/roadmap/07-modules.md` Modules 12, 13, 15, 16
5. `docs/roadmap/08-ui-ux.md` §8.4 (dashboards), §8.7–8.8 (UX + Chart.js approach)
6. `docs/roadmap/05-roles-permissions.md` §5.4–5.5, `docs/roadmap/10-security.md`, `docs/roadmap/11-testing.md`, `docs/roadmap/16-dod.md`
7. `docs/DECISIONS.md`: every "Not built in Phase N" list that mentions **Phase 6**. These items belong to you (attendance report exports, fee report PDF + reports hub, fee dashboards, rank list / subject analysis PDF).
8. **Existing code you must reuse** (read it before writing anything new):
   - Reports: `app/Services/Attendance/AttendanceReportService.php`, `app/Services/Fees/FeeReportService.php`, `app/Services/Exams/ResultReportService.php`, `app/Services/Attendance/AttendanceCalculator.php`
   - `app/Exports/ArrayExport.php`, `app/Services/Core/PdfService.php`, `app/Services/Core/UploadService.php`, `app/Services/Core/SettingsService.php` (+ the `setting()` helper)
   - `app/Livewire/Base/BaseDataTable.php`, `BaseForm.php`, `BaseImportPage.php`
   - `app/Livewire/Account/Notifications.php` (current notification page), `app/Notifications/Concerns/MailAndDatabase.php`
   - `app/Http/Controllers/DashboardController.php`, `app/Support/ActiveRole.php`, `resources/views/dashboards/*.blade.php` (skeletons to replace)
   - `config/navigation.php`: **`Reports` (`reports.index`), `Settings` (`settings.index`) and `Audit Log` (`audit.index`) entries already exist** and are hidden only because those routes don't exist yet. Use exactly those route names.
   - `app/Support/Authorization/PermissionMatrix.php` (permissions already seeded: `notices.manage`, `notices.view`, `assignments.manage`, `assignments.submit`, `assignments.view`, `reports.view`, `reports.export`, `settings.manage`, `audit.view`).
   - The Phase 5 code (`app/Services/Exams/*`) as the reference pattern for services, policies, `visibleTo` scopes and tests.

### ⚠️ Hard safety rules
- **There is no `.env.testing`.** `--env=testing` hits the **dev** database. **Never** run `migrate:fresh`, `db:wipe` or `migrate:refresh` with `--env=testing`. Tests use `college_erp_test` through `phpunit.xml`; just run `php artisan test`.
- Do not run `migrate:fresh` on the dev DB. Use `php artisan migrate`, then run only your new seeder.
- **One new dependency is allowed: the npm package `chart.js`** (it is in roadmap §2). Record it in DECISIONS. **No other composer/npm packages.** Markdown uses Laravel's built-in `Str::markdown()` (league/commonmark ships with Laravel). Do not add HTMLPurifier.
- Do not edit earlier phases' migrations. Add new migrations only.
- Work on branch **`phase-6-dashboards`** from `main`. Commit after each sub-phase with Conventional Commits. **Do not push, open a PR or merge.**

---

## 1. Project rules (repeated because they are checked)

- `declare(strict_types=1);` everywhere. **Business logic only in Services/Actions.** Controllers and Livewire only orchestrate; Blade has no logic.
- FormRequests / Livewire form objects for validation; Policies for every authorization. **Call `$this->authorize()` (or the policy) in every public Livewire action, including `updatedX` hooks that write.** Use `#[Locked]` on ids.
- Multi-table writes inside `DB::transaction()`; `lockForUpdate()` where two users can race.
- Backed Enums (`label()`, `color()`, `HasOptions`) for every status/type.
- DB unique constraints for every uniqueness rule. FKs: `restrictOnDelete()` for history, `cascadeOnDelete()` only for pure children.
- No N+1 (`preventLazyLoading` is on and throws in tests). Dashboards and reports must use **aggregate queries**, never a loop of per-row queries.
- Domain exceptions in `App\Exceptions\Domain\*` (extend `DomainException`): add `NoticeException`, `AssignmentException`, `ReportException`, `SettingsException`.
- Audit: use the `HasAuditTrail` trait on the new models; settings changes, notice publish/delete and grading must appear in the activity log.
- Money is integer paise (`Money`); show it with `Money::format()`. Percentages use `null` when the denominator is 0, and the UI shows "—".
- **Never output user-entered or database text with `{!! !!}`.** The only allowed raw output is HTML **you** produce from `Str::markdown()` with safe options (see 3.1), or a value wrapped in `e()`.
- **Files written to disk inside a transaction must be deleted if it rolls back** (see `CertificateService::transactionWithFileCleanup()` and `UploadService::deleteFiles()`).

### Lessons from the Phase 5 review (avoid these)
Phase 5 shipped with bugs that only showed up when the data was in a **later state** than the happy path: a promoted student missing from a supplementary exam, a dropped student still getting a result, a revaluation that didn't reach CGPA. For every list of "who" in this phase (notice audience, assignment roster, dashboard counts, risk list), write down **which student/staff statuses are included** (active, detained, promoted, dropped, tc_issued, passed_out; user inactive) and test at least one non-active case. Also test that the old state stays correct after the change.

---

## 2. Sub-phases and order

| Sub-phase | Scope | Commit |
|---|---|---|
| **6A** | Notices, notice reads, notification bell + center, notification preferences | `feat(notices): phase 6A — notices, notification center, preferences` |
| **6B** | Assignments, submissions, grading, study material | `feat(assignments): phase 6B — assignments, submissions, study material` |
| **6C** | Settings UI, audit log viewer | `feat(system): phase 6C — settings UI, audit log viewer` |
| **6D** | Reports hub (all reports, Excel + PDF, queued exports), at-risk detection | `feat(reports): phase 6D — reports hub, exports, at-risk students` |
| **6E** | Role dashboards with charts | `feat(dashboards): phase 6E — role dashboards with charts` |

Run `composer lint`, `composer analyse` and `php artisan test` **green before every commit**.

---

## 3. Sub-phase 6A: Notices and notifications

### 3.1 Data
- `notices`: title (≤ 200), body (text, **Markdown**, ≤ 10 000 chars), audience_type (`AudienceType` enum: `All, Role, Department, Course, Division`), audience_ids json (role names for `Role`, ids for the others; empty for `All`), attachment_upload_id nullable (FK uploads), publish_at datetime (null = now), expires_at nullable, is_pinned bool, created_by, ➕ `notified_at` nullable, timestamps, softDeletes. Index (publish_at), (expires_at).
- `notice_reads`: notice_id (cascade), user_id, read_at; **unique(notice_id, user_id)**.
- ➕ `users.notification_settings` json nullable (preferences, see 3.4).
- Rendering: `Str::markdown($body, ['html_input' => 'strip', 'allow_unsafe_links' => false])`. Put it in one place (`Notice::bodyHtml()` or a small `Support\SafeMarkdown`) and test that `<script>` and `javascript:` links do not survive.

### 3.2 Rules (`NoticeService`)
- **Who may post what** (`NoticePolicy` + service checks):
  - Super Admin / Admin (`notices.manage`): any audience.
  - HOD: `Department` = own department only, or `Course` / `Division` inside their department. Not `All` or `Role`.
  - Faculty: `Division` only, and only divisions where they have a `subject_allocations` row in the current academic year ("class" in the matrix).
  - Everyone else: read only.
  - Validate the audience ids exist and are in scope; otherwise throw `NoticeException`.
- `publish_at` may be in the future (scheduled). `expires_at` must be after `publish_at`. Editing is allowed by the author or an Admin; **after publish, the audience cannot be changed** (it may have been notified already). Delete = soft delete (author or Admin).
- Attachment: optional, private disk via `UploadService`, ≤ 10 MB, pdf/doc/docx/jpg/png. Download through a controller with policy check (same as certificates).
- **Visibility** (`Notice::scopeVisibleTo(User)`): published (`publish_at ≤ now`), not expired, not deleted, and the user is in the audience:
  - `All`: everyone signed in.
  - `Role`: the user has any listed role.
  - `Department`: staff whose `faculties.department_id` is listed; students whose course's department is listed; parents whose child's course's department is listed.
  - `Course`: students of that course (and their parents).
  - `Division`: students whose **current** division is listed (and their parents), plus the faculty allocated to that division in the current year.
  - **Status rule:** students with status `dropped`, `passed_out` or `tc_issued` and users who are not `active` see nothing new. Record this. Admin/Super Admin see every notice (for management), and the author always sees their own.
  - Order: pinned first, then `publish_at` desc.
- **Read tracking:** opening a notice inserts into `notice_reads` (idempotent, `insertOrIgnore`). Unread count = visible notices without a read row. Provide "Mark all read".

### 3.3 Notifications on publish
- `PublishNoticesJob` (every 5 minutes, `withoutOverlapping()->onOneServer()`, `ShouldBeUnique`): for notices where `publish_at ≤ now`, `notified_at IS NULL` and not expired or deleted, set `notified_at` **first** inside a locked transaction (so a second run does nothing), then dispatch `NoticePosted` → listener sends `NoticePostedNotification` to every recipient **in chunks of 500**. A notice with `publish_at = now` is handled by the same path; don't send it twice.
- Create **`App\Services\Notifications\NotificationDispatcher`** (it is in the §3.4 catalogue): `send(iterable|Builder $users, Notification $n, string $category)`. It chunks, skips inactive users and respects preferences. Use it for notices. Do **not** refactor the existing Phase 3–5 notifications onto it unless it is a one-line change; record what you did.
- Recipient resolution lives in one method (`NoticeAudience::users(Notice): Builder`) shared by visibility tests and sending, so the two can never disagree.

### 3.4 Notification center and preferences
- **Bell in the top bar** (`resources/views/layouts/app.blade.php`): a small Livewire component with `wire:poll.30s`, the unread count (database notifications + unread notices, two separate badges or one sum; your choice, recorded), and a dropdown of the latest 5 with "Mark read" and a link to `/notifications`.
- Extend the existing `/notifications` page: filter read/unread, mark one read, mark all read, pagination.
- **Preferences** (`/account/notifications/preferences`): per category, a "send email too" toggle. In-app is always on. Categories (enum `NotificationCategory`): `notices, attendance, leave, fees, exams, certificates`. Security mails (invite, password reset, 2FA) are **always** sent and are not listed.
  - Store in `users.notification_settings` (`{"mail": {"notices": false, ...}}`). Default: mail **on** for everything except `notices` (default off, to avoid mass mail). Record it.
  - Apply them in `Notifications\Concerns\MailAndDatabase::via()`. Each existing notification declares its category (a `category()` method or an attribute). Test that turning mail off for `fees` drops the mail channel for `PaymentReceivedNotification` but keeps `database`.
- SMS stays out of scope (no provider; see DECISIONS Phase 3).

### 3.5 Pages
`/notices` (board for everyone with `notices.view`: pinned + list, search, unread dot), `/notices/{notice}` (detail, marks read), `/notices/manage` (authors: list with status Scheduled/Live/Expired, create/edit modal, delete). Menu entries in `config/navigation.php`.

### 3.6 Tests 6A
- Audience matrix: one test per audience type proving who sees it and who doesn't, including a parent via a child, a **dropped** student (sees nothing), a student who **changed division** (sees the new division's notices, not the old one's), and an inactive user.
- HOD cannot post to another department or to `All` (exception + 403 on the Livewire action). Faculty only to their allocated divisions.
- A scheduled notice is invisible before `publish_at`; the job notifies once; run the job 3× and there is still one notification per user; an expired notice is hidden.
- `notice_reads` unique; the unread count decreases.
- Markdown sanitising (script tag, `javascript:` link, raw HTML stripped).
- Preferences change the mail channel; security notifications ignore them.
- Attachment download: a user outside the audience gets 403.

---

## 4. Sub-phase 6B: Assignments and study material

### 4.1 Data
- `assignments`: subject_allocation_id, title, description (text, plain or Markdown via the same safe renderer), due_at datetime, max_marks (unsigned small int, ≥ 1), attachment_upload_id nullable, allow_late bool, created_by, timestamps, softDeletes. Index (subject_allocation_id, due_at).
- `assignment_submissions`: assignment_id, student_id, upload_id, submitted_at, is_late bool, marks decimal(5,2) null, feedback text null, graded_by null, graded_at null, timestamps; **unique(assignment_id, student_id)**.
- `study_materials`: subject_id, ➕ academic_year_id, title, description nullable, upload_id, uploaded_by, timestamps, softDeletes. Index (subject_id, academic_year_id).

### 4.2 Rules (`AssignmentService`, `SubmissionService`, `StudyMaterialService`)
- **Create/edit/delete assignment:** only the faculty of that `subject_allocation` (permission `assignments.manage`); HOD/Admin can view. `due_at` must be in the future when created. Editing `due_at` after submissions exist is allowed only to extend it. Delete is blocked once any submission exists (throw `AssignmentException`).
- **Roster (who must submit):** students with an enrollment in the allocation's (academic year, semester, division), status `active` or `detained`, and student status not `dropped`/`tc_issued`. If the allocation has a `batch_id`, only students in that batch (`student_batches`). Write this in one method and reuse it for the grading list, the "pending" count and the risk score.
- **Submit** (`assignments.submit`, student only, own record):
  - File ≤ **10 MB**, extensions/MIME **pdf, doc, docx, zip, jpg, png** (check both), stored privately via `UploadService` under `assignments/{assignment}/{student}`.
  - **Virus-scan hook:** a `Contracts\FileScanner` interface (`scan(UploadedFile): bool`) bound to `Services\Core\NullFileScanner` (always clean). If it returns false, reject. Record that no real scanner is wired.
  - Before `due_at`: allowed; a **resubmission replaces** the previous file (the old file is deleted **after commit**, the new one is deleted if the transaction fails).
  - After `due_at`: allowed only if `allow_late` and no submission exists yet; `is_late = true`. No replacing after the due date.
  - Never once the submission has been **graded**.
  - Students not on the roster get 403.
- **Grade** (allocation faculty): marks `0 ≤ marks ≤ max_marks`, max 2 decimals (reuse `GradeCalculator::tryParseHundredths` for parsing; no floats), feedback optional (≤ 2000). Re-grading is allowed and logged. The student sees marks + feedback only after grading.
- **Pending** for a student = assignments of their roster whose `due_at` has passed and that have no submission (used by dashboards and risk).
- **Files** are served through a controller after a policy check (`UploadService::response()`), the same pattern as certificates. Signed temporary URLs are not needed; record this.
- **Study material:** a faculty with an allocation of that subject in the current year uploads (title, file ≤ 20 MB, pdf/doc/docx/ppt/pptx/zip). Students enrolled in that subject's semester **in that academic year** can list and download; parents can't. The uploader, HOD and Admin can delete.

### 4.3 Pages
- Faculty: `/assignments` (my assignments per allocation; counts submitted / roster / graded), `/assignments/{assignment}` (roster with status Submitted / Late / Missing, download, grade inline), `/materials` (upload, list).
- Student: `/assignments/me` (due, submitted, graded, overdue; submit/resubmit), `/materials/me`.
- Parent: read-only view of a child's assignments (`assignments.view`), with a child switcher.

### 4.4 Tests 6B
Roster: batch allocation limits students, and dropped and other-division students are excluded. Submit before due → resubmit replaces (one row, old file gone). After due: without `allow_late` rejected; with `allow_late` flagged late, and a second attempt is rejected. After grading, resubmission is rejected. File too big / wrong type / scanner false → rejected and no file left on disk. Faculty B cannot see or grade faculty A's assignment (403). A student cannot download another student's file. Marks > max or 3 decimals rejected. The pending count is correct. Study material is visible only to the right semester and year.

---

## 5. Sub-phase 6C: Settings UI and audit log

### 5.1 Settings (`/settings`, `settings.manage`)
- One page with sections; each section is a Livewire form object; save → `SettingsService::set()` for each changed key in one transaction, cache flushed, **activity log with old → new values**.
- Sections and keys (validate types and ranges; show the config default next to each):
  - **College profile:** `college.name`, `college.address`, `college.phone`, `college.email`, `college.signatory_name`, `college.signatory_designation`, `college.logo_upload_id` (png/jpg ≤ 1 MB, private disk). If a logo is set, show it in the PDF headers (receipt, marksheet, certificate, hall ticket, ID card) via one shared partial `pdf/_header.blade.php` and a `PdfService` helper that returns the logo as a data URI. Keep the change in each PDF view to swapping in that partial.
  - **Attendance:** `attendance.min_percent` (1–100), `warn_buffer` (0–20), `edit_window_hours` (1–168), `leave_counts_as_present`, `late_counts_as_present`, `alert_cooldown_days` (1–30), `qr_token_ttl_seconds` (15–300).
  - **Fees defaults:** `fees.fine_per_day_paise` (entered in rupees, stored as paise via `Money::fromRupees`), `grace_days`, `max_fine_paise`, `reminder_days_before`. They are defaults for **new** structures only; say so on the page.
  - **Exams & certificates:** `exams.atkt_limit` (0–10), `exams.block_hall_ticket_if_defaulter`, `exams.revaluation_window_days` (0–60), `certificates.tc_deactivate_after_days` (0–90). The grade scale keeps its own page; link to it.
  - **Risk weights:** `risk.attendance`, `risk.failed_subject`, `risk.fee_overdue`, `risk.pending_assignments` (0–100 each), `risk.high` > `risk.medium` (validate).
  - **Mail check:** a "Send test email to me" button (queued mail; show the configured mailer; errors are shown as a toast, never as a stack trace).
- A "Reset to default" per key (removes the override).
- Phase 6 has **no feature toggles** beyond these keys; record it.

### 5.2 Audit log (`/audit`, `audit.view`)
- `BaseDataTable` over Spatie `Activity`: columns time, user (causer name), log name, event, subject (type + id + a readable label where cheap), description. Filters: user, log name, event, subject type, date range. Default: last 7 days, newest first, paginated.
- Detail modal: properties as an **old → new** table (from `properties.old` / `properties.attributes`), plus any other properties as key/value. Escape everything. Secrets are already excluded by `HasAuditTrail`; add a test that a password/2FA field never appears.
- Excel export of the filtered list (`reports.export` **and** `audit.view`).
- Read only: no delete or edit.

### 5.3 Tests 6C
Only `settings.manage` can open or save (Admin without it gets 403). Out-of-range values rejected with field errors. Saving writes an audit entry with old/new, flushes the cache, and `setting()` returns the new value immediately. Reset restores the config default. The logo appears in a receipt PDF (assert the data URI/`<img` is in the rendered HTML, or the PDF bytes are larger). Audit filters work, the old/new diff renders, secrets are never shown, and a user without `audit.view` gets 403.

---

## 6. Sub-phase 6D: Reports hub, exports, at-risk students

### 6.1 Architecture (build this once, reuse for every report)
- `App\Reports\Contracts\Report`: `key()`, `title()`, `category()` (`ReportCategory` enum: Attendance, Fees, Academics, Admissions), `permission()` (e.g. `reports.view`), `authorize(User)`, `filters(): list<Filter>` (reuse `Livewire\Base\Table\Filter` if it fits), `headings(array $filters): list<string>`, `rows(array $filters, User $user): iterable` (**already scoped to the user**), `count(array $filters, User $user): int`.
- `App\Reports\ReportRegistry` lists every report class (config or a static array).
- Report classes are thin and **call the existing services** (`AttendanceReportService`, `FeeReportService`, `ResultReportService`). New queries go into those services, not into the report class.
- Pages: `/reports` (`reports.index`: hub with cards grouped by category, showing only the reports the user may open) and `/reports/{key}` (filters, paginated preview table, Export Excel, Export PDF).
- **Exports** (`ReportExportService`, `reports.export`):
  - ≤ 2000 rows: download immediately (Excel via `ArrayExport`; PDF via `PdfService` with one generic landscape view `pdf/report.blade.php`: title, filters used, generated at/by, table, page numbers).
  - > 2000 rows: dispatch `ExportReportJob` (`$tries = 3`, `backoff = [60, 300, 900]`, `failed()` logs). It writes the file to the private disk under `exports/{user}/…`, records an `Upload` owned by the user, and sends an in-app notification with a download link. The download route checks that the file belongs to the user. A daily job (`exports:prune`, 03:00) deletes export files older than 7 days.
  - PDF is capped at 5000 rows (beyond that: "use Excel"); record it.
- **Scoping** (prove each with a test):
  - Admin/Super Admin: everything.
  - HOD: own department only (departments via `TimetablePolicy::hodDepartmentIds()` or the existing helper).
  - Faculty ("limited"): attendance reports of their own allocations only.
  - Accountant: fee reports only.
  - Students/parents: no reports.

### 6.2 Report list (minimum)
| Category | Report key | Source |
|---|---|---|
| Attendance | `attendance.division-sheet` | `AttendanceReportService::forDivision` |
| Attendance | `attendance.student` (one student, subject-wise) | `forStudent` |
| Attendance | `attendance.subject-wise` (per subject of a division: held, attended, %) | **new** service method |
| Attendance | `attendance.month-wise` (per division per month: %) | **new** service method |
| Attendance | `attendance.shortages` | `shortages` |
| Attendance | `attendance.compliance` (faculty-wise marking compliance) | `compliance` |
| Fees | `fees.collection`, `fees.defaulters` (with aging), `fees.head-wise`, `fees.forecast` | `FeeReportService` |
| Academics | `results.rank-list`, `results.subject-analysis` (pass %, toppers, subject difficulty = lowest pass % first) | `ResultReportService` |
| Academics | `results.cgpa-distribution` (bands 0–4, 4–5, 5–6, 6–7, 7–8, 8–9, 9–10 from `cgpa_snapshots`, latest per student, by course/semester) | **new** method |
| Admissions | `admissions.funnel` (count per `AdmissionStatus` for a year/course) and `admissions.category-wise` (approved by `StudentCategory`) | **new** `AdmissionReportService` |

The existing `/fees/reports`, `/attendance/reports` and `/results/reports` pages stay; add a link to the hub. Do not duplicate their logic: both read the same service.

### 6.3 At-risk students (`RiskScoreService`)
- Pure scoring: `score(RiskInputs $in): RiskResult` where the inputs are `attendancePercent (?float)`, `minPercent`, `failedSubjectsLastExam (int)`, `maxOverdueDays (int)`, `pendingAssignments (int)` and the weights come from `risk.*` settings.
  - `+attendance` weight if `attendancePercent !== null && attendancePercent < minPercent` (a `null` attendance adds nothing).
  - `+failed_subject` if the student's **latest published, non-withheld** result has ≥ 1 failed subject.
  - `+fee_overdue` if any installment with an outstanding balance is overdue by **> 30 days** (31 counts, 30 does not).
  - `+pending_assignments` if pending (4.2) ≥ 3.
  - Level: `score ≥ risk.high` (50) → High; `≥ risk.medium` (30) → Medium; else Low. Enum `RiskLevel`.
- Loader `RiskReportService::forStudents(Builder $students)`: computes the inputs for **many students with a fixed number of queries** (one aggregate per factor, keyed by student id), then scores each. Assert the query count in a test (for example ≤ 8 queries for 50 students).
- Who: Admin all, HOD own department, faculty for the divisions they teach (read only). Only students with status `active` or `detained`.
- Page `/reports/at-risk` (also a report in the hub, `analytics.at-risk`) with filters (course, semester, division, level) and the factors shown as badges.

### 6.4 Tests 6D
- **Unit (`tests/Unit/Reports/RiskScoreServiceTest.php`, 100% of the class):** each factor alone; all factors = 100; boundaries: attendance exactly `min` (no points) and `min − 0.01` (points); overdue 30 vs 31 days; pending 2 vs 3; score 50 → High, 49 → Medium, 30 → Medium, 29 → Low; `null` attendance; custom weights from settings.
- Feature: hub lists only permitted reports per role (accountant sees only fees; faculty sees only attendance; student 403). HOD's rows contain only their department (assert ids). Each new service method matches a **raw SQL** check on seeded data. Excel export opens: read the file back with `Excel::toArray` and compare the headings and the first row. PDF bytes start with `%PDF`. More than 2000 rows → job queued (`Queue::fake`), and running the job creates the file and a notification. Downloading another user's export gives 403. The prune job deletes files older than 7 days only. The risk loader query count is bounded; risk excludes dropped students.

---

## 7. Sub-phase 6E: Dashboards with charts

### 7.1 Architecture
- One service per role in `app/Services/Dashboard/`: `AdminDashboardService`, `HodDashboardService`, `FacultyDashboardService`, `AccountantDashboardService`, `StudentDashboardService` (also used for parents with a chosen child). Each returns a readonly DTO (or typed arrays), **not** models with lazy relations.
- Aggregates are cached **5 minutes** (`Cache::remember`, keys per role + scope, e.g. `dash:hod:{departmentId}`). Personal widgets (student, faculty, parent) are **not** cached longer than the request. The services that change the data do not need to clear the cache (5-minute staleness is accepted); record it.
- Each role page replaces its skeleton in `resources/views/dashboards/` (or becomes a Livewire page). Use `x-ui.stat-card`, `x-ui.card`, `x-ui.empty-state`. Every widget has an empty state.
- **Charts:** add `chart.js` with npm. One file, `resources/js/charts.js` (≤ 80 lines), imported from `app.js`, finds `<canvas data-chart='{json}'>` and creates the chart. PHP prepares the whole config (type, labels, datasets). Re-initialise after Livewire navigation (`livewire:navigated`). Respect dark mode (read a CSS variable or a `dark` class). **Total custom JS stays under 150 lines** (roadmap §2).

### 7.2 Widgets (roadmap §8.4, with exact definitions)
Write each definition as a docblock on the service method, because the acceptance test compares them to raw SQL.

- **Admin / Super Admin** (scope: current academic year from `AcademicContext`):
  - Students = students with status `active` or `detained`.
  - Faculty = faculties whose user is `active`.
  - Today's attendance % = across sessions **submitted** today, attended/held, using `AttendanceCalculator` rules (leave/late settings); `null` if no sessions.
  - Fees collected today / this month = sum of **captured** payments received in that range (the same definition as `FeeReportService::collection`, reused, not re-written).
  - Pending admissions = `submitted`, `under_review`, `documents_pending`.
  - At-risk count = High risk students.
  - Charts: fee collection per day, last 30 days (line); attendance % per department, current month (bar); pass % of the last 6 published External/Supplementary exams (bar).
  - Recent activity: last 10 audit entries (needs `audit.view`, otherwise hidden).
- **HOD** (own department):
  - Attendance heat-map: subject × division table of attendance % for the current month, with colour classes from `AttendanceReportService::band()`.
  - Pending marks verification = mark sheets `submitted` in the department.
  - Pending leave approvals = what `LeaveService::canDecide` allows them to decide (reuse it, no new rule).
  - Shortage list (top 10, link to the full report).
  - At-risk students (High + Medium, top 10).
- **Faculty:**
  - Today's lectures with a "Mark attendance" button (reuse `AttendanceService`'s lectures of the day).
  - Pending marks entry = their mark sheets in `draft`/`returned` of exams in `marks_entry`/`verification`.
  - Assignments to grade = submissions without marks on their assignments.
  - Latest 5 visible notices.
- **Accountant:**
  - Today's collection by mode.
  - Defaulters count (`FeeReportService::defaulters`).
  - A quick "Collect fee" student search (enrollment no / name / phone → link to `/fees/students/{id}`, scoped with `Student::visibleTo`, minimum 3 characters, max 10 results).
  - Last 10 receipts.
- **Student:**
  - Attendance ring: overall % plus per-subject bars with the 75% marker.
  - Fee due card with outstanding, next due date and **Pay now** (only if online payment is configured, as in Phase 4).
  - Next exam (nearest upcoming `exam_schedules` row of their semester for an exam that is `scheduled` or later).
  - Latest **published, non-withheld** result with SGPA and CGPA.
  - Latest 5 notices.
  - Today's timetable.
- **Parent:** child switcher (`#[Url]` child id, validated against their own children → 403 otherwise); the same cards as the student, read only except Pay now.

### 7.3 Tests 6E (acceptance: "dashboards show correct numbers vs raw SQL")
For every number widget, a feature test seeds mixed data (including records that must **not** count: dropped students, inactive faculty, failed/refunded payments, an unsubmitted attendance session, another department's data for HOD, an unpublished/withheld result for students) and asserts the service value **equals a hand-written `DB::table(...)` query**. Plus: each role's dashboard renders (200) with empty data; a parent cannot pick another family's child (403); a student never sees an unpublished result on the dashboard; cache is used for admin aggregates (the second call runs no aggregate queries); the chart `data-chart` JSON is valid and contains the expected labels.

---

## 8. Seeder

`CommunicationDemoSeeder` (non-production, idempotent, called from `DatabaseSeeder` after `ExamDemoSeeder`): 4 notices (one pinned for All, one for BCA Sem 1 · A, one scheduled for tomorrow, one expired), 2 assignments for the demo faculty (one with submissions: graded, ungraded and late; one upcoming), 2 study materials, and enough data that every dashboard shows non-empty widgets for the demo logins. Run it on the dev DB with `php artisan db:seed --class=CommunicationDemoSeeder` (**not** `migrate:fresh`).

---

## 9. Finish checklist (in order)

1. `composer lint` → `composer analyse` (Larastan level 6, **0 errors**, no new `@phpstan-ignore`, no baseline additions) → `php artisan test`: **all green**. `npm run build` must succeed.
2. Manually open as each demo role: the dashboard (charts render, dark mode too), `/notices`, the bell, `/assignments` (submit and grade once), `/reports` (one Excel and one PDF export), `/reports/at-risk`, `/settings` (save one value), `/audit`.
3. Update `PROGRESS.md`: tick Phase 6 + 6A–6E, rewrite "Current phase", add "Phase 6 — what exists" (Tables, Enums, Logic, Access, UI, Seeders, the same format as Phase 5) and a Log line with the test count.
4. `docs/DECISIONS.md`: a `## Phase 6 — Notices, Assignments, Dashboards, Reports` section with **every** decision this brief marks "record it" plus your own, and a "Not built in Phase 6" list. Expected entries: global search, `events` calendar, health page, backups, localization, SMS and the REST API are Phase 7 or later.
5. Commit per sub-phase on `phase-6-dashboards`. Do not push.

## 10. Hand-off summary (fill in and paste back to the reviewer)

```
PHASE 6 SUMMARY
Branch / commits: <branch> — <hash + message per commit>
Checks: lint <ok/fail> | Larastan <n errors> | Pest <n tests / n assertions, n failed> | npm run build <ok/fail>
Migrations added: <file names>
Tables / columns: <list>
Enums: <list>
Services / Actions / Reports / Jobs / Events / Listeners / Notifications: <list with paths>
Policies + permissions used: <list>
Routes added: <name → url>
Livewire components: <list>
Dependencies added: <package@version + DECISIONS entry>
Who-is-included rules: <for notices, assignment roster, risk, each dashboard count: which statuses count>
Tests added: <files, and what each proves; list the raw-SQL dashboard checks>
Risk score boundaries asserted: <values>
Decisions recorded: <bullet list>
Deviations from this brief and why: <list, or "none">
Not built / known gaps: <list>
Files changed outside Phase 6 (existing files touched): <list + why>
```
