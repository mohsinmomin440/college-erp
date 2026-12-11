## 3. Architecture & Reusability Rules

### 3.1 Request lifecycle (strict layering)

```
Route
  → Middleware (auth, verified, must-change-password, role/permission, academic-year context)
    → Controller / Livewire component   (thin: orchestrate only)
      → FormRequest / Livewire Form Object (validation)  → authorize via Policy
        → Service / Action  (business logic, DB transactions)
          → Repository (optional, only for complex queries) → Eloquent Model
            → Events → Listeners / Observers → Jobs (queue) → Notifications
      → Resource / View Model / DTO → Blade view or JSON
```

| Layer | Responsibility | Must NOT |
|---|---|---|
| Controller / Livewire | Receive input, call a Service, return a response | Contain business rules, queries beyond trivial reads |
| FormRequest / Form Object | Validate and normalize input | Perform writes |
| Policy | Who may do what, on which record | Contain business calculations |
| Service | Multi-step business logic, transactions | Touch `request()`, session, or views |
| Action (single-purpose class, `__invoke`/`execute`) | One use case (e.g., `PublishResultAction`) | Be called from Blade |
| Model | Relationships, casts, scopes, small accessors | Large workflows |
| Observer | Side effects of model lifecycle (audit, numbers) | Business decisions |
| Job | Slow work (PDF, mail, bulk import) | Be non-idempotent |

### 3.2 Coding conventions
- `declare(strict_types=1);` in every PHP file.
- Constructor injection; bind interfaces in a Service Provider where swapping is useful (SMS gateway, payment gateway, PDF renderer).
- DTOs (readonly classes) for passing structured data into Services.
- Enums for statuses with helper methods: `label()`, `color()`, `isFinal()`.
- Return typed values; no untyped arrays for domain data.
- Config values (thresholds, grade scale, fine rate) come from `config/erp.php` backed by a `settings` table (editable by Admin), read via `Setting::get('attendance.min_percent')`.

### 3.3 Domain exceptions
Create `App\Exceptions\Domain\*` (e.g., `AttendanceLockedException`, `SlotConflictException`, `PaymentAlreadyCapturedException`, `ResultAlreadyPublishedException`). Services throw them; a central handler converts them into user-friendly messages (HTTP 422/409) for web and API.

### 3.4 Reusability Catalogue (build early, reuse everywhere)

| Reusable piece | Location | Used by |
|---|---|---|
| `HasAuditTrail` trait (activitylog config + `LogsActivity`) | `app/Models/Concerns` | All models |
| `BelongsToAcademicYear` trait + global scope | `app/Models/Concerns` | Attendance, fees, exams, timetable |
| `Searchable` / `Filterable` query scopes | `app/Models/Concerns` | All list screens |
| `VisibleTo` scope contract (`scopeVisibleTo(User $user)`) | Models | Role-based data scoping |
| `Money` value object + `MoneyCast` | `app/Support` / `app/Casts` | Fees, payments, receipts |
| `NumberSequenceService` (row-locked counters: enrollment no, receipt no, certificate no) | `app/Services/Core` | Students, fees, certificates |
| `BaseDataTable` Livewire class (search, sort, filters, pagination, per-page, bulk select, export hook) | `app/Livewire/Base` | Every list page |
| `BaseForm` Livewire form object (validation, save, toast) | `app/Livewire/Base` | Every create/edit page |
| `PdfService` (render Blade view → PDF, stream/download/store, header/footer/QR) | `app/Services/Core` | Receipt, marksheet, certificate, reports |
| `BaseExport` (Excel with styled header, chunked) | `app/Exports` | All reports |
| `BulkImportService` + `BaseImport` (validate rows, collect row errors, dry-run) | `app/Services/Core`, `app/Imports` | Students, faculty, marks, subjects |
| `NotificationDispatcher` (in-app + mail + SMS channel with fallbacks) | `app/Services/Notifications` | Alerts, notices, receipts |
| `SmsGateway` interface (+ `LogSmsGateway`, `Msg91SmsGateway`) | `app/Contracts`, `app/Services/Sms` | Notifications |
| `PaymentGateway` interface (+ `RazorpayGateway`, `FakeGateway` for tests) | `app/Contracts` | Fees |
| `GradeCalculator` (pure class: marks → grade/points) | `app/Services/Exams` | Results |
| `AttendanceCalculator` (pure class) | `app/Services/Attendance` | Attendance, reports, alerts |
| Blade components: `x-ui.button`, `x-ui.card`, `x-ui.modal`, `x-ui.badge`, `x-ui.stat-card`, `x-ui.empty-state`, `x-ui.table`, `x-form.input/select/textarea/date/file`, `x-ui.confirm`, `x-ui.toast`, `x-layout.sidebar` | `resources/views/components` + `app/View/Components` | All screens |
| `Toast` helper (flash → Livewire event → Alpine toast) | `app/Support` | All screens |
| `ApiResponse` helper + API Resources | `app/Http/Resources` | REST API |
| Helper `AcademicContext` (current academic year/semester, switchable by Admin) | `app/Support` | Everywhere |

**Rule:** a Livewire list page should be ~30 lines: extend `BaseDataTable`, define `query()`, `columns()`, `filters()`.

---

