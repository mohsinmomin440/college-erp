# College ERP — Quality Assurance Report (Phase 7F)

Completed against [docs/roadmap/11-testing.md](roadmap/11-testing.md) §11.5 on **2026-12-13** across automated test suites, static analysis, live HTTP/REST API smoke tests, security/performance audits, and manual review.

---

## 1. Automated Verification Gate

| Check | Command | Outcome | Notes |
|---|---|---|---|
| **Code Formatting** | `composer lint -- --test` | Passed | Laravel Pint strict-types & style checks clean |
| **Static Analysis** | `composer analyse` | Passed (`0 errors`) | Larastan Level 6, zero `@phpstan-ignore` or baseline suppressions |
| **Automated Tests** | `php artisan test --compact` | Passed (`574 tests / 6,791 assertions`) | Executed against `college_erp_test` (MySQL 8.0) |
| **Frontend Build** | `npm run build` | Passed | Vite 8.4.2 + Tailwind CSS 4 + Chart.js 4 bundle (`777ms`) |
| **Security Audit** | `composer audit --no-interaction` | Passed (`0 advisories`) | Zero known dependency vulnerabilities |
| **Coverage Threshold** | CI `--coverage --min=80` | Not run locally | Local PHP 8.5.13 has no `pcov`/`xdebug` extension; enforced by `.github/workflows/ci.yml` on PHP 8.4 + `pcov` |

---

## 2. Role-Wise Walkthrough & Fresh Seed Verification (§11.5)

### Fresh `migrate:fresh --seed` & Idempotency
- Executed `php artisan migrate:fresh --seed` twice sequentially against isolated MySQL databases (`college_erp_seed_verify` and `college_erp_qa`):
  - **240** enrolled students + guardians (`60` per division across `BCA Sem 1 A/B`, `BCA Sem 3 A`, `BCOM Sem 1 A`) with `student_batches` (`A1/A2`, `B1/B2`) and **3** pending admission applications.
  - **12** Faculty (`1` HOD + `11` Faculty), **2** Staff (`Admin`, `Accountant`), **1** Super Admin, **3** Departments, **5** Courses, **40** Subjects, **13** Subject Allocations.
  - **180** Attendance Sessions (**10,260** records) across 6 weeks (`42` days) with realistic shortage distribution (`< 75%`) and `1` pending leave.
  - **5** Fee Structures, **240** Invoices (Paid / Partial / Overdue with accrued fines), **160** Payments + balanced `PaymentAllocation` / `Receipt` records.
  - **1** External Exam (`BCA Sem 1`), **120** Hall Tickets, **4** verified Mark Sheets, **120** published Results (`2` failures, `2` absents), and **1** Certificate request.
  - **6** Notices, **2** Assignments (graded + pending submissions), and **2** Study Materials (`CommunicationDemoSeeder`).
  - Verified second `php artisan db:seed` pass is strictly idempotent (`< 1.1s`) in both CLI runs and `DemoSeedTest`.

### Role Coverage & Security Boundaries
| Role | Primary Flows Verified | Key Proof |
|---|---|---|
| **Super Admin** | Role matrix CRUD, settings & logo, `/system/health`, `/audit` diff & export, `erp:backup` | `RoleManagementTest`, `SettingsAndAuditTest`, `SystemHealthAndBackupTest` |
| **Admin** | Academic Setup, Clone Year, Bulk Batch Assignment (`/academic/divisions/{division}/batches`), Admissions approval, Students CRUD/Import/Promote/Privacy Export, Exams & Publishing, Reports | `BatchAssignmentTest`, `AdmissionApprovalTest`, `StudentManagementTest`, `StudentPrivacyExportTest`, `ExamAndHallTicketTest` |
| **HOD** | Own-department Staff, Batch Assignment (`403` for other depts), Timetable Builder, Post-Lock Overrides, Leave Approvals, Mark Sheet Verify | `BatchAssignmentTest`, `TimetableTest`, `AttendanceMarkingTest`, `LeaveAndAlertTest`, `MarksAndResultsTest` |
| **Faculty** | Today's Lectures, Roll Call + QR generation, Subject Allocation scoping, Marks entry & CSV/Excel import, Assignments & Grading | `Phase3PagesTest`, `QrSubstitutionReportTest`, `AssignmentAndSubmissionTest`, `ApiFacultyAttendanceTest` |
| **Accountant** | Fee Heads/Structures, Invoice generation, Counter collection (`Cash/UPI/Cheque/DD`), Fine waivers, Concessions & Refunds, Daily Reconciliation | `FeeCollectionTest`, `ConcessionRefundSetupTest`, `Phase4PagesTest` |
| **Student** | Dashboard (Chart.js), Profile & ID Card, My Timetable, QR Scan, Leave Apply, Online Checkout (`FakeGateway` + Webhook), Results/Revaluation/Certificates, Gujarati UI (`POST /locale`) | `Phase3PagesTest`, `OnlinePaymentTest`, `RevaluationCertificateReportTest`, `LocalizationTest`, `ApiStudentAndParentTest` |
| **Parent** | Multi-child `?child=` isolation (`403` on tamper), Attendance, Fee Payment, Published Results & Receipts | `RoleDashboardsTest`, `StudentManagementTest`, `ApiStudentAndParentTest` |

---

## 3. Live HTTP, REST API v1, Localization & Health Smoke Run

Executed against a live temporary `php artisan serve` (`http://127.0.0.1:8011`) backed by freshly seeded `college_erp_qa` MySQL database:

- **Public `/apply`:** HTTP `200`.
- **REST API v1 (`/api/v1`):**
  - `student@demo.test` login → `200`; `/me`, `/students/{id}/attendance`, `/students/{id}/fees`, `/students/{id}/results`, `/notices` → all `200`; `POST /auth/logout` → `200`.
  - `parent@demo.test` login → `200`; `/me` returned `children: 1`.
  - `faculty@demo.test` login → `200`; `/faculty/lectures/today` returned `200` (`lectures: 0` on Sunday `2026-12-13`, expected non-teaching day behavior).
  - `admin@demo.test` login → `403` (non-API role denied as designed); `hod@demo.test` (holds both `hod` + `faculty`) → `200` with faculty abilities only (`ApiAuthTest` confirms `hod`-only receives `403`).
- **Gujarati Localization (`POST /locale`):** Authenticated `student@demo.test` switched `en` → `gu`, then rendered `/student/dashboard` showing `<html lang="gu">` and translated Gujarati UI strings (`હાજરી`).
- **Health Telemetry (`SystemHealthService`):** After scheduler heartbeat check, reported `db_ok: true`, `scheduler_stale: false`, `pending: 0`, `failed: 0`, `debug_warning: false`.

---

## 4. Performance, Input Validation, PDF & Docker Checklist

- **500+ Student Performance ([docs/PERFORMANCE.md](PERFORMANCE.md)):** Tested on `520` students and `74,880` attendance records in `PerformanceDataSeeder` + `PerformanceAuditTest` (`O(1)` query counts verified between 12 and 100 students; covering composite indexes added in Phase 7C).
- **Form Validation & Malicious Input ([docs/SECURITY.md](SECURITY.md)):** Checked all `6` raw `{!! !!}` Blade sites (`SafeMarkdown` strips raw HTML/unsafe links), scanned all raw SQL queries for parameter safety, enforced `Model::preventLazyLoading()` outside production, added `#[Locked]` and policy checks across Livewire components (`SecurityHardeningTest`).
- **PDFs & QR Verification:** DomPDF rendering and signed/HMAC verification routes (`/receipts/{receipt}/verify`, `/verify/result/{token}`, `/verify/certificate/{token}`, `/verify/hall-ticket/{token}`, `students/{id}/id-card`, `exams/hall-tickets/{id}/download`, `certificates/{id}/download`) covered cleanly by automated feature tests (`FeeCollectionTest`, `MarksAndResultsTest`, `RevaluationCertificateReportTest`, `StudentManagementTest`). Per [docs/DECISIONS.md](DECISIONS.md), generated PDFs remain in English because DomPDF bundles Latin-only `DejaVuSans`.
- **Docker & Environment Verification:** `.env` audit (`ConfigEnvSyncTest`) verified every `env()` reference across `config/*.php` exists in `.env.example` with zero bare `env()` calls in `app/`, `routes/`, or `database/`. Docker Compose files (`docker-compose.yml`, `docker/*`) match CI PHP `8.4`, extensions, MySQL `8.0`, Node `22`, and `.env.example`; runtime execution via `docker compose up` was not performed because Docker CLI/Engine is not installed on the local Windows host.
- **Screenshots:** `docs/USER_MANUAL.md` includes clearly marked screenshot placeholders and a capture checklist awaiting manual browser screenshots if desired prior to archiving.
