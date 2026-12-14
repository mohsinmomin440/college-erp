# College ERP

A full-stack college Enterprise Resource Planning (ERP) platform built with **Laravel 13**, **Livewire 4**, **Tailwind CSS 4**, and **MySQL 8.0**. Designed for multi-role academic administration, finance, examinations, communication, reporting, and mobile-ready REST API access.

---

## Core Capabilities

| Domain | Key Features |
|---|---|
| **Auth, 2FA & RBAC** | Email or `login_id` sign-in, rate-limiting & 15-minute lockout, mandatory TOTP 2FA + recovery codes (`super-admin`, `admin`, `accountant`), 3-password history, single-use 48h signed invites, Spatie Permission matrix with custom roles, and session-backed role switcher. |
| **Academic Setup & Calendar** | Academic years (`is_current` uniqueness guard), departments, courses & semesters, subjects, divisions & capacities, practical batches, bulk student batch assignment (max 1 batch/division + attendance warning), subject allocations, periods, rooms, grade scales, holidays, and dry-run year cloning. |
| **Admissions & Students** | Public `/apply` admission form, document upload & verification, transactional approval creating Student + Parent accounts (`ENRL` sequence, sibling phone deduplication), division capacity reservation, bulk CSV/XLSX import, dry-run/real semester promotion, ID card PDFs, and privacy ZIP export. |
| **Timetable, Attendance & Leave** | Timetable conflict engine (faculty, room, division, batch; multi-batch slots permitted), daily lectures, 60-second QR attendance scan, automatic session lock & audited HOD override, faculty substitutions, pure `AttendanceCalculator`, 7-day-cooldown shortage alerts, and student leave workflow. |
| **Fees & Payments** | Fee heads, structures (with percentage installments and late-fine policies), idempotent invoice generation, counter collection, Razorpay checkout + signature/webhook verification + `FakeGateway`, FIFO fine/principal allocation (`Money` integer paise), concessions, refunds + credit notes, signed QR receipt PDFs, daily fine/reminder jobs, and collection reconciliation. |
| **Exams, Results & Certificates** | Exam setup, 4-rule clash-checked scheduling, defaulter/attendance-blocked hall tickets (+ Admin override), mark sheet workflow (`Draft → Submitted → Returned → Verified → Published`), mark revision audit log, pure integer-hundredths `GradeCalculator` (SGPA/CGPA, ATKT backlogs, supplementary merges), revaluation queue, frozen Bonafide/Attempt/Transfer Certificates, HMAC-SHA256 public QR verification, and daily TC deactivation job. |
| **Notices, LMS & Dashboards** | Targeted notices (all/role/department/course/division, scheduling, pinning, `SafeMarkdown`), notification bell & per-category email preferences, batch-aware assignments (`FileScanner` hook), study material library, unified **15-report Hub** (sync ≤ 2,000 rows, queued > 2,000 rows), `RiskScoreService` at-risk student flags, and **6 role dashboards** with Chart.js (`Admin`, `HOD`, `Faculty`, `Accountant`, `Student`, `Parent`). |
| **API, Hardening, i18n & DevOps** | Sanctum REST API (`/api/v1`) for `student`, `parent`, and `faculty`, CSP/security headers, `DataMask` PII masking, `/system/health` telemetry & failed-job actions, gzipped `mysqldump` backups, bilingual **English (`en`) / Gujarati (`gu`)** UI switcher, and Docker Compose baseline. |

---

## Architecture Summary

- **Thin Controllers & Livewire Components:** Complex writes and state machines live inside dedicated `App\Services\*` and `App\Actions\*` classes wrapped in `DB::transaction()` with pessimistic row locks (`lockForUpdate()`).
- **Zero Floating-Point Finance & Marks:** Monetary values are stored as unsigned integer paise (`App\Support\Money` / `App\Casts\MoneyCast`, formatted in Indian numbering with `₹`). Exam grades and SGPA/CGPA calculations use integer hundredths in `GradeCalculator` with half-up rounding.
- **Authorization & Scoping:** Policies (`AppServiceProvider`), Spatie role/permission middleware, `VisibleTo` Eloquent scopes (`Student::scopeVisibleTo()`, `SubjectAllocation::scopeVisibleTo()`, `AttendanceSession::scopeVisibleTo()`, `Notice::scopeVisibleTo()`), Livewire `#[Locked]` properties, and API ownership checks (`404` outside scope).
- **Performance & Caching:** `Model::preventLazyLoading()` active in non-production, covering composite indexes (Phase 7C), and driver-agnostic versioned caching (`DashboardCache`) invalidated automatically on operational writes.

---

## Local Setup

### Prerequisites
- **PHP 8.4+** (`mbstring`, `intl`, `bcmath`, `pdo_mysql`, `gd`, `zip`, `exif`)
- **Composer 2+**
- **MySQL 8.0** (running databases `college_erp` and `college_erp_test`)
- **Node.js 22+** & npm

### Installation

```bash
composer install
npm install
cp .env.example .env
php artisan key:generate
```

Configure MySQL credentials in `.env` (`DB_DATABASE=college_erp`, `DB_USERNAME=root`, `DB_PASSWORD=...`), then migrate, seed demo data, and build assets:

```bash
php artisan migrate --seed
npm run build
php artisan serve
```

> **Background Workers (Local Dev):** Run `php artisan queue:work` for queued mails, PDFs, and large (>2,000-row) report exports, and `php artisan schedule:work` for periodic jobs and `/system/health` heartbeat updates. Or use `composer dev` to launch server, queue, Pail logs, and Vite together.

---

## Docker Setup

A containerized baseline (`app`, `nginx`, `mysql`, `mailpit`, `queue`, `scheduler`, `node`) is provided in [docker-compose.yml](file:///d:/BCA/SEM-6/ERP/docker-compose.yml) matching `.env.example` defaults (`database` queue, cache, and session drivers).

```bash
cp .env.example .env
docker compose up -d --build
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

- **App URL:** `http://localhost:8080` (configurable via `APP_PORT`)
- **Mailpit UI:** `http://localhost:8025`
- **Vite HMR:** `http://localhost:5173`

> *Note: Docker configurations are structured and reviewed against `.github/workflows/ci.yml` and `.env.example`; runtime verification with `docker compose up` requires a Docker Engine host.*

---

## Demo Logins

Seeded automatically on non-production databases by `php artisan migrate --seed`.
All demo accounts share password: **`Password@123`**

| Role | Email | Login ID | Notes |
|---|---|---|---|
| **Super Admin** | `superadmin@demo.test` | `EMP-DEMO-0001` | Prompts for TOTP 2FA setup on first web login |
| **Admin** | `admin@demo.test` | `EMP-DEMO-0002` | Prompts for TOTP 2FA setup on first web login |
| **Accountant** | `accountant@demo.test` | `EMP-DEMO-0003` | Prompts for TOTP 2FA setup on first web login |
| **HOD (CS Dept)** | `hod@demo.test` | `EMP-DEMO-HOD1` | Holds `hod` + `faculty` roles |
| **Faculty** | `faculty@demo.test` | `EMP-DEMO-0004` | Plus `faculty2@demo.test` … `faculty11@demo.test` across CS/COM/MGT |
| **Student** | `student@demo.test` | `2026BCA0001` | Aarav Shah (`BCA Sem 1 · A`, Batch `A1`) |
| **Parent** | `parent@demo.test` | `9800000001` | Primary guardian linked to `2026BCA0001` |

---

## Quality Checks & Testing

Tests execute against `college_erp_test` via `phpunit.xml`:

```bash
# Code style check (Laravel Pint)
composer lint -- --test

# Static analysis (Larastan level 6 — 0 errors)
composer analyse

# Full Pest suite
php artisan test

# Security advisories & production asset build
composer audit
npm run build
```

> **Safety warning:** Never run `migrate:fresh`, `db:wipe`, or `migrate:refresh` with `--env=testing` (there is no `.env.testing`, so Artisan loads `.env` and wipes `college_erp`).

---

## Backups, Restore & Troubleshooting

- **Automated & Manual Backups:** `php artisan erp:backup` (scheduled daily at `02:00` via `routes/console.php`) executes `MYSQLDUMP_PATH` and stores gzipped dumps under `storage/app/private/backups/*.sql.gz`, keeping the latest `14` files.
- **Restore from Backup:** Extract and import into an empty target MySQL database:
  ```bash
  gzip -dkc storage/app/private/backups/college_erp_YYYYMMDD_HHMMSS.sql.gz | mysql -u root college_erp
  ```
- **Common Issues:**
  - *Scheduler shows stale on `/system/health`:* Run `php artisan schedule:work` (or configure system cron for `schedule:run` every minute).
  - *Queued reports (>2,000 rows) or mail stay pending:* Start `php artisan queue:work` and verify `failed_jobs` on `/system/health`.
  - *Gujarati UI shows stale metrics after switching language:* `DashboardCache` keys already include `app()->getLocale()`, and cache clears cleanly with `php artisan cache:clear`.
  - *Missing Vite manifest error:* Run `npm install && npm run build`.
  - *MySQL backup binary not found:* Set `MYSQLDUMP_PATH` in `.env` (for example `C:\xampp\mysql\bin\mysqldump.exe` on Windows/XAMPP).

---

## Documentation Index

- [docs/ERD.md](file:///d:/BCA/SEM-6/ERP/docs/ERD.md) — Mermaid entity-relationship diagrams across all database modules
- [docs/API.md](file:///d:/BCA/SEM-6/ERP/docs/API.md) — REST API v1 specification (`curl` examples, error envelopes, rate limits)
- [docs/USER_MANUAL.md](file:///d:/BCA/SEM-6/ERP/docs/USER_MANUAL.md) — Role-by-role operational guide across all 7 user roles
- [docs/DEMO_SCRIPT.md](file:///d:/BCA/SEM-6/ERP/docs/DEMO_SCRIPT.md) — 10–15 minute live walkthrough & viva Q&A preparation
- [docs/SECURITY.md](file:///d:/BCA/SEM-6/ERP/docs/SECURITY.md) — Phase 7B security hardening controls & audit report
- [docs/PERFORMANCE.md](file:///d:/BCA/SEM-6/ERP/docs/PERFORMANCE.md) — Phase 7C MySQL benchmark, indexing & caching report
- [docs/QA_REPORT.md](file:///d:/BCA/SEM-6/ERP/docs/QA_REPORT.md) — Phase 7F verification checklist & QA summary
- [docs/DEPLOYMENT.md](file:///d:/BCA/SEM-6/ERP/docs/DEPLOYMENT.md) — Production deployment guide (Oracle Cloud Always Free ARM VPS, Docker + Caddy HTTPS)
- [docs/DECISIONS.md](file:///d:/BCA/SEM-6/ERP/docs/DECISIONS.md) — Architecture and scope decisions log
