# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

# College ERP (Laravel)
Stack: Laravel 13, PHP 8.4, MySQL 8, Livewire 4, Tailwind 4 (Vite), Pest 5, Larastan level 6. Key packages: spatie/laravel-permission (roles), spatie/laravel-activitylog (audit), dompdf (PDFs), maatwebsite/excel (import/export), razorpay, google2fa.

**Context:** For each phase, read only the files you need: `docs/roadmap/00-protocol.md` + `docs/roadmap/14-phases.md` + `PROGRESS.md` (repo root), then the relevant `docs/roadmap/` sections. Do not read the full root `roadmap.md`. Decisions already taken live in `docs/DECISIONS.md` — check there before re-deciding something.

## Rules
- Build one phase at a time; the next phase starts only when acceptance criteria pass and tests are green.
- Don't invent requirements: take the safest default and record it in `docs/DECISIONS.md`.
- Business logic goes only in Services/Actions, never in controllers, Livewire or Blade.
- Reuse before writing (`docs/roadmap/03-architecture.md` §3.4); refactor duplicate logic.
- Every feature needs Pest tests: happy, validation, authorization, edge cases.
- Multi-table writes go in `DB::transaction()`. Money is integer paise (`Money` cast), never float.
- Enums for every status/type; FormRequests + Policies; use `$request->validated()`.
- No N+1: eager loading + `preventLazyLoading` in non-production (already on in `AppServiceProvider`, so lazy loads throw in tests).
- Before committing: `composer lint`, `composer analyse`, `php artisan test`, all green.
- Conventional Commits (`feat(fees): ...`). No new dependencies without an entry in `DECISIONS.md`.
- Every task must meet the Definition of Done (`docs/roadmap/16-dod.md`); update `PROGRESS.md` after each task.
- Pint enforces `declare(strict_types=1)` and strict comparisons in every PHP file.

## Commands
```bash
composer dev                         # php artisan dev (server, queue, vite)
composer lint                        # Pint (fix); CI runs `composer lint -- --test`
composer analyse                     # Larastan (app, config, database, routes)
php artisan test                     # full Pest suite
php artisan test --filter=SomeTest   # single test/file by name
php artisan test tests/Feature/Fees  # one directory
php artisan test --coverage --min=80 # CI coverage gate
php artisan migrate --seed           # dev DB (college_erp) with demo seeders
npm run build                        # Vite assets
```

## Testing setup
- Tests run against a **separate MySQL database `college_erp_test`** (set in `phpunit.xml`); it must exist locally. Feature tests use `RefreshDatabase`; Unit tests boot the app but must not touch the DB.
- There is no `.env.testing`: `--env=testing` on artisan commands hits the dev DB `college_erp`. Never run `migrate:fresh` with it.
- `tests/Pest.php` holds shared factory-style helpers (e.g. `seedRoles()`, which must be called in `beforeEach` before role tests) — reuse them instead of re-building fixtures.
- Queue is `sync` and mail is `array` in tests. Payments use `FakeGateway` (bind `PaymentGateway`).

## Architecture
- **Routes** are split per area in `routes/web/*.php`, required from `routes/web.php`. All signed-in routes sit in the `portal` middleware group (auth, active, password changed, 2FA — defined in `bootstrap/app.php`). Role-specific areas (`hod.php`, `faculty.php`, `student.php`, `parent.php`, ...) gate with the spatie `role` middleware.
- **Layers:** thin controllers / Livewire components → `app/Actions/<Module>` (single write operations) and `app/Services/<Module>` (domain logic, calculators, report services) → Eloquent models. Domain events in `app/Events` fan out to `app/Listeners` (invoices, receipts, notifications). Scheduled/heavy work is in `app/Jobs`.
- **Authorization:** Policies are registered explicitly with `Gate::policy()` in `AppServiceProvider` (several models share `FeePolicy` / `AcademicPolicy`) — register new ones there. Role names are the `RoleName` enum. Multi-role users have an `ActiveRole` (session) that drives sidebar/dashboard only; permissions still come from all roles. Row-level scoping uses the `VisibleTo` contract.
- **Academic context:** `App\Support\AcademicContext` resolves the current academic year/semester (settings, Admin-switchable via session). Use it rather than querying "current year" ad hoc.
- **Livewire base classes** in `app/Livewire/Base`: list pages extend `BaseDataTable` (define query/columns/filters), forms use `BaseForm`, imports use `BaseImportPage` + `app/Imports/BaseImport`. Feedback goes through the `Toast` helper.
- **Shared infrastructure:** `NumberSequenceService` (row-locked counters for enrollment/receipt/certificate numbers), `PdfService` (Blade → PDF with shared `_header` partial), `NotificationDispatcher`, `Money` + `MoneyCast`, `HasAuditTrail` model trait, `SafeMarkdown` for user-authored content, `FileScanner` contract for uploads.
- **Reports:** each report is a class in `app/Reports/Classes` (extending `AbstractReport`) registered in `ReportRegistry`; the Reports Hub renders them and exports sync or queued (`ExportReportJob`, >2,000 rows).
- **Exams/grades** use pure integer-hundredths arithmetic (`GradeCalculator`); attendance math is in the pure `AttendanceCalculator`. Signed QR verification (HMAC) is used on receipts, hall tickets, marksheets, certificates.
- Blade UI components: `x-ui.*`, `x-form.*`, `x-layout.*` in `resources/views/components`; a UI kit is visible at `/dev/ui` in local.
