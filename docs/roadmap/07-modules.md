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

