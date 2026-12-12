# Phase 7: API, Hardening, Docs, Polish (build brief)

You are building **Phase 7** of a Laravel College ERP. Phases 0–6 are finished, merged into `main` and green (514 tests).
This brief has every rule you need. Where it is silent, take the **safest** option and record it in `docs/DECISIONS.md`.
**Do not start Phase 8** (Library, Hostel, PWA, Email digest).

---

## 0. Read first (in this order, and only these)

1. `CLAUDE.md` (project rules: binding)
2. `docs/roadmap/00-protocol.md`, `docs/roadmap/14-phases.md`, `PROGRESS.md` (root)
3. `docs/roadmap/03-architecture.md` (layering, domain exceptions, Reusability Catalogue §3.4)
4. `docs/roadmap/07-modules.md` Module 16 (System) and Module 17 (REST API)
5. `docs/roadmap/09-backend.md` (§9.8 API specifics), `docs/roadmap/08-ui-ux.md` (localization line, §8.x mobile)
6. `docs/roadmap/05-roles-permissions.md` §5.4–5.5, `docs/roadmap/10-security.md` (the checklist you must sign off), `docs/roadmap/11-testing.md` (§11.3 mandatory tests, §11.5 manual QA)
7. `docs/roadmap/12-seed-data.md`, `docs/roadmap/13-devops.md`, `docs/roadmap/15-docs-viva.md`, `docs/roadmap/16-dod.md`
8. `docs/DECISIONS.md`: every line that says **Phase 7** or "later phase" belongs to you (Docker files, README rewrite, student batch-assignment UI). Also read every "Not built in Phase N" list.
9. **Existing code you must reuse** (read before writing anything new):
   - Auth: `app/Services/Auth/LoginService.php` (rate limit, lockout, status checks), `TwoFactorService.php`, `SessionService.php` (already deletes Sanctum tokens on deactivation), `app/Models/User.php` (`HasApiTokens` is already on it)
   - Scoping: `app/Contracts/VisibleTo.php`, every `scopeVisibleTo()`, all Policies in `app/Policies`, `AppServiceProvider` (policies are registered there)
   - Data the API returns: `AttendanceService`, `AttendanceCalculator`, `AttendanceReportService::forStudent`, `FeeLedgerService`, `ReceiptService`, `ResultReportService` / `Result` model, `TimetableService`, `NoticeAudience` + `Notice::scopeVisibleTo`, `StudentDashboardService`
   - `app/Exceptions/Domain/*`, the exception rendering in `bootstrap/app.php` (it already detects `api/*`)
   - `app/Support/Authorization/PermissionMatrix.php`, `config/navigation.php`, `app/Livewire/Base/*`

### ⚠️ Hard safety rules
- **There is no `.env.testing`.** `--env=testing` hits the **dev** database. **Never** run `migrate:fresh`, `db:wipe` or `migrate:refresh` with `--env=testing`. Tests use `college_erp_test` through `phpunit.xml`; just run `php artisan test`.
- Do not run `migrate:fresh` on the dev DB. Use `php artisan migrate`, then run only the seeders you changed.
- **No new composer or npm packages.** Sanctum is already installed. No L5-Swagger, no Scribe, no spatie/laravel-backup, no translation packages. If you truly need one, stop and record why in DECISIONS instead of installing it.
- Do not edit earlier phases' migrations. Add new migrations only.
- Work on branch **`phase-7-polish`** from `main`. Commit after each sub-phase with Conventional Commits. **Do not push, open a PR or merge.**

---

## 1. Project rules (repeated because they are checked)

- `declare(strict_types=1);` everywhere. **Business logic only in Services/Actions.** API controllers only validate (FormRequest), authorize (Policy), call a service and return a Resource. **An API controller must not contain a query that a web page already has in a service: call that service.**
- FormRequests for validation; Policies for every authorization; `$request->validated()` only.
- Multi-table writes inside `DB::transaction()`; `lockForUpdate()` where two users can race.
- Backed Enums for every status/type. No magic strings.
- No N+1 (`preventLazyLoading` is on and throws in tests). API Resources must only touch relations the controller eager-loaded (use `whenLoaded`).
- Money is integer paise. **In the API, send money as integer paise plus a formatted string** (`{"amount_paise": 150000, "amount": "₹1,500.00"}`). Never a float. Percentages: `null` when the denominator is 0.
- Never output user text with `{!! !!}`.

### Lessons from the Phase 5 and Phase 6 reviews (avoid these)
- Phase 5: bugs appeared only when data was in a **later state** (promoted, dropped, revalued students).
- Phase 6: the risk score counted pending assignments from **all** academic years instead of the year being evaluated.
- So: for every list or number this phase returns (API endpoints, performance rewrites, seed data), write down **which statuses and which academic year** are included, and test at least one non-active student and one record from another year. **A performance rewrite must return exactly the same numbers as before**: keep or add a test that compares old vs new output.

---

## 2. Sub-phases and order

| Sub-phase | Scope | Commit |
|---|---|---|
| **7A** | REST API v1 (Sanctum) + `docs/API.md` | `feat(api): phase 7A — REST API v1 with Sanctum` |
| **7B** | Security hardening + checklist sign-off, health page, student data export, backups | `feat(security): phase 7B — hardening, health page, data export` |
| **7C** | Performance pass (indexes, N+1 audit, 500+ students) | `perf: phase 7C — indexes, eager loading, caching` |
| **7D** | Gujarati localization | `feat(i18n): phase 7D — Gujarati localization` |
| **7E** | Seed data finalization, student batch-assignment UI, Docker | `feat(devops): phase 7E — demo data, batch assignment, docker` |
| **7F** | Docs: README, ERD, user manual, demo script, QA report | `docs: phase 7F — README, ERD, user manual, demo script` |

Run `composer lint`, `composer analyse` and `php artisan test` **green before every commit**.

---

## 3. Sub-phase 7A: REST API v1

### 3.1 Plumbing
- All routes in `routes/api.php` under prefix **`/api/v1`**, names `api.v1.*`. Remove the default `/api/user` route.
- Middleware on every `/api/*` route: a small `ForceJsonResponse` middleware (sets `Accept: application/json`), `throttle:api` (**60/min per user, or per IP when signed out**, defined with `RateLimiter::for('api', ...)`). Login gets a stricter limiter (reuse `LoginService`'s limits; don't write a second one).
- Authenticated routes: `auth:sanctum`, plus the same account checks as the web `portal` group: user `active`, `must_change_password` false (return 403 with message `Change your password on the website first.`). Reuse the existing middleware classes if they work for JSON; otherwise make them return JSON for `api/*`. Do not duplicate their logic.
- **Envelope** (one helper, `App\Http\Responses\ApiResponse` or `App\Support\ApiResponse`; it is in the §3.4 catalogue):
  - Success: `{"success": true, "data": ..., "message": null, "meta": {...}?}`
  - Paginated: `meta` = `{current_page, per_page, total, last_page}` and `links` = `{next, prev}`. `per_page` default 20, max 100.
  - Error: `{"success": false, "data": null, "message": "...", "errors": {field: [..]}?}`
- **Error mapping** for `api/*` (in `bootstrap/app.php`, one place): validation → 422 with `errors`; unauthenticated → 401; authorization → 403; model not found **and** records outside the user's scope → **404** (do not reveal that the record exists; record this decision); `DomainException` subclasses → 422 (or 409 where the domain says conflict); throttle → 429 with `Retry-After`; anything else → 500 with a generic message. Keep Laravel's debug output locally, but test that with `APP_DEBUG=false` the 500 response has only the generic message and no stack trace.
- **API Resources** in `app/Http/Resources/V1/` for every model returned. Dates in ISO 8601 with the `Asia/Kolkata` offset. Enums as `{"value": "...", "label": "..."}`.

### 3.2 Auth endpoints
- `POST /api/v1/auth/login` with `login` (login_id or email), `password`, `device_name` (≤ 100), optional `otp` (TOTP or recovery code).
  - Must go through `LoginService` (same rate limit, lockout, status checks, generic error message for unknown/inactive/invited users) and `TwoFactorService` (same replay guard). Do not re-implement them.
  - **Only Student, Parent and Faculty** may get API tokens (the API scope in Module 17). Admin, Super Admin, Accountant and HOD-only users get 403 `API access is not available for this role.` A user who is both HOD and Faculty gets the faculty abilities only. Record this.
  - If the user has 2FA enabled and no/invalid `otp` → 422 with `errors.otp`.
  - Token **abilities** from the roles: student → `student:read`; parent → `parent:read`; faculty → `faculty:read`, `faculty:attendance`. A user with several roles gets the union.
  - Token expiry: set `sanctum.expiration` to **30 days** (`config/sanctum.php`, env `SANCTUM_TOKEN_EXPIRATION`). Keep at most **5 tokens per user** (delete the oldest on login). Record both.
  - Login is written to the `auth` activity log, like web login.
  - Response: `{token, token_type: "Bearer", expires_at, abilities, user}`.
- `POST /api/v1/auth/logout`: deletes the **current** token only.
- `GET /api/v1/me`: user (id, name, email, login_id, roles, active role not needed), and for parents the list of children (id, name, enrollment no, course, semester, division). For students their own student summary.

### 3.3 Student and parent endpoints
One set of endpoints. Students use them for themselves; parents pass the child. Routes:

- `GET /api/v1/students/{student}/attendance` → overall % and per-subject `{subject, held, attended, percent, band}` for the **current academic year/semester**, optional `?academic_year_id=` (only years the student was enrolled in). Reuse `AttendanceReportService::forStudent` / `AttendanceCalculator`.
- `GET /api/v1/students/{student}/fees` → invoices with installments (due date, principal, fine, paid, outstanding, status) and totals. Reuse `FeeLedgerService` (it recalculates today's fine first, same as the web ledger).
- `GET /api/v1/students/{student}/receipts` (paginated) and `GET /api/v1/receipts/{receipt}` (data + the signed verify URL; the PDF stays on the web).
- `GET /api/v1/students/{student}/results` → **published and not withheld** results only (paginated), with SGPA, CGPA, status. `GET /api/v1/results/{result}` → subjects with marks and grades. An unpublished or withheld result is a **404** for students and parents.
- `GET /api/v1/students/{student}/timetable` → the week grid for the student's current division (and batch). Reuse `TimetableService`.
- `GET /api/v1/notices` (paginated, `Notice::scopeVisibleTo`, pinned first) and `GET /api/v1/notices/{notice}` (marks it read through the same service as the web page).
- Authorization for `{student}`: ability `student:read` and the student is the user's own record, **or** ability `parent:read` and the student is one of the user's children. Everything else (another student, a child of another family, a faculty token) → **404**. Use the existing `StudentPolicy` / `Student::scopeVisibleTo`; do not write a new ownership rule.
- Students with status `dropped` or `tc_issued`: decide whether they can still read their own results/fees (safest: yes, read-only, since a TC'd student may need marksheets), record it, and test it.

### 3.4 Faculty endpoints (`faculty:attendance`)
- `GET /api/v1/faculty/lectures/today` → today's lectures from `AttendanceService` (the same "lectures of the day" the web page shows, including substitutions), with the session id when one exists and its state (not started / draft / submitted / locked).
- `POST /api/v1/faculty/lectures/open` with the lecture identifiers → opens (or returns the existing) session. Idempotent: two calls give one session.
- `GET /api/v1/attendance-sessions/{session}` → roster with current statuses (batch-aware, the same roster as the web).
- `PUT /api/v1/attendance-sessions/{session}/records` with `records: [{student_id, status}]` → saves (draft). Every `student_id` must be on the roster (422 otherwise). Status values from `AttendanceStatus`.
- `POST /api/v1/attendance-sessions/{session}/submit`.
- All of these go through `AttendanceService` and `AttendanceSessionPolicy`: the edit window, lock, and "Faculty A cannot touch Faculty B's session" rules must behave **exactly** like the web. A locked session → 422 (domain exception message). QR attendance and overrides stay web-only; record it.

### 3.5 Docs
`docs/API.md`: base URL, auth flow (login → Bearer token → logout), abilities table, envelope and error format with examples, rate limits, pagination, and **every endpoint** with method, path, ability, parameters, a sample response and the error codes it can return, plus one `curl` example per section. Markdown only (no OpenAPI generator package). Keep it in sync with the tests: every endpoint in the doc has a test, and every route in `php artisan route:list --path=api` is in the doc.

### 3.6 Tests 7A (`tests/Feature/Api/...`)
- Login: success per role with the right abilities; wrong password (generic message); lockout after the configured failures (same as web); inactive/invited user; Admin/Accountant/HOD-only → 403; 2FA user without otp → 422, with otp → token; replayed otp rejected; 6th login deletes the oldest token; `must_change_password` user gets 403 on `/me`.
- Logout deletes only the current token. A **deactivated** user's token stops working immediately (mandatory test 13). An expired token → 401.
- Envelope shape on success, paginated, 401, 403, 404, 422, 429 (hit the limiter).
- **IDOR matrix:** student A → student B's attendance/fees/results/receipt → 404; parent → other family's child → 404; parent → own child → 200; faculty token → student endpoints → 403/404; student token → faculty endpoints → 403. Faculty A → Faculty B's session → 404/403 (mandatory test 1).
- Results: unpublished and withheld results never appear and are 404 by id.
- Attendance via API: open twice → one session; save then save again → updates, no duplicates (mandatory test 2); student not on roster → 422; locked session → 422; after the edit window → same behaviour as the web.
- Numbers equal the web: the attendance % and fee outstanding from the API equal what the existing service returns for the same student (compare to the service, not to a hard-coded number).
- Money fields are integers; no float anywhere in the JSON (assert types).
- Query count is bounded for the list endpoints (notices, receipts, results).

---

## 4. Sub-phase 7B: Security hardening and system

### 4.1 Security checklist sign-off (`docs/roadmap/10-security.md`)
Go through **every** item. For each one either fix it or prove it, and write the evidence in a new file **`docs/SECURITY.md`**: item → status (✅/⚠️ with reason) → how it is enforced (file/class) → which test proves it. Then tick the boxes in `10-security.md` only for items that are really done. Specific work:
- **Security headers** middleware on web routes: `X-Frame-Options: DENY` (or CSP `frame-ancestors 'none'`), `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` (camera allowed only for self, for the QR scanner), and a **`Content-Security-Policy-Report-Only`** header that allows what Vite, Livewire, Alpine and Chart.js need. HSTS only when the request is HTTPS and `app.env === production`. Test the headers are present.
- `URL::forceScheme('https')` in production only. Session config: `secure` from env (true in production), `http_only` true, `same_site` lax. Record in `.env.example`.
- **Mass assignment sweep:** no model has `$guarded = []`; every model has an explicit `$fillable`. Add an architecture test (Pest `arch()`) that fails if one appears.
- **Livewire sweep:** list every public method on every Livewire component that writes data and confirm it calls `$this->authorize()` (or a policy) and that id properties are `#[Locked]`. Put the list in `SECURITY.md`. Fix any gaps and add a test per gap fixed.
- **Raw output sweep:** grep for `{!!` in `resources/views` and list each use with why it is safe. Grep for `DB::raw`, `whereRaw`, `selectRaw`, `orderByRaw` and confirm none concatenates user input (bindings only).
- **Personal data masking:** in list pages (not profile/detail pages), mask phone and email for roles that don't need them (e.g. faculty seeing student lists): `98******21`, `ra***@gmail.com`. One helper in `App\Support` (with unit tests), used in the list views. Admin, HOD and Accountant see full values. Record who sees what.
- Add Pest **arch tests**: no `dd`/`dump`/`ray` in `app`; controllers don't use `DB::`; `App\Services` and `App\Actions` don't depend on `Livewire` or `Illuminate\Http\Request`; all classes in `app` use strict types.

### 4.2 Module 16 system items
- **Health page** `/system/health` (Super Admin, `settings.manage`): DB connection OK, queue backlog (jobs table count + oldest job age), failed jobs count (link to a simple list with retry/forget, authorized), **last scheduler run** (write a timestamp to cache from a scheduled `everyMinute` heartbeat and show "stale" if > 5 min), disk usage of the private disk, mail driver, app version (git hash if available), `APP_DEBUG` warning in production. Logic in a `SystemHealthService`.
- **Backups:** an artisan command `erp:backup` that runs `mysqldump` (path from config/env, skip with a clear error if not installed) into `storage/app/private/backups/{date}.sql.gz`, keeps the last 14, and is scheduled daily at 02:00. Document restore steps in README. No new package. Test it with a faked process (`Process::fake()`).
- **Student data export (privacy):** Admin action on the student profile → a ZIP/JSON (or Excel) with the student's profile, guardians, enrollments, attendance summary, fees, results, and their uploaded documents list. Audit-logged. Queued if large, reusing the Phase 6 export pattern. Policy-protected (Admin only). Deleting student data is **not** built (records are legal history); document the request process in `docs/SECURITY.md`.
- **Maintenance mode:** document `php artisan down --secret=...` in README; nothing to build.

### 4.3 Tests 7B
Headers present (and HSTS absent on http/local). Arch tests pass. Masking helper unit tests (short phone, no email, unicode name). Masking applied for faculty, not for admin, on one list page. Health page: 403 for non-super-admin; shows stale scheduler; failed job retry is authorized. Backup command with `Process::fake()`: writes the file, prunes the 15th oldest, fails cleanly without mysqldump. Data export: only Admin; contains only that student's data (seed two students, assert the other one's name is absent); audit entry written.

---

## 5. Sub-phase 7C: Performance pass

- Seed a **performance dataset** in tests (a helper or a `PerformanceDataSeeder`, non-production): **500+ students**, 6 weeks of attendance, invoices and one published result.
- For the heaviest pages and services (students list, attendance division sheet, shortage report, fee defaulters, rank list, at-risk report, each dashboard, the API list endpoints), write a test that **asserts the query count stays bounded** (does not grow with the number of rows: same count for 10 and 100 students) and record the numbers in `docs/PERFORMANCE.md` (page → queries before → after → time on the 500-student set).
- **Indexes:** run `EXPLAIN` on the queries behind those pages. Add composite indexes only where a query does a full scan on a large table (attendance_records, attendance_sessions, student_enrollments, fee_installments, payments, marks, notices, activity_log). One new migration per table at most. Write each index and the query it serves in `PERFORMANCE.md`.
- **Caching:** only for data that is the same for many users (settings, permission lists, navigation, dashboard aggregates — some already exist). Every new cache key must be cleared by the service that changes the data, or have a short TTL that is recorded. Do not cache per-student data.
- **Golden rule:** a rewritten query must give **exactly the same result** as before. Before changing a service method, add a test that pins its current output on seeded data, then refactor.

---

## 6. Sub-phase 7D: Gujarati localization (`docs/roadmap/08-ui-ux.md`)

- Use **JSON translation files with the English text as the key**: `lang/en.json` (may be empty) and `lang/gu.json`. Publish Laravel's `lang/en/*.php` and add `lang/gu/validation.php`, `auth.php`, `passwords.php`, `pagination.php` in Gujarati. Untranslated strings fall back to English, so nothing breaks.
- Wrap **every** user-facing string in Blade views, Livewire components (toasts, flash messages, confirmations), Notifications (mail subject/lines), enum `label()` methods, navigation (`config/navigation.php` labels), and domain exception messages in `__()` / `@lang`. Do **not** translate log channel names, permission names, enum values stored in the DB, or API error `errors` keys.
- **Translate to Gujarati (complete):** layouts, sidebar/navigation, auth pages, account pages, all six dashboards, notices, enum labels, validation messages, the student/parent pages (attendance, fees, results, timetable, assignments). Admin-only screens may stay partly English in `gu.json`; list which ones in DECISIONS.
- **Language switcher** in the profile menu: stores `users.locale` (new nullable column, `en`/`gu`, validated against a config list) and the session for guests; a `SetLocale` middleware applies it. Default `en`.
- Dates and numbers: use Carbon's `translatedFormat` with the locale for dates shown to users. **Money stays in Indian format with ₹ and Western digits** in both languages (receipts and PDFs are legal documents): record it. PDFs (receipts, marksheets, certificates, hall tickets) **stay English** unless the Gujarati font renders correctly in dompdf; test it, and if it doesn't, record it and keep them English.
- Mail notifications use the recipient's `locale` (`HasLocalePreference` on `User`).
- The API stays English (messages) in this phase; record it.
- **Tests:** switching to `gu` shows Gujarati on the dashboard and the sidebar; a validation error is in Gujarati; an invalid locale is rejected; a notification mail to a `gu` user has a Gujarati subject; a test that **every key used in `__()` across `resources/views` exists in `lang/gu.json`** for the folders listed as "complete" above (a simple scanner in the test).

---

## 7. Sub-phase 7E: Seed data, batch assignment, Docker

- **Seed data finalization** (`docs/roadmap/12-seed-data.md`): `php artisan migrate:fresh --seed` on a **new, empty** database must give the demo described there: 1 academic year, 3 departments, 5 courses, ~40 subjects, 4 divisions, 12 faculty, 1 accountant, 1 admin, **~240 students** with guardians, timetable, 6 weeks of attendance with variance (some below 75%), fee invoices paid/partial/overdue, one exam with marks, one published result, notices and assignments.
  - Extend the existing demo seeders; don't replace them. They must stay **idempotent** and **non-production only**.
  - Set `APP_FAKER_LOCALE=en_IN` in `.env.example` and use Indian names/phones.
  - Keep the existing demo logins working (`superadmin@`, `admin@`, `accountant@`, `hod@`, `faculty@`, `student@`, `parent@demo.test`, `Password@123`).
  - Test: running `DatabaseSeeder` twice gives the same row counts. Do **not** run `migrate:fresh` on the dev DB yourself; create a separate scratch database for checking it, or rely on the test.
- **Student batch-assignment UI** (DECISIONS Phase 3 polish item): on a division page, assign students to the division's batches (bulk select, `student_batches`), scoped by `DivisionPolicy`/`AcademicPolicy` (Admin and HOD of the department). One student is in at most one batch per division. Changing a batch after attendance exists for a batch lecture is allowed but shows a warning; record the rule. Logic in a service, with tests (happy, other department 403, duplicate batch rejected).
- **Docker** (`docs/roadmap/13-devops.md` §13.2, DECISIONS says Phase 7): `docker-compose.yml` + `docker/` with services `app` (php-fpm **8.4** with the extensions CI uses), `nginx`, `mysql:8`, `mailpit`, `queue`, `scheduler`, `node`. Redis is **optional** (the app uses the database drivers; record it). It must work with `.env.example` values for Docker. Do not change the local non-Docker setup. Document both in README.
- `.env.example` must list every env variable the app reads (§13.3). Add a test or a script that compares `env(...)` calls in `config/` to `.env.example`.

---

## 8. Sub-phase 7F: Documentation and demo

Deliverables (`docs/roadmap/15-docs-viva.md`):
- **`README.md`** (replace the Laravel default): what the project is, features per role, tech stack, architecture summary (layers, scoping, money, events/jobs), **local setup** (no Docker) and **Docker setup**, queue worker + scheduler, demo logins, running tests/lint/analyse, backups/restore, troubleshooting. Goal: **a fresh install works from README in under 10 minutes**. Follow your own README on a clean clone and fix whatever is missing.
- **`docs/ERD.md`**: Mermaid ER diagram(s), split by module (core/auth, academic, students, attendance, fees, exams, communication), generated from the real migrations, with key columns, unique constraints and FKs.
- **`docs/USER_MANUAL.md`**: one section per role (Super Admin, Admin, HOD, Faculty, Accountant, Student, Parent) with the main journeys step by step. Screenshots in `docs/screenshots/` (PNG, from the seeded demo). If you cannot take screenshots, leave a clearly marked placeholder list of which screenshot goes where; record it.
- **`docs/DEMO_SCRIPT.md`**: a 10–15 minute demo in order (admission → approval → fees payment → attendance → exam → result → marksheet verify by QR → dashboards → API call), with the exact demo login for each step, plus the viva questions from §15 with short answers that point to the actual classes.
- **`docs/QA_REPORT.md`**: the §11.5 manual QA run: each role's journey, mobile width, 500+ students, empty/huge/malicious input on each form, every PDF opens and QR verifies, emails in Mailpit, queue worker running. Mark each line pass/fail with notes. **Fix the fails** that are bugs; list the rest.
- Test report: coverage summary (if no local coverage driver, say CI measures it and paste the CI command).

---

## 9. Finish checklist (in order)

1. `composer lint` → `composer analyse` (Larastan level 6, **0 errors**, no new `@phpstan-ignore`, no baseline) → `php artisan test`: **all green**. `npm run build` must succeed. Coverage ≥ 80% (CI command `php artisan test --coverage --min=80`).
2. Manual run: login on the API with the demo student, parent and faculty via `curl` (paste the commands in the summary); switch the site to Gujarati and walk the student dashboard; open `/system/health`.
3. `docs/roadmap/10-security.md` and §11.5 fully ticked **only where true**, with evidence in `SECURITY.md` / `QA_REPORT.md`.
4. Update `PROGRESS.md`: tick Phase 7 + 7A–7F, rewrite "Current phase", add "Phase 7 — what exists" (Tables, Logic, Access, API, UI, Docs; same format as Phase 6) and a Log line with the test count.
5. `docs/DECISIONS.md`: a `## Phase 7 — API, Hardening, Docs, Polish` section with **every** decision this brief marks "record it" plus your own, and a "Not built in Phase 7" list.
6. Commit per sub-phase on `phase-7-polish`. Do not push.

## 10. Hand-off summary (fill in and paste back to the reviewer)

```
PHASE 7 SUMMARY
Branch / commits: <branch> — <hash + message per commit>
Checks: lint <ok/fail> | Larastan <n errors> | Pest <n tests / n assertions, n failed> | npm run build <ok/fail> | coverage <n% or "CI only">
Migrations added: <file names + what each adds (columns / indexes)>
API: <every route: method path → ability → controller → service it calls>
API auth decisions: <roles allowed, abilities, expiry, max tokens, 2FA handling, 404-vs-403 rule>
Who-is-included rules: <for every API list: which student statuses and which academic year>
Security: <each 10-security.md item → done/partial + evidence file>; Livewire methods fixed: <list>; {!! !!} uses: <list>
Performance: <page → queries before/after>; indexes added: <table(columns) → query>
Localization: <files translated fully / partly>; PDFs: <English or Gujarati + why>
System: <health page checks>, backup command, data export
Seed data: <row counts after migrate:fresh --seed>; idempotent: <yes/no>
Docker: <services, tested? how>
Docs written: <files>
Dependencies added: <none, or package + DECISIONS entry>
Tests added: <files, and what each proves; list the IDOR matrix cases>
Decisions recorded: <bullet list>
Deviations from this brief and why: <list, or "none">
Not built / known gaps: <list>
Files changed outside Phase 7 (existing files touched): <list + why>
```
