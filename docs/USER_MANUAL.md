# College ERP — User Manual

Role-by-role operational reference across all **7 system roles**, public verification flows, bilingual language switching (`English` / `ગુજરાતી`), and mobile REST API access.

> **Demo Password:** All seeded non-production accounts in the demo dataset use `Password@123`. Privileged accounts (`super-admin`, `admin`, `accountant`) require TOTP 2FA setup on their first web login.

---

## Common Controls (All Authenticated Roles)

- **Role Switcher:** Multi-role users (for example, `hod` + `faculty`) switch active dashboard and sidebar context from the top-right user menu (`POST /account/role`).
- **Language Switcher (`English` / `ગુજરાતી`):** Available in the top-right user menu and on guest auth screens (`POST /locale`), persisted on `users.locale` (`en` / `gu`) across login sessions.
- **Notifications:** Bell icon polls unread counts every 30s; manage history at `/notifications` and per-category email toggles at `/account/notifications/preferences`.
- **Account Security:** Change password (`/account/password` — rejects current + last 3 passwords, invalidates other sessions) or configure TOTP 2FA + 8 recovery codes (`/account/two-factor`).

---

## 1. Super Admin (`superadmin@demo.test` / `EMP-DEMO-0001`)

Full college configuration, role administration, telemetry monitoring, and audit governance.

- **Admin Dashboard (`/admin/dashboard`):** View institution-wide enrollment, today's attendance snapshot, monthly fee collection trend chart, open approvals, and active notices.
- **Roles & Permissions (`/admin/roles`):** Manage built-in system roles (`Roles` permissions locked where protected) or create custom roles; assign user-specific overrides at `/admin/users/{user}/roles`.
- **System Settings (`/settings`):** Configure institution name, address, college logo PDF header (PNG/JPG `<= 1 MB`), fee fine rates (`fees.fine_per_day_paise`, `grace_days`, `max_fine_paise`), attendance lock/shortage threshold, and exam revaluation window; send a queued test email (`Mail::TestMail`).
- **System Health Telemetry (`/system/health`):** Inspect database connectivity, pending/failed queue jobs (retry or forget individual failed jobs), scheduler heartbeat staleness (`<= 5 min` green), local storage free space, and `APP_DEBUG` production safety alert.
- **Audit Log Viewer (`/audit`):** Filter `spatie/laravel-activitylog` events across `auth` and `audit` logs, inspect field-level attribute diffs, and export Excel logs (dual-gated by `audit.view` + `reports.export`).
- **Backups:** Run `php artisan erp:backup` (scheduled daily at `02:00` via `MYSQLDUMP_PATH`) to store gzipped SQL dumps in `storage/app/private/backups/` with 14-file retention.

> **[Screenshot Placeholder — Super Admin]:** `/system/health` operational dashboard and `/audit` diff modal.

---

## 2. Admin (`admin@demo.test` / `EMP-DEMO-0002`)

End-to-end academic master setup, admissions, student lifecycle, examinations, notices, and reporting.

- **Academic Setup (`/academic`):** Manage Academic Years (`/academic/years`, enforce single `Current`), Departments (`/academic/departments`), Courses & Semesters, Subjects, Divisions & seat capacities (`/academic/divisions`), Practical Batches (`/academic/batches`), Subject Allocations, Periods, Rooms, Grade Scale, Holidays, and Year Cloning (`/academic/clone-year` with dry-run preview).
- **Division Batch Assignment (`/academic/divisions/{division}/batches`):** Bulk-assign students to practical batches (`A1`, `A2`) via checkboxes. Each student belongs to at most one batch per division; moving a student after batch-lecture attendance exists shows a warning and preserves prior records.
- **Staff Directory (`/staff`):** Invite faculty and administrative staff (`EMP-YY-0001`), edit profiles, bulk-import CSV/XLSX (`BaseImportPage`), and deactivate/reactivate accounts.
- **Admissions Review (`/admissions`):** Review online `/apply` submissions, inspect uploaded photo/marksheet documents, verify or reject individual documents, and approve applicants into a target division (atomically creates student login, parent login keyed by phone, enrollment number, and initial fee invoice).
- **Students (`/students`):** Search/filter enrolled students (full unmasked phone & email visible), add/edit profiles (`/students/create`, `/students/{student}/edit`), bulk import (`/students/import`), preview and execute semester promotion (`/students/promote` with manual detention), download PDF ID cards (`/students/{student}/id-card`), and trigger GDPR/privacy ZIP export (`/students/{student}/export`, queued automatically above 500 records).
- **Exams, Results & Certificates (`/exams`, `/revaluations`, `/certificates`):** Schedule exams (4 clash checks + room capacity), generate hall tickets & grant defaulter/short-attendance overrides with audit reasons, compute and publish results (`/exams/{exam}`), publish rank lists & subject analyses (`/results/reports`), process revaluation appeals, and approve/issue/reissue Bonafide, Attempt, or Transfer Certificates.
- **Notices & Unified Reports Hub (`/notices/manage`, `/reports`, `/reports/at-risk`):** Schedule Markdown-safe notices to targeted audiences, run any of the 15 unified Excel/PDF reports, and monitor At-Risk student flags (`RiskScoreService`).

> **[Screenshot Placeholder — Admin]:** `/academic/divisions/{division}/batches` bulk batch assigner and `/reports/at-risk` table.

---

## 3. HOD — Head of Department (`hod@demo.test` / `EMP-DEMO-HOD1`)

Department-scoped academic leadership (`hod` + `faculty` roles; cross-department records return `403`/`404`).

- **HOD Dashboard (`/hod/dashboard`):** View department attendance compliance charts, pending leave/marks queues, and department risk counts.
- **Department Staff & Allocations (`/staff`, `/academic/allocations`):** Manage faculty profiles and subject allocations scoped strictly to the HOD's department(s).
- **Batch Assignment (`/academic/divisions/{division}/batches`):** Assign or rebalance students across practical batches for own-department divisions (`403` for other departments).
- **Timetable Builder (`/timetable`):** Build conflict-free weekly timetables for own-department divisions (prevents faculty, room, division, and batch clashes while allowing parallel batches in the same period).
- **Attendance Overrides & Substitutions (`/attendance/sessions`, `/attendance/substitutions`):** Override locked attendance sessions with mandatory audit reason and assign substitute faculty for lectures.
- **Leave & Marks Verification (`/leave/approvals`, `/marks/verify`, `/revaluations`):** Approve/reject department students' leave applications (automatically syncing attendance overrides if already marked), verify/return faculty mark sheets, and review revaluation requests.

> **[Screenshot Placeholder — HOD]:** `/timetable` division builder grid and `/marks/verify` approval queue.

---

## 4. Faculty (`faculty@demo.test` / `EMP-DEMO-0004`)

Classroom attendance delivery, marks entry, assignments, and teaching materials.

- **Faculty Dashboard (`/faculty/dashboard`):** View today's scheduled classes, pending attendance alerts, ungraded assignments, and active notices.
- **Today's Lectures & Attendance (`/attendance`, `/attendance/sessions/{session}`):** Open scheduled or extra lectures, mark/invert roll call statuses (`Present`, `Absent`, `Late`, `Leave`), record lecture topics, and launch 60-second rotating **QR attendance** tokens for classroom projection.
- **Attendance & Timetable Views (`/attendance/reports`, `/timetable/me`):** Inspect weekly teaching workload, division attendance sheets, and shortage alerts.
- **Marks Entry (`/marks`, `/marks/sheets/{sheet}`, `/marks/sheets/{sheet}/import`):** Enter internal/external marks within defined max bounds (or import Excel/CSV), flag `Absent` on external papers, and submit mark sheets for HOD verification.
- **Assignments & Study Materials (`/assignments`, `/materials`):** Publish division- or batch-scoped assignments (with attachments and optional single late submission), grade uploaded student files, and share subject study materials.
- **REST API v1 Mobile Attendance:** Authenticate at `POST /api/v1/auth/login` (`faculty:read`, `faculty:attendance` abilities) to fetch `/api/v1/faculty/lectures/today`, open sessions, save drafts, and submit attendance remotely.

> **[Screenshot Placeholder — Faculty]:** `/attendance/sessions/{session}` roll call grid with active QR modal.

---

## 5. Accountant (`accountant@demo.test` / `EMP-DEMO-0003`)

Tuition structures, invoice billing, counter collection, concessions, refunds, and financial reconciliation.

- **Accountant Dashboard (`/accountant/dashboard`):** View total billed, collected, pending/overdue dues, monthly collection Chart.js breakdown, and pending concession/refund approvals.
- **Fee Setup (`/fees/heads`, `/fees/structures`):** Configure fee heads (`Tuition`, `Exam`, `Library`, etc.), per-course/semester/category structures, basis-point installment templates, and late-fine rules.
- **Invoices & Student Ledger (`/fees/invoices`, `/fees/students/{student}`):** Generate idempotent fee invoices, inspect installment balances and daily fines, collect counter payments (`Cash`, `UPI`, `Card`, `Cheque`, `DD` with idempotency `reference_no`), issue downloadable A5 QR PDF receipts (`/fees/receipts/{receipt}`), and waive fines with mandatory audit reasons.
- **Concessions & Refunds Approvals (`/fees/approvals`):** Request and approve/reject concessions or payment refunds (refunds insert negative `payment_allocations` reversal rows and issue `CN/{FY}` credit notes).
- **Fee Reports & Reconciliation (`/fees/reports`):** Export collection logs, fee defaulters, head-wise summaries, revenue forecasts, and daily payment-to-receipt/allocation reconciliation checks (`Excel` export).

> **[Screenshot Placeholder — Accountant]:** `/fees/students/{student}` ledger showing installment breakdown and receipt PDF.

---

## 6. Student (`student@demo.test` / `2026BCA0001`)

Personal academic, financial, exam, and learning self-service portal (bilingual `en`/`gu` + REST API `student:read`).

- **Student Dashboard (`/student/dashboard`):** Live attendance percentage summary, upcoming lectures, next fee due / overdue alerts, active assignments, and latest notices.
- **Profile & ID Card (`/students/me`):** View enrollment details, division/batch placement, and download official ID Card PDF.
- **Timetable, Attendance & Leave (`/timetable/me`, `/attendance/me`, `/attendance/scan`, `/leave`):** Inspect personal class timetable, subject-wise attendance bars, scan classroom QR attendance token, and apply for medical/personal leave with supporting document uploads.
- **Fees & Online Checkout (`/fees`, `/fees/invoices/{invoice}/pay`):** Review itemized fee installments, pay online via Razorpay Checkout (or configured test gateway), and download official receipts.
- **Exams, Results & Certificates (`/results/me`, `/certificates`):** Download hall tickets (unless blocked for fee dues or attendance shortage), inspect published semester SGPA/CGPA and marksheets PDF, request revaluation within `exams.revaluation_window_days`, and request/download Bonafide/TC certificates.
- **Assignments & Materials (`/assignments/me`, `/materials/me`):** Download assignment briefs/materials, upload submissions (replaceable before `due_at`; locked once graded), and inspect grades/feedback.

> **[Screenshot Placeholder — Student]:** `/student/dashboard` in Gujarati (`ગુજરાતી`) locale and `/results/me` marksheet view.

---

## 7. Parent / Guardian (`parent@demo.test` / `9800000001`)

Guardian view across one or more linked siblings sharing the same registered phone login (`parent:read` API ability).

- **Parent Dashboard (`/parent/dashboard`):** Switch between linked children via `?child=` selector; review child attendance KPI, overdue dues, latest published SGPA, and notices.
- **Attendance & Timetable Monitoring (`/attendance/students/{student}`, `/timetable/me`):** Track daily/subject attendance percentages and weekly schedules for linked children only (`403`/`404` on unrelated students).
- **Online Fee Payment & Receipts (`/fees`, `/fees/students/{student}`):** Pay child installments online and download payment receipts.
- **Results & Certificates (`/results/me`, `/certificates`):** View published results and download marksheet or issued certificate PDFs.

> **[Screenshot Placeholder — Parent]:** `/parent/dashboard` with child switcher and fee payment status card.

---

## Public Pages (No Login Required)

- **`/apply`:** Prospective student admission form with file uploads (`APP-YYYY-NNNN` application number generated).
- **`/receipts/{receipt}/verify` (Signed):** Public payment receipt authenticity check from PDF QR code (contact fields masked).
- **`/verify/result/{token}`, `/verify/certificate/{token}`, `/verify/hall-ticket/{token}`:** HMAC-SHA256 signed public verification pages returning uniform `404` for forged, invalid, unpublished, or withheld records.

---

## Screenshot Capture Checklist

Before archiving a release build with real browser captures, replace the `[Screenshot Placeholder]` callouts above with PNG captures taken at desktop (`1280x800`) and mobile (`390x844`) widths against a freshly seeded `migrate:fresh --seed` environment:

- [ ] Super Admin (`/system/health`, `/audit`)
- [ ] Admin (`/academic/divisions/{division}/batches`, `/reports/at-risk`)
- [ ] HOD (`/timetable`, `/marks/verify`)
- [ ] Faculty (`/attendance/sessions/{session}`)
- [ ] Accountant (`/fees/students/{student}`)
- [ ] Student (`/student/dashboard` in `gu`, `/results/me`)
- [ ] Parent (`/parent/dashboard`)
