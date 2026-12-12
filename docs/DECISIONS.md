# Decisions

Each entry: date — decision — why.

## Phase 0

- **2026-12-11 — Laravel 13 + Livewire 4.** Section 2 asks for "Laravel (latest stable)" and Livewire 3. Livewire 4 is the version that supports Laravel 13. Its class-based components and form objects work the same way Livewire 3's did.
- **2026-12-11 — Minimum PHP is 8.4 (roadmap says 8.3+).** Pest 5 (through symfony/process 8.2) and spatie/laravel-activitylog 5 need PHP ≥ 8.4.1. `config.platform.php` is pinned to 8.4.1 so the lock file stays installable on 8.4. CI runs on PHP 8.4. Local XAMPP runs PHP 8.5.
- **2026-12-11 — No Redis or Docker yet.** Cache, queue and session all use the `database` driver (the fallback in Section 2.1). Docker files arrive in Phase 7.
- **2026-12-11 — Tests run on MySQL.** Tests use the `college_erp_test` database (not SQLite) so that `lockForUpdate`, unique indexes and JSON columns behave like production.
- **2026-12-11 — Timezone is `Asia/Kolkata`** (`config/app.php`, Appendix B).
- **2026-12-11 — Auth scaffolding waits for Phase 1.** Breeze has no Laravel 13 release. The Livewire starter kit brings Flux UI and its own layout, which would clash with our component kit. Phase 1 will build login, reset, 2FA and invite flows on Fortify + our own components.
- **2026-12-11 — How to read settings:** `setting('attendance.min_percent')` (global helper) or an injected `SettingsService`. The roadmap's `Setting::get()` would clash with the `Setting` Eloquent model's name. DB overrides are cached forever under `erp.settings` and flushed on every write.
- **2026-12-11 — Toast API:** `Toast::success($msg)` flashes to the session. `Toast::success($msg, $this)` inside Livewire dispatches the browser event `toast`. Both are rendered by `<x-ui.toast />`.
- **2026-12-11 — Number sequences:** `insertOrIgnore` creates the counter row, then `lockForUpdate` increments it. A unique index on (key, scope) prevents duplicate rows. When the call runs inside a caller's transaction, a rollback also rolls the number back, so no number is skipped.
- **2026-12-11 — BaseDataTable security:** sorting is allowed only on columns marked `sortable()`, filters apply only values listed in their options, per-page comes from a fixed list, and LIKE wildcards in search are escaped. Relation columns (`a.b`) can be searched through `whereRelation` but are not sortable.
- **2026-12-11 — AcademicContext:** the college-wide default comes from settings (`academic.current_year_id`). An Admin's year switch is stored only in their session. Both values stay null until academic years exist (Phase 1).
- **2026-12-11 — Dev tools:** barryvdh/laravel-debugbar (dev only), chosen over Telescope because it needs no extra tables. `/dev/ui` is registered only in `local` and `testing`.
- **2026-12-11 — Removed the skeleton's own `CLAUDE.md` and `AGENTS.md`.** The project's `CLAUDE.md` is the single set of instructions for AI sessions.

## Phase 1A — Auth, Roles, Accounts

- **2026-12-11 — Phase 1 is split into 1A (auth, roles, accounts) and 1B (academic setup).** That keeps each change reviewable. Phase 1's acceptance check "deleting used entities is blocked" is tested in 1B.
- **2026-12-11 — Custom auth on `pragmarx/google2fa` instead of Fortify (new dependency).** Phase 0 planned Fortify. Login by login_id *or* email, per-login lockout, status checks, invite links, password history and role-based mandatory 2FA would each need a Fortify override, so plain controllers + Services are simpler. google2fa (the TOTP library Fortify itself uses) is the only new package. QR codes reuse `bacon/bacon-qr-code`, which was already installed through simple-qrcode.
- **2026-12-11 — Users migration edited in place** (Phase 0 was not deployed): email is nullable (parents may sign in by phone), and the table gains `login_id`, `phone`, `status`, `must_change_password`, 2FA columns, `invite_token`/`invited_at`, `last_login_*`, `locale` and soft deletes. Also added: `two_factor_recovery_codes`, so that an Admin with mandatory 2FA who loses their phone is not locked out.
- **2026-12-11 — Minimal `departments` table now.** `faculties.department_id` and HOD scoping need it. It holds only name, code and `hod_faculty_id`; CRUD and the "in use" rules come with Academic Setup (1B).
- **2026-12-11 — `guardian_student.student_id` has no foreign key yet.** The `students` table arrives in Phase 2, and that phase's migration adds the FK. The pivot already has `unique(guardian_id, student_id)`.
- **2026-12-11 — Password policy:** min 10 characters, mixed case, a number and a symbol (`Password::defaults()`). The roadmap's "mixed" is read as this full set. `uncompromised()` is not used because it needs network access.
- **2026-12-11 — Rate limits:** 5 failed logins/min per (login_id + IP), plus a 15-minute lockout after 10 failures per login_id from any IP. The 2FA challenge allows 5 tries/min. Routes also have a coarse `throttle` per IP. Every refusal returns the same `auth.failed` message, so the response does not reveal whether an account exists.
- **2026-12-11 — Invite link = signed URL (48h) + single-use random token.** Only its SHA-256 hash is stored. Accepting the invite clears the token (two tabs: the row is locked, and the second submit fails). Resending replaces the token, which invalidates older links. Accepting also sets `email_verified_at`, because the link proves the user owns the email address. For that reason the `verified` middleware is not used (parents/students may have no email).
- **2026-12-11 — Deactivation = status `inactive` without a soft delete.** The record stays in lists and can be reactivated. All DB sessions, API tokens and the remember-me token are revoked, and `EnsureActiveUser` logs out any session that is still open. Reactivating someone who never set a password puts them back to `invited`. Hooks for blockers (open attendance sessions, unverified marks) exist in `AccountService::deactivationBlockers()`; the checks themselves are filled in during Phases 3 and 5.
- **2026-12-11 — Admin "reset password" emails a reset link.** Admins never set or see a password.
- **2026-12-11 — "Log out other devices"** uses Laravel's `AuthenticateSession` middleware (sessions whose stored password hash no longer matches are logged out) and also deletes the other rows in the `sessions` table.
- **2026-12-11 — Who manages whom** (`StaffScope`): Super Admin manages everyone. Admin creates and manages Faculty and Accountants. Only a Super Admin can create or manage Admins and Super Admins. An HOD creates and manages Faculty of their own department, but not other HODs. Department moves and HOD assignment are for Admin/Super Admin only. Nobody can deactivate themselves.
- **2026-12-11 — HOD = faculty + `hod` role + `departments.hod_faculty_id`.** `AssignHodAction` moves the role from the previous HOD. An HOD cannot be moved to another department until a new HOD is assigned. An HOD role without a department link grants no staff scope.
- **2026-12-11 — Role management rules:** system roles cannot be renamed or deleted, and their bundles can be edited, except the super-admin bundle, which is locked so nobody can remove `roles.manage` from it. A custom role still assigned to users cannot be deleted. Student/parent roles are assigned only by their own workflows (Phase 2), and faculty/hod need a faculty profile. The last active Super Admin cannot lose the role or be deactivated (checked under a row lock). Super Admin has no `Gate::before` bypass: it gets exactly the 5.4 matrix. Matrix scope words ("dept", "own", "allocated") are enforced by `visibleTo` and Policies, not by extra permissions.
- **2026-12-11 — Active role:** stored in the session (`ActiveRole`). It decides the sidebar and the dashboard redirect. Authorization still uses all of the user's roles. The default role is the highest in the order super-admin → admin → hod → faculty → accountant → student → parent.
- **2026-12-11 — Bulk import:** `BulkImportService` reads with maatwebsite (first sheet, heading row) and validates every row with the same `StaffRules` as the form. It also checks duplicate email/phone inside the file. It supports a dry run and two modes: all-or-nothing (one transaction) and partial (one transaction per row). Row errors are shown on screen; no error file is downloaded yet. The limit is 1000 rows / 2 MB.
- **2026-12-11 — Not built in 1A** (in Module 1 but outside this phase's task list): a session/device list with revoke, a login-history screen (login events are already recorded in the activity log under `auth`), and the faculty workload view (it needs the timetable, Phase 3).
- **2026-12-11 — Demo users** (`DemoUserSeeder`, non-production only, password `Password@123`) are listed in `PROGRESS.md`. The README is still the Laravel default and is rewritten in Phase 7.

## Phase 1B — Academic Setup

- **2026-12-11 — Master data is deleted only while unused, then hard-deleted; otherwise it is deactivated (`is_active`).** Module 3 says "cannot delete an entity that has dependent records … offer deactivate instead". Each model lists its dependents (`Contracts\HasDependents`). `MasterDataService::delete()` counts them under a row lock and refuses with "X is in use by N records (…). Deactivate it instead." Restrict foreign keys are the safety net (MySQL 1451 becomes the same message). Because a delete only happens when nothing references the row, it is a real delete (the audit log keeps the old values). Soft deletes would keep unique codes (CS, BCA, CS-301) reserved forever with no way to restore them from the UI, so `departments.deleted_at` was dropped (new migration, not an edit in place). Inactive records stay in lists and old data, but are left out of the pickers for new records.
- **2026-12-11 — One current year, enforced by the database.** `academic_years.current_marker` is a stored generated column (`1` when current, else `NULL`) with a unique index. `AcademicYearService::setCurrent()` locks the rows, clears the old flag, sets the new one, writes `academic.current_year_id` (read by `AcademicContext`) and logs `set_current`. The current year cannot be deleted or deactivated, and an inactive year cannot be made current. The Module 3 edge case "changing the current year while attendance sessions are open" has a hook (`AcademicYearService::changeBlockers()`) that returns nothing until attendance exists (Phase 3). The current *semester* setting is not used: semesters belong to courses, so there is no single college-wide current semester.
- **2026-12-11 — Academic year rules (not in the roadmap, safest defaults):** name format `2026-27` (second part = first + 1), end after start, at most 18 months long, and no overlapping date ranges.
- **2026-12-11 — `subject_allocations` uniqueness with `batch_id` NULL.** MySQL treats NULLs as distinct in unique indexes, so `unique(year, subject, division, batch_id)` would allow two whole-division allocations. A stored column `batch_key = IFNULL(batch_id, 0)` is used in the unique index instead. `academic_year_id` is always taken from the division. The service also checks that the subject belongs to the division's course and semester and the batch to the division, and that newly chosen divisions, subjects and faculty are active. A whole-division allocation and per-batch allocations of the same subject may exist together (theory + practical batches).
- **2026-12-11 — Courses own their semesters.** Creating a course creates "Semester 1…N". Raising `total_semesters` adds the missing numbers; lowering it deletes the extra semesters only if they are unused, otherwise nothing changes and the user is told which semester is in use. Semesters can still be edited, added or deleted on the Semesters page.
- **2026-12-11 — Who sees what.** `academic.manage` (Admin, Super Admin) can change everything. `academic.view` (HOD, Faculty) can open every Academic Setup page read-only. Structure data (years, courses, subjects…) is not sensitive, so it is not department-scoped. Subject allocations are scoped (5.5): HOD = own department's courses + own allocations, Faculty = own, others = none. The sidebar item now needs `academic.view`, and the route moved from `admin.academic.index` to `academic.index` (`/academic`).
- **2026-12-11 — Clone year** copies the active divisions of the source year (same semester, name, capacity), their active batches and their allocations. Anything already in the target year is kept (an existing allocation keeps its faculty), so a second run adds nothing. Allocations of inactive subjects or of faculty who are inactive/removed are skipped and counted. The page always shows a dry-run preview (transaction rolled back) before the real run. Timetable copying arrives with the timetable (Phase 3).
- **2026-12-11 — Grade scale** is stored as non-overlapping bands with two decimals (80.00–89.99). `GradeScaleSeeder` fills it from `config/erp.php` in every environment, but only when the table is empty. The page warns about uncovered ranges (`GradeScaleService::gaps()`). Grade bands and holidays have no active flag.
- **2026-12-11 — Periods** may touch (09:00–10:00, 10:00–11:00) but not overlap. `PeriodSeeder` (sample day: six one-hour lectures from 08:00 and a 30-minute break) runs only outside production; real timings are entered by the Admin.
- **2026-12-11 — Enum values chosen for types the roadmap leaves open:** `RoomType {classroom, lab, hall, other}` and `HolidayType {public, college, vacation}`.
- **2026-12-11 — Holidays:** the date must fall inside its academic year, with at most one holiday per date per year.
- **2026-12-11 — Not built in 1B:** `student_batches` (needs the `students` table, Phase 2), subject Excel import (not in the phase task list), and deletion checks against timetable, attendance and marks (`dependents()` of periods, rooms and allocations get them in Phases 3–5; until then restrict FKs are the backstop).
- **2026-12-11 — UI pattern:** every Academic Setup list extends `Livewire\Academic\MasterDataTable` (a `BaseDataTable` with a create/edit modal, delete and activate/deactivate). The form objects extend `MasterDataForm` (a `BaseForm`). `x-ui.modal` now also accepts `$this->dispatch('open-modal', name: '…')` from Livewire (a positional argument arrives in the browser as an array).
- **2026-12-11 — Demo data:** `AcademicDemoSeeder` (non-production, idempotent) adds 2026-27 as the current year, 3 departments, 5 courses × 6 semesters, 35 subjects, 4 divisions, 2 batches, 7 rooms, 5 holidays and 4 allocations for the demo faculty and HOD.

## Phase 2 — Students & Admissions

- **2026-12-11 — One provisioning path.** Admission approval, the "Add student" form and the Excel import all go through `StudentProvisioningService::provision()`. It runs in one transaction: lock the division and check its seats, assign the enrollment number, create the user (role student, status invited, `login_id` = enrollment number, random unusable password), the `students` row and its `student_enrollments` row, then link the parent. `StudentAdmitted` is dispatched only after commit. Its listener sends the set-password invites, and the Phase 4 fee-invoice listener will hang off the same event (the "invoice stub" of the phase task).
- **2026-12-11 — Enrollment number** `{admission year}{course code}{0001}`, e.g. `2026BCA0001`. It comes from `NumberSequenceService`, counted per year + course; non-alphanumeric characters are dropped from the code (`B.COM` → `2026BCOM0001`). The student logs in with it.
- **2026-12-11 — Approval is idempotent.** `ApproveAdmissionAction` locks the application row. An application that is already approved returns its existing student and creates nothing. A rejected one cannot be approved. Every uploaded document must be verified first. The division must belong to the applied course and admission year. An applicant email that already belongs to another account stops the approval, so accounts are never silently merged.
- **2026-12-11 — Capacity** counts only students with status `active` in the division. Detained students stay in their division but no longer count. Dropped students free their seat; re-admitting one takes a seat again and fails if the division is full. Every path (approve, add, import, change division, re-admit, promotion) checks seats under a division row lock (`DivisionSeatService`).
- **2026-12-11 — Parents are keyed by phone.** If a guardian with the same phone exists, the new student is linked to them, so siblings share one parent login. Otherwise a guardian is created. Their account is either an existing user with that phone (e.g. a staff member, who also gets the `parent` role) or a new invited user with `login_id` = phone. An email is stored on the account only when no other account uses it. The first guardian is marked primary.
- **2026-12-11 — Public admission form** at `/apply`, with no login. It is open only while the current academic year is active and lists only active courses. Photo and marksheet are required; leaving certificate, ID proof and category certificate are optional. Files can be JPG, PNG or PDF (photo: JPG or PNG), max 2 MB each. They are stored on the private disk under random names and served only through a policy-checked route with `nosniff`. Abuse limits: 5 submissions per IP per hour, a route throttle, and a hidden honeypot field (bots get a fake success and nothing is stored). The roadmap says "captcha-ready": adding a captcha later is one more rule in `ApplyForm::rules()`. One open or approved application is allowed per email or phone per course and year. Application number `APP-2026-0001`.
- **2026-12-11 — Review flow.** Statuses follow the roadmap enum. Verifying or rejecting a document moves a submitted application to "under review". The Admin can move it to documents pending, waitlisted or rejected. Rejecting a document or an application needs a reason. Approved and rejected are final.
- **2026-12-11 — Students are never deleted.** Allowed status changes from the profile are active ⇄ dropped. Dropping deactivates the login and ends its sessions; re-admitting restores it (to invited if the invite was never accepted). Detained and passed out come from promotion; TC issued comes from certificates (Phase 5). A change of division stays within the same semester and year, updates the enrollment row and clears batch memberships.
- **2026-12-11 — Promotion** (`PromoteStudentsAction`) works one division at a time. The Admin picks the source division and an active target division of the next semester in the same or a later year. After the last semester there is no target and students are marked passed out. Students ticked as detained stay in the source division as `detained`; everyone else is promoted. The roadmap ties eligibility to results (pass / ATKT). Results arrive in Phase 5, so until then the Admin marks detained students by hand. The page always shows a dry-run preview (transaction rolled back) before the real run. A second run finds nobody left to promote, and the unique index on (student, year, semester) is a second guard.
- **2026-12-11 — Who sees students** (5.5, `Student::scopeVisibleTo` + `StudentPolicy`):
  - Admin, Super Admin and Accountant (fees) see all students.
  - HOD sees students of their department's courses.
  - Faculty see students of the divisions they teach.
  - A student sees themselves, and a parent sees their own children.
  - Writes (add, edit, import, promote) need `students.manage` (Admin, Super Admin). Admissions need `admissions.approve`.
  - The sidebar shows "Admissions", "Students", "My Profile" (student) or "My Children" (parent). A new optional `roles` key in `config/navigation.php` limits an item to certain active roles.
- **2026-12-11 — ID card** is a PDF (credit-card size) for any student who is active or detained. It carries the photo, enrollment number, course, semester and division, date of birth, blood group, the primary guardian's phone, "valid till" (end of the division's year) and a QR code of the enrollment number. A QR code with a verification URL needs a public verification page, which comes with certificates (Phase 5). The college name is read from the setting `college.name`, falling back to the app name. `Services\Core\PdfService` (dompdf, remote resources off, images as data URIs) is shared with later PDFs.
- **2026-12-11 — Imports share one page base.** `Livewire\Base\BaseImportPage` holds the upload, dry run, mode and row-error UI. Staff import was refactored onto it, and the student import is the second user. `Support\ImportDate` replaces the date parsing that was private to `StaffImport`. Student import columns use `course_code` + `semester` + `division` to find an active division of the current academic year. Capacity and other domain errors are reported on the row.
- **2026-12-11 — Uploads** get one `uploads` table (polymorphic owner, private `local` disk) and `Services\Core\UploadService`. When a submission fails after its files were stored, the files are deleted as well.
- **2026-12-11 — Not built in Phase 2:**
  - Student tabs for attendance, fees and results (their modules come in Phases 3–5).
  - "Category management": categories are the fixed roadmap enum `general|obc|sc|st|ews`.
  - Editing guardians from the profile: a parent is linked at admission, add or import.
  - Batch assignment UI: the `student_batches` table exists, and assignment comes with the timetable in Phase 3.

## Phase 3 — Timetable, Attendance, Leave

- **2026-12-11 — Timetable uniqueness with effective dates.**
  - The roadmap asks for unique indexes on (year, day, period, faculty) and (…, room), and also for `effective_from/to` ranges.
  - A mid-year change needs two rows for the same slot, so `effective_from` is part of both unique indexes. `faculty_id` is copied from the allocation onto the entry so the database can enforce the faculty rule.
  - `TimetableService::assertNoConflict()` runs under a lock on the slot's rows. It applies the full rules, comparing only entries whose date ranges overlap. MySQL error 1062 is turned into `SlotConflictException`.
  - Days are Monday–Saturday (`Weekday` enum). Breaks and inactive periods are refused.
- **2026-12-11 — Allocations in use.**
  - Once an allocation is in the timetable or has attendance, only its faculty can change. The timetable entries then move to the new faculty, but only if that person is free in every slot; otherwise the whole change is refused.
  - Division, subject and batch are fixed once used: create a new allocation instead.
- **2026-12-11 — Who builds and who sees timetables.**
  - Admin builds every division's timetable; HOD only divisions of their department.
  - Faculty see their own week with their workload (lectures and hours). Students see their division plus their own batches, and parents see their child's.
  - Room and faculty views (except a faculty member's own) are for timetable managers.
- **2026-12-11 — Attendance records are written on submit, not when a session is opened.**
  - The marking screen starts everyone at Present. Students with an approved leave start at Leave. Once QR scans exist, the rest start at Absent.
  - Submitting upserts on (session, student), so a second submit updates instead of duplicating. `submitted_at` marks a session as taken.
  - A session that is started but not submitted blocks deactivating its faculty, and blocks changing the current academic year (the Phase 1 hooks are now filled).
- **2026-12-11 — The roll is taken from the class list at the time of marking.** Before submitting, the roll is the active and detained students of the division (and batch). After submitting, it is the students who have a record. Percentages are counted from each student's own records of **submitted** sessions only. As a result, a change of division mid-semester keeps both histories, and a lecture still being taken (QR) does not count yet.
- **2026-12-11 — Lock and override.**
  - A session can be edited by its faculty until `created_at` + `attendance.edit_window_hours` (48). After that it counts as locked straight away, and `attendance:lock` (daily 01:00) sets the status.
  - Overrides need `attendance.override`: Admin for everything, HOD for their own department. A reason of at least 5 characters is required, and each change writes a row to `attendance_overrides`.
- **2026-12-11 — Who may mark.** Only the allocated faculty, or the substitute recorded in `marked_by`, can open or mark a session. This is checked in both the service and the policy.
  - Lectures not in the timetable are possible only as **extra lectures** (`is_extra`).
  - Attendance cannot be marked for future dates or holidays (any academic year). Sundays are refused unless the new setting `attendance.allow_sunday` (default false) allows them.
- **2026-12-11 — Substitution.** The HOD (own department) or Admin gives one dated timetable lecture to an active faculty member who is free in that period. This creates or reassigns the session with `marked_by` = substitute; the allocation and the weekly timetable stay unchanged. It is refused once attendance for that lecture is submitted, and for dates before yesterday. Each assignment is written to the audit log.
- **2026-12-11 — QR attendance.**
  - The token is session id, Unix time and the first 32 hex characters of HMAC-SHA256 over both, keyed with the app key. It is valid for `attendance.qr_token_ttl_seconds` (60). The faculty screen regenerates it on every refresh (every 15 s).
  - The QR opens `/attendance/scan`. The student must be logged in and press "I am present"; loading the page alone marks nothing, so a link cannot mark anyone.
  - A scan is accepted only if the session is editable, the student is on its roll, and it is the lecture time. That means the period's start to its end, with the new setting `attendance.qr_window_minutes` (15) of slack on each side.
  - Scanning twice changes nothing. A scan after an "absent" was saved turns the student Present.
- **2026-12-11 — Percent formula** (`AttendanceCalculator`, pure and unit-tested): attended = present + late (if `late_counts_as_present`) + leave (if `leave_counts_as_present`). The result is `null` when nothing was held, and is rounded to 2 decimals. Bands: shortage is below `min_percent`; warning is from `min_percent` up to `min_percent + warn_buffer`. Extra lectures count like any other lecture.
- **2026-12-11 — Shortage alert** (`CheckAttendanceShortageJob`, daily 18:00, queued, unique).
  - It checks subject-wise % over the current academic year for active students in their current division.
  - Each student + subject is alerted at most once per `alert_cooldown_days` (7), using `attendance_alert_logs`.
  - The student and the primary parent are notified by **mail and in-app**. SMS is not sent: no SMS provider is set up yet. The warning band is shown on the shortage report, not alerted.
  - The roadmap's per-submit `DispatchShortageCheck` listener is not added; the daily job covers it.
- **2026-12-11 — Leave** is for students (`leave_requests.student_id`). Faculty hold `leave.apply`, but staff leave is not part of the roadmap's tables.
  - Applying: dates may go back at most `leave.backdate_days` (7), and must not overlap a pending or approved leave of the same student.
  - Cancelling: allowed while pending, or before the first day of an approved leave.
  - Deciding: faculty of the student's department, the HOD of the department, or Admin can approve or reject. Rejection needs remarks.
  - On approval, `ApplyLeaveToAttendanceAction` turns the student's "absent" records in the range into "leave", including locked sessions. Each change is logged as a system override (`changed_by` = null).
  - `LeaveDecided` (after commit) notifies the student and the primary parent. A leave that spans a holiday needs no special handling, because no session exists on a holiday.
- **2026-12-11 — In-app notifications.** Laravel's `notifications` table and a `/notifications` page. Mail is added when the user has an email address.
- **2026-12-11 — Not built in Phase 3:**
  - A batch-assignment UI for students: `student_batches` is still filled by data entry or import, which is a Phase 7 polish item.
  - CSV or PDF export of the attendance reports, which comes with Reports in Phase 6.
  - Copying the timetable in "Clone year", which is left for a later phase because effective dates are year-specific.

## Phase 4 — Fees & Payments

- **2026-12-11 — Money and percentages.**
  - Every amount is integer paise; models use the `Money` cast and Pint/Larastan keep floats out.
  - Shares (installment %, concession %) are integer **basis points** (5000 = 50%). Forms parse rupees and percentages with `Money::fromRupees`, with no float math.
  - Splitting uses the largest-remainder method (`FeeMath::split`), so installment and concession shares always add up to the exact total.
- **2026-12-11 — Fee structure columns.**
  - The roadmap's `due_policy json` is stored as columns: `fine_per_day_paise`, `grace_days`, `max_fine_paise`. Defaults come from `config('erp.fees')`.
  - Installment templates use percentages only, not fixed amounts, and must add up to exactly 100%. Due dates must be in order and inside the academic year.
  - `(year, course, semester?, category?)` is unique, using generated key columns because MySQL treats NULLs as distinct.
- **2026-12-11 — Which structure a student gets.**
  - The most specific active structure for their course in that year: a named semester counts more than "all semesters", and a named category more than "all categories".
  - "Generate invoices" only invoices students for whom this structure is the most specific one, so no student gets two overlapping invoices. Detained students are included; dropped and passed-out students are not.
- **2026-12-11 — Invoices.**
  - Each invoice is a copy of the structure: later edits change only new invoices.
  - The structure's scope fields are locked once it has invoices.
  - The fine policy is read from the structure at each fine run, so a fine policy change applies to unpaid installments from the next run.
  - A template due date already in the past when an invoice is generated (late admission) starts **today**: no backdated fines.
  - Numbers are `INV/{academic year}/000001`.
  - A newly admitted student gets an invoice automatically (`StudentAdmitted` → `GenerateAdmissionInvoice`) when a matching structure exists.
- **2026-12-11 — Fines** (`FeeMath::fine`, `RecalculateFinesJob` daily 00:30).
  - Calculated per installment.
  - Overwritten on each run, never added to. Never lower than what was already paid.
  - Frozen once the installment's principal is paid.
  - Paying on the due date is on time.
  - The ledger and payment screens recalculate first, so they always show today's fine.
  - An Admin (`fees.concession.approve`) can waive the remaining fine with a reason (audit log), and that installment stops accruing.
- **2026-12-11 — Allocation:** oldest installment first; within an installment, fine first and then principal (golden test = Appendix D).
  - Counter payments above the outstanding amount are rejected, with the maximum shown.
  - Each attempt carries an idempotency key (`payments.reference_no`, a UUID made when the form opens), so a double submit records one payment.
  - The invoice row is locked (`lockForUpdate`) for every money change, in the same order everywhere (invoice, then payment).
- **2026-12-11 — Online payments (Razorpay).**
  - `PaymentGateway` interface; `RazorpayGateway` uses the SDK for orders, and signatures are checked locally with `hash_equals`. `FakeGateway` is used in tests.
  - Without `RAZORPAY_KEY/SECRET`, "Pay online" is hidden and the pay page says to pay at the counter.
  - The server sets the order amount (≤ outstanding).
  - Callback: the signature must verify before capture.
  - Webhook (`/webhooks/razorpay`, CSRF-exempt, throttled): checks the signature on the raw body; `(provider, event_id)` is unique and is processed once (`X-Razorpay-Event-Id`, else a hash of the body). The raw payload is logged to the new `payments` log channel.
  - Capture is idempotent, so the second of callback and webhook does nothing.
  - Abandoned orders: `ExpireOnlinePaymentsJob` runs every 5 minutes. After `fees.online_expiry_minutes` (new setting, 30) it checks the gateway: if paid, the payment is captured; otherwise it is marked failed.
  - If online money arrives after the dues were already paid at the counter, the extra is **not allocated**. A refund request for it is raised automatically for an Admin.
- **2026-12-11 — Concessions.**
  - Requested by Accounts or Admin, approved or rejected by Admin (`fees.concession.approve`). Rejecting needs remarks.
  - A concession is a fixed amount or a % of the invoice's gross. It is capped at the principal still due and spread over the unpaid installments in proportion to what each still owes.
  - Money already paid is not returned automatically; use a refund for that.
  - Approved without an invoice: the concession waits and is applied when that year's invoice is generated.
- **2026-12-11 — Refunds.**
  - Requested by Accounts (`fees.refund.request`), approved by Admin (`fees.refund.approve`). Capped at what is still refundable, minus other pending requests.
  - On approval: first any unallocated part of the payment is refunded; then allocations are reversed, latest installment first and principal before fine, as negative `payment_allocations` rows (history is never edited). A credit note `CN/{FY}/000001` is issued.
  - The installments become due again. If their due date has passed they become overdue, and fines accrue unless waived.
  - The fee head's "refundable" flag is shown to the approver but not enforced, because installments are not tied to heads.
- **2026-12-11 — Receipts.**
  - Numbered `REC/{Indian financial year}/000001` from `NumberSequenceService`, issued inside the payment's transaction (a rollback gives the number back).
  - The PDF (A5) is **rendered on demand** from the database rows instead of stored (`pdf_upload_id` dropped), so it always matches the books. The same PDF is attached to the "payment received" mail.
  - The QR code links to a **signed** public page (`/receipts/{id}/verify`) showing number, date, amount, invoice and a masked name.
- **2026-12-11 — Who sees fees.** `fees.view` and the existing `Student::visibleTo`: Admin and Accountant see everyone, a student sees their own, a parent sees their children.
  - Receipts follow the same rule (403 otherwise).
  - Only the student or their parent (`fees.pay`) can pay online.
  - Accounts collect; Admin views and approves but does not collect (no `fees.collect`).
- **2026-12-11 — Notifications.** Payment received (PDF attached) and fee-due reminders go to the student and the primary parent, by mail and in-app; SMS is not sent (no provider; see Phase 3).
  - Reminders: `SendFeeRemindersJob` at 08:00, sent `fees.reminder_days_before` (3) days before and on the due date. Each installment is reminded at most once a day (cache key).
- **2026-12-11 — Reports.** Daily collection (by mode and collector), defaulters with aging 0–30 / 31–60 / 60+, head-wise, installment forecast and reconciliation, all on `/fees/reports`.
  - Head-wise collection shares each invoice's paid principal over its heads in proportion to their amounts.
  - Reconciliation checks, for received payments in the range: amount = allocated (net of reversals) + refunded + unallocated, and that each payment has one receipt of the same amount. Anything else is listed as an issue.
  - Excel export (maatwebsite, already a dependency) for collection and defaulters. PDF export and the reports hub come in Phase 6.
- **2026-12-11 — Not built in Phase 4:**
  - Cancelling an invoice: the status exists, but there is no screen yet.
  - Partial-head refunds.
  - SMS.
  - Fee dashboards (Phase 6).
  - Blocking hall tickets for defaulters (Phase 5 uses `exams.block_hall_ticket_if_defaulter`).

## Phase 5 — Exams, Results, Certificates

- **2026-12-12 — `mark_sheets` as the marks workflow unit.** Added `mark_sheets` (`unique(exam_id, subject_id, division_id)`) so Draft → Submitted → Returned → Verified → Published is tracked per subject × division in an exam; `marks.status` mirrors the sheet's status.
- **2026-12-12 — Exam types and result computation.** `External` exams are semester-end exams carrying both internal and external marks for every scheduled subject. Results (SGPA, percentage, grade, status) are computed **only for `External` and `Supplementary` exams**. `Internal` and `Practical` exams have schedules and marks entry (internal marks only, external hidden) and produce no SGPA or result.
- **2026-12-12 — Schedule rooms & capacity.** `exam_schedules.room_id` is nullable because large batches may be split across multiple rooms (not modelled). When a room is assigned, enrolled student count (`active` + `detained` in that semester and year) must not exceed `rooms.capacity`. Touching time slots (e.g., 10:00–12:00 and 12:00–14:00) are permitted.
- **2026-12-12 — Hall ticket blocking & override.** The single setting `exams.block_hall_ticket_if_defaulter` (default `true`) gates both overdue fee installment blocking and short-attendance blocking (`< attendance.min_percent`). Students with `null` attendance (no submitted sessions) are not blocked. Admin (not HOD) may override a blocked ticket with a mandatory reason and audit entry.
- **2026-12-12 — Marks entry scope & absent rules.** Any faculty holding `marks.enter` with a `subject_allocations` row for `(exam's academic year, subject, division)`—regardless of `batch_id`—may enter marks for that sheet's division roster. `is_absent = true` means absent in the **external paper**: `external_marks` must be `null`, while `internal_marks` may still be entered. All-absent yields `ResultStatus::Absent`; any absent subject counts as a fail.
- **2026-12-12 — Zero-float marks maths & cached grade scale.** `GradeCalculator` (and `ResultReportService` averages/pass %) use integer hundredths only with zero float arithmetic. Grade bands are compared against un-rounded totals (`total×100×100 ≥ min_percent×100 × max_total`) and SGPA/CGPA/percentages round half-up to 2 decimals. `GradeScaleService` caches bands (`erp.grade_scales`) and flushes automatically on `GradeScale` save/delete.
- **2026-12-12 — Effective semester results, supplementary merge, and withhold.** A semester's effective result is its latest **published** result. Supplementary exams copy un-attempted subjects from the student's prior published semester result and replace re-attempted subjects with `attempt_no + 1`. `cgpa_snapshots` keeps one upserted row per `(student_id, semester_id)` over published effective results only. Withheld results stay published in the database (`ResultStatus::Withheld`) but are hidden from students, parents, marksheet PDFs, and public verification.
- **2026-12-12 — Revaluation rules.** No fee is charged for revaluation in Phase 5 (`fee_payment_id` stays `null`). Requests are open for `exams.revaluation_window_days` (`15`) days from `published_at`. Completing with unchanged marks sets `Completed` with `"No change"` without modifying marks/results; changing marks updates `marks`, writes `mark_revisions`, recomputes only that student's result (`revised_at` set, `published_at` kept), and refreshes their `cgpa_snapshots` for that semester and all later ones.
- **2026-12-12 — Certificates: Library check & frozen PDF storage.** Because no Library module exists yet, the TC no-dues check inspects only Fees (`student_fees` / `FeeLedgerService` outstanding == `0`) and treats Library as clear. Unlike fee receipts (rendered on demand), certificate PDFs are rendered and **stored privately** at issue time (`UploadService::storeContents` → `pdf_upload_id`) so issued certificate text stays frozen. Reissuing increments `copy_no` under the same `certificate_no` and stores a new PDF stamped `DUPLICATE`.
- **2026-12-12 — TC student deactivation.** Issuing a TC sets `students.status = tc_issued` and closes active/detained enrollment as `left`. User account deactivation runs daily at `01:30` via `DeactivateTcStudentsJob` (`leaving_date + certificates.tc_deactivate_after_days`, default `0`) using `AccountService::deactivate` (idempotent, `withoutOverlapping()->onOneServer()`).
- **2026-12-12 — Verification tokens & UI helpers.** Public verification tokens (`/verify/result|certificate|hall-ticket/{token}`) use `App\Support\VerificationToken` (`{ulid}.{32-hex HMAC-SHA256}` keyed with `app.key`, checked via `hash_equals`), returning uniform 404 for invalid/forged/wrong-purpose/unpublished/withheld/unissued records. `BaseImportPage` gained `backUrl()` to support parameterized import routes (`/marks/sheets/{sheet}/import`).
- **2026-12-12 — Who sits a supplementary exam (review fix).** The candidates are students (not dropped) whose latest published attempt in a scheduled subject is a failure. Their current enrollment status and the exam's academic year are ignored: an ATKT student has usually been promoted, and the exam may be held in a later year. Each candidate is placed in the division of their latest enrollment in that semester; mark sheets are opened only for those (subject, division) pairs, and room capacity counts only the subject's candidates. The roster, hall tickets and capacity all use `ExamService::supplementaryCandidates()`.
- **2026-12-12 — Marks entry is keyed by division, not the exam's year (review fix).** A division belongs to one academic year, so the allocation check is `(subject, division, faculty)`. That lets the faculty who taught the semester enter marks for a supplementary exam held the following year. Replaces "(exam's academic year, subject, division)" above.
- **2026-12-12 — Revaluation re-grades one subject (review fix).** Only the revalued subject is re-graded, with the grade scale in force at that time. Every other subject keeps the grade point it was published with, so a grade-scale change after publish does not alter them. A later published result of the same semester (a supplementary) that copied the same attempt (`attempt_no` equal) gets the new row too, and CGPA is refreshed from it. A re-attempted subject keeps its own marks. Revaluation is refused for a paper the student was absent in.
- **2026-12-12 — Dropped students get no result (review fix).** Compute and publish use the students who have marks and are not dropped. Unpublished results of anyone else are deleted at compute and again at publish.
- **2026-12-12 — Certificate PDFs and rollbacks (review fix).** A certificate PDF stored during issue or reissue is deleted if that transaction fails, so no orphan files remain.
- **2026-12-12 — Not built in Phase 5:**
  - Revaluation fee payment integration (waits for optional online fee head flow).
  - Library no-dues integration (Library is optional Phase 8).
  - Automated promotion eligibility check from results in `PromoteStudentsAction` (promotion continues to use manual detain selection).
  - PDF export of rank lists / subject-wise reports (Excel export is implemented; PDF report hub arrives in Phase 6).

## Phase 6 — Notices, Assignments, Dashboards, Reports, Analytics (2026-12-12)
- **Safe Markdown & notification preferences (6A).** Notice bodies and assignment instructions render through `App\Support\SafeMarkdown` (`Str::markdown(..., ['html_input' => 'strip', 'allow_unsafe_links' => false])`) — zero third-party HTML sanitizer dependency. Per-category mail preferences are stored in `users.notification_settings` JSON (`notices` defaults off to avoid mass mail; attendance, leave, fees, exams, and certificates default on). `PublishNoticesJob` publishes scheduled notices every 5 minutes (`withoutOverlapping()->onOneServer()`).
- **Assignments roster, submission rules & FileScanner stub (6B).** Assignment rosters reuse canonical enrollment (`students.status` not `dropped`/`tc_issued`, `student_enrollments.status` `active`/`detained`, plus `student_batches` for lab allocations). Introduced `App\Contracts\FileScanner` bound to `NullFileScanner` (always returns `true`) so production virus scanning (e.g. ClamAV) is a single-binding swap. Resubmissions before `due_at` replace the single `(assignment_id, student_id)` record and delete the replaced file after commit; late submissions require `allow_late = true` and are permitted once; graded submissions (`graded_at !== null`) lock resubmission and keep marks/feedback hidden until graded.
- **Settings management, PDF headers & Audit diff viewer (6C).** `SettingsManager` saves each section inside a transaction, immediately flushes `SettingsService` cache, and logs `old` → `attributes` audit records only for keys that changed. College profile defaults live under `config('erp.college')`; uploaded PNG/JPG logos (`≤ 1 MB`) are stored privately and injected into all 6 PDF views via `resources/views/pdf/_header.blade.php` and `PdfService::collegeLogoDataUri()`. `AuditLogIndex` inspects both Spatie Activitylog v5 `attribute_changes` and manual `properties`, requiring both `audit.view` and `reports.export` for Excel export.
- **Unified Reports Hub, background exports & Risk Scoring (6D).** Added 15 `App\Reports\Contracts\Report` classes in `ReportRegistry`; `AbstractReport::allowedFor()` enforces `reports.view` alongside module permissions so Student/Parent roles holding `fees.view` never gain report access. Exports ≤ 2,000 rows stream synchronously (`ArrayExport` XLSX / DomPDF `pdf/report.blade.php` capped at 5,000 rows); > 2,000 rows dispatch `ExportReportJob` storing privately under `exports/{user_id}/` + `ReportReadyNotification` (`exports:prune` removes files > 7 days daily at 03:00). `RiskScoreService` is pure (`attendance < min_percent` +40, `failed_subjects >= 1` +30, `max_fee_overdue_days > 30` strictly +20, `pending_assignments >= 2` +10; capped at 100; High `>= 50`, Medium `>= 30`), evaluated across `active` + `detained` students by `RiskReportService` in ≤ 8 SQL queries.
- **Role Dashboards & Chart.js dependency (6E).** Added **Chart.js** (`chart.js` npm dev/bundle dependency, first & only external JS library added in Phase 6) with `resources/js/charts.js` (`64` lines, total custom JS `65` lines) handling Vite ESM bundling, dark mode, `livewire:navigated`, and Livewire commits. Heavy Admin/HOD/Accountant aggregates are cached for 5 minutes via `Cache::remember`; personal Faculty/Student/Parent widgets are un-cached. Unpublished/withheld results are never surfaced. Parent dashboards validate `?child=` ownership with 403.
- **Risk score counts only the evaluated year's pending assignments (6D review fix).** `RiskReportService` passes its academic year to `AssignmentService::pendingCountsForStudents($ids, $yearId)`, the same scope as attendance, so missed assignments from earlier years never keep adding the pending-assignments weight. The student dashboard's overdue count is unchanged (all years, `$academicYearId = null`).
- **Not built in Phase 6:**
  - Production antivirus binary adapter (`NullFileScanner` is in place behind `App\Contracts\FileScanner`).
  - SMS / push notification delivery channels.
  - Scheduled recurring emailed reports (interactive + >2,000-row queued exports implemented).
