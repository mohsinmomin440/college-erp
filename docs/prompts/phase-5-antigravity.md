# Phase 5: Exams, Marks, Results, Marksheets, Certificates (build brief)

You are building **Phase 5** of a Laravel College ERP. Phases 0–4 are finished, merged and green.
This brief has every rule you need. Where it is silent, take the **safest** option and record it in `docs/DECISIONS.md`.
**Do not start Phase 6.**

---

## 0. Read first (in this order, and only these)

1. `CLAUDE.md` (project rules: they are binding)
2. `docs/roadmap/00-protocol.md`, `docs/roadmap/14-phases.md`, `PROGRESS.md` (root)
3. `docs/roadmap/03-architecture.md` (layering + Reusability Catalogue §3.4)
4. `docs/roadmap/06-database.md` §6.2 and §6.7, `docs/roadmap/07-modules.md` Modules 10, 11, 14
5. `docs/roadmap/05-roles-permissions.md` §5.4–5.5, `docs/roadmap/11-testing.md` §11.3, `docs/roadmap/16-dod.md`, `docs/roadmap/17-appendices.md`
6. `docs/DECISIONS.md` (Phase 3 and 4 sections show the style and the decisions already made)
7. **Phase 4 code, as the reference pattern for everything** (copy its structure, not its logic):
   `app/Services/Fees/*`, `app/Actions/Fees/*`, `app/Policies/FeePolicy.php`, `app/Livewire/Fees/*`,
   `routes/web/fees.php`, `routes/web/public.php`, `app/Services/Fees/ReceiptService.php` (numbers, on-demand PDF, QR),
   `tests/Feature/Fees`, `tests/Unit/Fees`.

### ⚠️ Hard safety rules
- **There is no `.env.testing`.** `--env=testing` points at the **dev** database. **Never** run `migrate:fresh`, `db:wipe` or `migrate:refresh` with `--env=testing`. Tests use `college_erp_test` through `phpunit.xml`: just run `php artisan test`.
- Do not run `migrate:fresh` on the dev DB. Use `php artisan migrate` and then run only your new seeder.
- Add **no new composer/npm packages.** Everything needed is installed: dompdf, maatwebsite/excel, simple-qrcode, spatie permission + activitylog.
- Do not edit earlier phases' migrations. Add new migrations only.
- Work on branch **`phase-5-exams`** (from `main`). Commit after each sub-phase (5A, 5B, 5C) with Conventional Commits. **Do not push, open a PR or merge.** The reviewer does that.

---

## 1. Project rules (from CLAUDE.md, repeated because they are checked)

- `declare(strict_types=1);` in every PHP file.
- **Business logic only in Services/Actions.** Controllers and Livewire components orchestrate only. Blade has no logic.
- FormRequests or Livewire form objects for validation; `$request->validated()` only. **Policies** for every authorization. Call `$this->authorize()` in **every** public Livewire action; use `#[Locked]` on ids.
- Every write that touches more than one table goes in `DB::transaction()`; use `lockForUpdate()` where two users can race.
- Every status/type is a **backed Enum** with `label()` and `color()`, plus `HasOptions` (see `app/Enums/Concerns`).
- DB **unique constraints** for every business uniqueness rule. FKs with explicit `restrictOnDelete()` for history tables and `cascadeOnDelete()` only for pure children.
- No N+1: eager-load. `preventLazyLoading` is already on, so a lazy load throws in tests.
- Domain errors: throw `App\Exceptions\Domain\*` (extend the existing `DomainException`). Create `ExamException`, `MarksException`, `ResultAlreadyPublishedException` and `CertificateException`.
- Audit: models use the `HasAuditTrail` trait. Marks edits, reopen, publish, revaluation, withhold and certificate issue must appear in the activity log.
- **No floats for marks maths.** See §5. Marks are `decimal(5,2)`.
- Every feature has Pest tests: happy path, validation failure, authorization failure (403/404) and the edge cases listed here.
- Reuse: `NumberSequenceService`, `PdfService` (`render`, `inline`, `qrDataUri`), `UploadService`, `BulkImportService` + `BaseImport` + `RowReader`, `Exports\ArrayExport`, `BaseDataTable`, `BaseForm`, `BaseImportPage`, `x-ui.*` / `x-form.*` components, `Toast`, `SettingsService` / `setting()`, `AcademicContext`, `AttendanceCalculator`, the Notifications `Concerns`, `AccountService::deactivate`.

---

## 2. Data model (new migrations)

Use these tables. The names follow roadmap §6.7, with the additions marked ➕.

| Table | Columns / constraints |
|---|---|
| `exams` | academic_year_id, semester_id, name, type (`ExamType`), start_date, end_date, status (`ExamStatus`), created_by; index (academic_year_id, semester_id) |
| `exam_schedules` | exam_id (cascade), subject_id, date, start_time, end_time, room_id nullable, max_marks; **unique(exam_id, subject_id)** |
| ➕ `mark_sheets` | exam_id, subject_id, division_id, status (`MarkStatus`), submitted_by/at, verified_by/at, return_comment nullable, reopen_reason nullable; **unique(exam_id, subject_id, division_id)**. This is the workflow unit: one subject of one division in one exam. |
| `marks` | mark_sheet_id, exam_id, subject_id, student_id, internal_marks decimal(5,2) null, external_marks decimal(5,2) null, is_absent bool, status (`MarkStatus`, kept equal to the sheet's status), entered_by, verified_by; **unique(exam_id, subject_id, student_id)**; index (student_id, exam_id) |
| `mark_revisions` | mark_id, old_values json, new_values json, reason, changed_by, timestamps |
| `results` | student_id, exam_id, semester_id, total_marks decimal(7,2), max_marks int, percentage decimal(5,2), sgpa decimal(4,2) null, result_status (`ResultStatus`), backlog_count, computed_at, published_at null, ➕ withheld_reason null, ➕ verification_id (ULID, unique); **unique(student_id, semester_id, exam_id)** |
| `result_subjects` | result_id (cascade), subject_id, internal, external, total (decimal), max_total int, grade, grade_point decimal(4,2), credits int, credits_earned int, is_pass, is_absent, attempt_no; unique(result_id, subject_id) |
| `cgpa_snapshots` | student_id, semester_id, exam_id (the publish that produced it), cgpa decimal(4,2) null, total_credits, earned_credits; **unique(student_id, semester_id)** (updated, not duplicated) |
| `hall_tickets` | student_id, exam_id, ticket_no **unique**, blocked_reasons json null, override_by null, override_reason null, issued_at null; **unique(student_id, exam_id)**, ➕ verification_id (ULID, unique) |
| `revaluation_requests` | student_id, exam_id, subject_id, result_id, fee_payment_id nullable (no fee in Phase 5), reason, status (`RevaluationStatus`), decided_by, remarks, old_external, new_external; **unique(student_id, exam_id, subject_id)** |
| `certificate_requests` | student_id, type (`CertificateType`), purpose, status (`CertificateStatus`), requested_by (user), decided_by, remarks, certificate_no **unique** null, copy_no default 1, issued_at, pdf_upload_id null, ➕ result_id null (for marksheet copy), ➕ leaving_date null (TC), ➕ verification_id (ULID, unique) |

**Enums** (Appendix A plus additions):
- `ExamType {Internal, External, Practical, Supplementary}`
- `ExamStatus {Draft, Scheduled, MarksEntry, Verification, Published}` with `canTransitionTo()`
- `MarkStatus {Draft, Submitted, Returned, Verified, Published}`
- `ResultStatus {Pass, Fail, Atkt, Absent, Withheld}`
- `CertificateType {Bonafide, Character, Tc, MarksheetCopy}` with a `prefix()` method returning BON/CHR/TC/MSC
- `CertificateStatus {Requested, Approved, Rejected, Issued}`
- `RevaluationStatus {Requested, Rejected, Completed}`

Factories for every new model.

**New settings** (`config/erp.php` → `exams` / `certificates`; record each in DECISIONS):
`exams.revaluation_window_days = 15`; `certificates.tc_deactivate_after_days = 0` (deactivate on the leaving date).
The existing `exams.atkt_limit = 2` and `exams.block_hall_ticket_if_defaulter = true` stay.

---

## 3. Sub-phase 5A: Exams, schedule, hall tickets

### 3.1 Exams (`ExamService`)
- Create/edit: name, type, year, semester, start ≤ end, dates inside the academic year. Editable only while `Draft`.
- Status flow (only forward, Admin or HOD of the course's department, `exams.manage`):
  `Draft → Scheduled` (needs ≥ 1 schedule row; the schedule is locked after this) → `MarksEntry` (creates the `mark_sheets`, see 4.1) → `Verification` → `Published` (only through `PublishResultsAction`).
  Any other jump throws `ExamException`.
- Delete only in `Draft` with no schedules.
- **Exam types (decision, record it):** an `External` exam is the semester-end exam. It carries **both** internal and external marks for every subject of the semester, and **results are computed only for `External` and `Supplementary` exams.** `Internal` and `Practical` exams have a schedule and marks entry (internal component only, external hidden) but produce no SGPA/result.
- HOD scope: only exams whose semester's course is in their department.

### 3.2 Schedule (`ExamScheduleService`)
- Row: subject (must belong to the exam's semester and be active; for `Supplementary`, only subjects that someone failed), date inside the exam's dates, start < end, room optional, max_marks (defaults to the subject's `external_max`; to `internal_max` for Internal/Practical).
- **Clash validation** (throw `ExamException` with a clear message):
  1. Two papers of the **same exam** that overlap on the same date (all students of a semester sit every paper).
  2. Two papers of **any exam of the same semester and year** that overlap.
  3. The same **room** used at an overlapping time by any exam.
  4. **Room capacity:** if a room is given, the number of students enrolled in that semester and year must be ≤ `rooms.capacity`. Room is optional (decision: large batches use several rooms, which are not modelled).
  Overlap = same date AND `start < other_end AND other_start < end` (touching ends are allowed).
- Editable only while the exam is `Draft`.

### 3.3 Hall tickets (`HallTicketService`)
- "Generate" (Admin/HOD, exam must be `Scheduled` or later): for every student **enrolled** (`student_enrollments`, status `active` or `detained`) in the exam's year + semester. For Supplementary: only students with a failed latest attempt in a scheduled subject.
- **Idempotent:** a second run creates only missing tickets and never renumbers.
- Ticket no: `NumberSequenceService`, key `hall_ticket`, scope `exam id` → `HT/{exam id}/0001`.
- **Blocking**, only when `exams.block_hall_ticket_if_defaulter` is on (decision: this one setting gates both checks):
  - Fee defaulter = the student has any `fee_installments` with status `overdue` in the exam's academic year.
  - Short attendance = `AttendanceCalculator` overall % for the semester is `< attendance.min_percent`. A `null` % (no sessions) is **not** blocked.
  - A blocked ticket stores `blocked_reasons` and has `issued_at = null`. Admin can **override** one ticket with a required reason (stored + activity log), which sets `issued_at`.
- PDF (`PdfService`, A5 or A4): college name, exam, student photo, name, enrollment no, ticket no, the paper table (date/time/subject/room), and a QR to a signed public verify URL (§4.6 token). Students/parents download only their own issued tickets (403 if blocked or someone else's).

### 3.4 Tests 5A
Clash rules 1–4 (each rejected) + touching times allowed; schedule locked after Draft; invalid status jumps rejected; HOD of another department gets 403; tickets idempotent (run twice = same count and numbers); defaulter and short attendance blocked only when the setting is on; override needs a reason; a student cannot download another student's ticket.

---

## 4. Sub-phase 5B: Marks, results, publish, marksheet

### 4.1 Mark sheets and entry (`MarksService`)
- Entering `MarksEntry` creates one `mark_sheets` row per (scheduled subject × division of that semester and year), status `Draft` (idempotent, unique key).
- **Who enters:** a faculty with a `subject_allocations` row for (exam's year, subject, division), any batch (decision). Permission `marks.enter`. Everyone else gets 403, including another faculty.
- **Roster:** students enrolled in that year + semester + division (status active/detained). Supplementary: only students who failed that subject in their latest attempt.
- Marks for a student **not on the roster** are rejected (`MarksException`).
- **Late-added student:** when a sheet opens, any roster student without a `marks` row gets one (empty draft). If the sheet is already submitted or verified, the student shows as "missing" and publish is blocked (4.5) until the HOD reopens the sheet.
- Validation per row: `0 ≤ internal ≤ subject.internal_max`, `0 ≤ external ≤ subject.external_max`, at most 2 decimals. `is_absent = true` means **absent in the external paper**: external must be null, but internal may still be entered (edge case: absent in external, present in internal). Internal/Practical exams: only internal is entered.
- **Auto-save draft** (Livewire, debounced, per row). A save only works while the sheet is `Draft` or `Returned`, and the exam is `MarksEntry` or `Verification`.
- **Submit:** every roster student must have marks or be absent → sheet + marks `Submitted`, `submitted_by/at`.
- **HOD verify** (`marks.verify`, sheet's subject in the HOD's department): `Verified` (`verified_by/at`, fires `MarksVerified` → in-app notification to Admins) **or return** with a required comment → `Returned` (faculty can edit again).
- **Reopen after verify:** only the HOD (before publish), with a required reason → sheet `Returned`, reason stored, activity log. Every mark changed after that writes a `mark_revisions` row (old, new, reason, changed_by).
- **After `Published`:** no edits at all except through revaluation (5C). Faculty can never edit `Submitted`/`Verified`/`Published` sheets.
- Use optimistic locking on save (`updated_at` check) so two tabs cannot overwrite each other silently.

### 4.2 Excel import (`Imports\MarksImport` on `BaseImport` / `BulkImportService`)
- Template download per sheet (`ArrayExport`): enrollment_no, name, internal, external, absent (Y/N), pre-filled with the roster.
- Upload: the same rules as manual entry, dry-run preview, row-level error report (unknown enrollment, not on the roster, above max, absent with external marks, duplicate row), **all-or-nothing** by default. Only into a `Draft`/`Returned` sheet. Reuse `BaseImportPage`.

### 4.3 `GradeCalculator` (pure class, `app/Services/Exams`, **100% unit-tested**)
**Rule: no float maths.** Work in integer **hundredths** (marks × 100) and compare with cross-multiplication. Round with an integer half-up helper.
- `subjectOutcome(internal, external, isAbsent, Subject rules)` returns total, pass, grade, grade_point and credits_earned:
  - `total = internal + external` (null counts as 0).
  - **pass** iff `internal ≥ internal_pass` AND `external ≥ external_pass` AND `total ≥ total_pass` AND NOT absent.
  - **grade:** `percent = total / (internal_max + external_max) × 100`. Find the `grade_scales` band using the **un-rounded** percent: band if `total×100×100 ≥ min_percent×100 × max_total` (all integers). Example: 59.99 / 100 → **B** (55–59.99), not B+.
  - Failed ⇒ grade `F`, point 0. `credits_earned = pass ? credits : 0`.
- `sgpa(rows)` = `Σ(grade_point × credits) / Σ(credits of every subject in the semester)`. Failed subjects stay in the denominator with 0 points. Round **half-up to 2 decimals**. Σcredits = 0 ⇒ `null` (UI shows "—").
- `resultStatus(rows, atktLimit)`: every subject absent → `Absent`; 0 fails → `Pass`; fails ≤ limit → `Atkt`; more → `Fail`. An absent subject counts as a fail.
- `cgpa(semesters)` = `Σ(grade_point × credits of the latest attempt of each subject, across semesters) / Σ(credits registered across semesters)`, half-up 2 decimals, null if 0.
- Read the grade scale **once per run** (cached, cleared when the scale changes). Do not query per student.

### 4.4 `ComputeResultsAction` + `ComputeResultsJob`
- Only for `External`/`Supplementary` exams in `Verification` status, and only when **every** mark sheet is `Verified` (otherwise an `ExamException` lists the pending sheets).
- Per student: build `result_subjects` with `GradeCalculator`, then totals, percentage (Σtotal/Σmax, 2 dp), SGPA, status, `backlog_count` (failed subjects), `computed_at`.
- **Idempotent and re-runnable until published:** upsert by `(student, semester, exam)` and replace the `result_subjects` inside one transaction per student. Run it 3× and the result is the same. If the result is already published, throw `ResultAlreadyPublishedException`.
- `ComputeResultsJob`: chunks of 200, `ShouldBeUnique` on the exam id, `$tries = 3`, `backoff = [60, 300, 900]`, a `failed()` that logs. Tests may call the action directly.
- **Supplementary exams:** the new result for (student, semester, supp exam) contains **all subjects of the semester**: the re-attempted subjects get the new marks with `attempt_no = previous + 1`; the others are copied from the student's latest published result for that semester. The SGPA is recomputed on that full set. The **effective** result of a semester = the latest **published** result for it.
- Admin can **withhold** a student's result with a reason (status `Withheld`, activity log). A withheld result is published but hidden from the student and the verify page.

### 4.5 `PublishResultsAction` (`results.publish`, Admin only; the HOD cannot)
Checks, then one transaction:
1. Every sheet is `Verified`, and every roster student has a mark row with marks or absent (no missing students; the error lists them).
2. Results are computed and not stale: `computed_at` ≥ the newest `marks.updated_at` of the exam, otherwise "re-run compute".
3. Set `published_at` on results; marks + sheets → `Published`; exam → `Published`.
4. Write/update `cgpa_snapshots` for every student in the exam (CGPA counts only **published** effective results).
After commit: `ResultsPublished` event → notify each student + the primary parent (in-app + mail if an email exists), **chunked**. Publishing twice does nothing.

### 4.6 Verification token (reusable: `App\Support\VerificationToken`)
- Token = `{ulid}.{hmac}`, where hmac = the first 32 hex chars of `hash_hmac('sha256', "{purpose}|{ulid}", app.key)`, and the purpose is one of `result|certificate|hall_ticket`.
- Check with `hash_equals`, then look up by `verification_id`. A wrong purpose, a changed character, a numeric id or an unknown ULID ⇒ **404** (the same response every time, so nothing can be enumerated). Throttle `60,1`.
- Public routes in `routes/web/public.php`: `/verify/result/{token}`, `/verify/certificate/{token}`, `/verify/hall-ticket/{token}`.
- The result page shows only: name, enrollment no, course, semester, exam, SGPA, status. Unpublished or withheld ⇒ 404.

### 4.7 Marksheet PDF (`MarksheetService`, rendered on demand like receipts)
College header, student details, subject table (code, name, credits, internal, external, total, grade, grade point), SGPA, CGPA (from the snapshot), result status, issue date, signature block, and a QR to `/verify/result/{token}`. Only for published, not withheld results. Student/parent: own or children only; staff by scope.

### 4.8 Visibility (`Result::scopeVisibleTo`, `ResultPolicy`, `results.view`)
Admin: all. HOD: their department's courses. Faculty: students of the divisions they are allocated to. Student: own **published, not withheld** results. Parent: their children's, same rule.
**Unpublished results must not leak anywhere**: not in lists, the PDF, the verify page or the student dashboard.

### 4.9 Tests 5B (mandatory tests 10, 11, 15)
- **#10:** marks > max rejected; negative rejected; 3 decimals rejected; absent + external rejected; absent + internal accepted; faculty B gets 403 on faculty A's sheet; faculty edit after submit/verify is blocked; HOD return → faculty can edit; reopen needs a reason and writes `mark_revisions`; only Admin publishes (HOD 403); a student **cannot** see the result before publish (list, PDF route, verify URL all deny) and can after.
- **#11 golden values** (`tests/Unit/Exams/GradeCalculatorTest.php`, data-driven):
  - Appendix C: S1 4cr A+ (9), S2 3cr B (6), S3 3cr F (0) → **SGPA 5.40**, status **atkt**, credits earned **7**.
  - Sem 2: S4 4cr A (8), S5 4cr B+ (7) → **SGPA 7.50**. CGPA before backlog = (54 + 60) / 18 = **6.33**.
  - S3 cleared in the supplementary exam with P (4) → Sem 1 SGPA = 66/10 = **6.60**, CGPA = 126/18 = **7.00**.
  - Boundary: 59.99/100 → **B**; 60.00 → **B+**. Fails internal_pass alone with total ≥ total_pass → **F**.
  - Half-up: a raw SGPA of x.xx5 rounds up (e.g. 6.675 → **6.68**). Zero credits → **null**. All absent → **absent**. 3 fails with limit 2 → **fail**.
- **#15:** forged/edited/other-purpose/numeric tokens → 404; a valid token → 200.
- Compute is idempotent (3 runs, identical rows); compute after publish throws; publish with a missing student or a stale compute is refused; the publish notifications are sent (`Notification::fake`); an integration test runs marks → verify → compute → publish → marksheet PDF bytes start with `%PDF`.

---

## 5. Sub-phase 5C: Revaluation, certificates, result reports

### 5.1 Revaluation (`RevaluationService`)
- A student or parent requests it for a subject of a **published** result within `exams.revaluation_window_days` of `published_at`. One request per (student, exam, subject); a reason is required. No fee in Phase 5 (`fee_payment_id` stays null; decision).
- The HOD of the subject's department or an Admin decides:
  - **Reject** with remarks.
  - **Complete**, entering the new external marks and a reason (validated like 4.1). In one transaction: update `marks` and write a `mark_revisions` row (old/new/reason), recompute **only that student's** result for that exam (the old values stay in `mark_revisions` and the activity log), keep `published_at` and set a `revised_at` column (➕ add to `results`), recompute the student's `cgpa_snapshots` for that semester and every later one, notify the student. Unchanged marks → completed with "no change".
- Tests: outside the window rejected; duplicate request rejected; another student's request 403; completion changes the grade/SGPA/CGPA correctly; other students' results are untouched.

### 5.2 Certificates (`CertificateService`)
- **Request:** a student, or a parent for a child (`certificates.request`), picks a type + purpose. At most one open (`Requested`/`Approved`) request per student per type. Marksheet copy must name one of the student's published results.
- **Decide** (Admin, `certificates.approve`): reject (remarks required) or approve.
  - **TC no-dues check:** every `student_fees` invoice of the student has zero outstanding (reuse the Fees models/services; do not re-implement the maths). Library is treated as clear (no library module yet; decision). If the check fails, approval is refused with the amount due. A TC also needs a `leaving_date` (≥ today).
- **Issue** (Admin, in one transaction): number from `NumberSequenceService`, unique and sequential per type and year: `{prefix}/{academic year}/0001` (e.g. `TC/2026-27/0001`), issued_at, verification id. Render the PDF via `PdfService` and **store** it privately with `UploadService` (`pdf_upload_id`). A certificate's content is frozen at issue time; this differs from receipts, so record the decision.
  - **TC:** student status → `TcIssued`, the current enrollment → `left`, and the user account is deactivated on `leaving_date + certificates.tc_deactivate_after_days` by a daily `DeactivateTcStudentsJob` (01:30, `withoutOverlapping()->onOneServer()`) that uses `AccountService::deactivate`. Idempotent.
  - Event `CertificateIssued` → notify the student (and the parent if they requested it).
- **Reissue** (Admin): the same certificate_no, `copy_no + 1`, a new PDF with a **"DUPLICATE"** marking. Activity log.
- Download: the owner student/parent and Admin only. Verify page `/verify/certificate/{token}`: type, number, name, issue date, "duplicate copy n" if any.
- Tests: TC refused with dues and allowed when paid; numbers sequential per type (BON 0001, 0002; TC 0001); a duplicate open request rejected; reject without remarks fails; another student's download 403; the deactivation job runs once and is idempotent; a forged token 404.

### 5.3 Result reports (`ResultReportService`, page `/results/reports`, Excel via `ArrayExport`)
- **Rank list / toppers** per exam (optionally per division): ordered by SGPA desc, then percentage desc, then enrollment no asc; only Pass rows rank; ties share a rank (1, 1, 3).
- **Subject-wise analysis:** appeared, absent, passed, pass %, average, highest, and the grade distribution per subject.
- Scope: Admin all, HOD department. Unpublished exams are shown to staff marked "provisional".

---

## 6. UI (Livewire + existing components; mobile width; loading/empty/error/success states)

Add `routes/web/exams.php` (required from `routes/web.php` inside the `portal` group) and menu entries in `config/navigation.php` with permissions.

| Route | Who | What |
|---|---|---|
| `/exams` | Admin, HOD | List (BaseDataTable: year, semester, type, status filters) + create |
| `/exams/{exam}` | Admin, HOD | Tabs: Schedule (rows + clash errors), Status actions, Hall tickets (generate, blocked list + override), Mark sheets (status grid per subject × division), Results (compute, preview, withhold, publish with a confirm modal) |
| `/marks` | Faculty | My mark sheets (status badges) |
| `/marks/sheets/{sheet}` | Faculty / HOD | Marks grid: auto-save, absent toggle, row errors inline, submit; import/template buttons. HOD: verify / return / reopen |
| `/marks/verify` | HOD | Queue of submitted sheets in their department |
| `/results/me` | Student / Parent (child picker) | Published results, marksheet PDF, revaluation request, hall tickets |
| `/results/{result}/marksheet` | Scoped | PDF |
| `/results/reports` | Admin, HOD | Rank list, subject analysis, export |
| `/revaluations` | HOD, Admin | Requests queue |
| `/certificates` | Student/Parent: my requests + new request; Admin: queue → approve/reject/issue/reissue/download |
| public `/verify/result|certificate|hall-ticket/{token}` | anyone | Minimal confirmation page (guest layout) |

Link the student profile to Results and Certificates (as Phase 4 did for Fees).

---

## 7. Seeder

`ExamDemoSeeder` (non-production, idempotent, called from `DatabaseSeeder` after `FeeDemoSeeder`): for the demo BCA Sem 1 · A: one `External` exam with a schedule, hall tickets, verified marks with a realistic spread (including one failure and one absent), computed and **published** results, plus one pending certificate request from `student@demo.test`. Run it on the dev DB with `php artisan db:seed --class=ExamDemoSeeder` (**not** `migrate:fresh`).

---

## 8. Finish checklist (do all of this, in order)

1. `composer lint` → `composer analyse` (Larastan level 6, **0 errors**) → `php artisan test`: **all green**. Fix rather than suppress: no new `@phpstan-ignore` and no baseline additions.
2. Manually open: marks grid, publish flow, a marksheet PDF (the QR opens the verify page), a hall ticket PDF, a certificate PDF.
3. Update `PROGRESS.md`: tick Phase 5 + 5A/5B/5C, rewrite "Current phase", add a "Phase 5 — what exists" section (the same format as Phase 4: Tables, Enums, Logic, Access, UI, Seeders) and a Log line with the test count.
4. Add a `## Phase 5 — Exams, Results, Certificates` section to `docs/DECISIONS.md` with **every** decision marked "decision" in this brief plus any of your own, and a "Not built in Phase 5" list.
5. Commit per sub-phase on `phase-5-exams`, for example `feat(exams): phase 5A — exams, schedule, hall tickets`. Do not push.

## 9. Hand-off summary (paste this back to the reviewer, filled in)

```
PHASE 5 SUMMARY
Branch / commits: <branch> — <hash + message per commit>
Checks: lint <ok/fail> | Larastan <n errors> | Pest <n tests / n assertions, n failed>
Migrations added: <file names>
Tables: <list>
Enums: <list>
Services / Actions / Jobs / Events / Listeners / Notifications: <list with paths>
Policies + permissions used: <list>
Routes added: <name → url>
Livewire components: <list>
Tests added: <files, and which mandatory cases (10, 11, 15) each covers>
Golden values asserted: <the exact numbers>
Decisions recorded: <bullet list>
Deviations from this brief and why: <list, or "none">
Not built / known gaps: <list>
Files changed outside Phase 5 (existing files touched): <list + why>
```
