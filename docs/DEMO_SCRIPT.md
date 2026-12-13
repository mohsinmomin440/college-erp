# College ERP — Demo Walkthrough Script & Viva Preparation

A 10–15 minute end-to-end showcase using the seeded demo dataset (`php artisan migrate:fresh --seed`), followed by answers to core architectural viva questions ([docs/roadmap/15-docs-viva.md](roadmap/15-docs-viva.md)).

---

## Demo Prerequisites & Seeded Credentials

Ensure MySQL is running (`college_erp`), assets are built (`npm run build`), and `php artisan serve` (plus `php artisan queue:work` if testing queued mail/exports) is active. All accounts below share password **`Password@123`**:

- **Public Portal:** `http://localhost:8000/apply`
- **Admin:** `admin@demo.test` (sets up TOTP 2FA on first login)
- **Super Admin:** `superadmin@demo.test` (sets up TOTP 2FA on first login)
- **Accountant:** `accountant@demo.test` (sets up TOTP 2FA on first login)
- **HOD (CS Dept):** `hod@demo.test`
- **Faculty:** `faculty@demo.test`
- **Student:** `student@demo.test` (`2026BCA0001`, Aarav Shah)
- **Parent:** `parent@demo.test` (`9800000001`, Aarav's primary guardian)

---

## Part 1: 10–15 Minute Live Walkthrough

### Minute 0–2 · Public Admission & Admin Approval
1. Open `/apply` (logged out) and point out public admission intake with document upload (`APP-2026-0001..0003` are already pre-seeded for fast review).
2. Log in as **Admin** (`admin@demo.test`), complete the quick TOTP 2FA enrollment screen (showing QR + 8 recovery codes), then open `/admissions`.
3. Open one pending admission, verify its documents, and approve it into `BCA Sem 1 · A`:
   - Highlight `StudentProvisioningService` creating the `ENRL` sequence number, student `User`, parent `User` (deduplicated by guardian phone), seat reservation, and initial invoice in one DB transaction.

### Minute 2–4 · Academic Setup & Practical Batch Assignment (7E)
1. Open `/academic/divisions`, click **Assign batches** on `BCA Sem 1 · A` (`/academic/divisions/{division}/batches`).
2. Select a student already in `A1` who has recorded practical attendance, move them to `A2`, and highlight:
   - The invariant: max 1 batch per division (`BatchAssignmentService`).
   - The amber warning notice: batch-lecture attendance already exists, and past records remain intact under original sessions.

### Minute 4–6 · Faculty Attendance & 60s QR Scan + HOD Override
1. Log in as **Faculty** (`faculty@demo.test`) → `/attendance`.
2. Open one of today's lectures, mark students Present/Absent/Late, launch the rotating 60-second **QR attendance** code, and submit.
3. Log in as **HOD** (`hod@demo.test`) → open `/attendance/sessions`, demonstrate an audited post-lock override (or substitution at `/attendance/substitutions`) and verify a faculty mark sheet at `/marks/verify`.

### Minute 6–8 · Accountant Ledger, Fines, Receipts & QR Verify
1. Log in as **Accountant** (`accountant@demo.test`) → `/fees/reports` and `/fees/students/{id}` (choose one of the overdue demo students to show automatic late fines + partial/paid installments).
2. Record a counter payment (mention `reference_no` idempotency key + integer paise `Money`), download the A5 Receipt PDF, and copy/open `/receipts/{id}/verify` in a private tab to show HMAC/signed verification with masked PII.

### Minute 8–10 · Student & Parent Experience + Bilingual Gujarati (7D)
1. Log in as **Student** (`student@demo.test`) → `/student/dashboard`.
2. Switch language from **English** to **ગુજરાતી** in the top-right user menu (`POST /locale`) and reload/navigate across `/attendance/me`, `/fees`, `/results/me` (show SGPA `CgpaSnapshot`, marksheet PDF, and `/verify/result/{token}` HMAC QR verification). Switch back to English if desired.
3. Briefly check **Parent** (`parent@demo.test`) → `/parent/dashboard` confirming linked-child visibility only.

### Minute 10–12 · Analytics, Reports Hub & Operations (6D, 7B, 7C)
1. As **Super Admin** (`superadmin@demo.test`), open:
   - `/reports` (15 unified reports) and `/reports/at-risk` (`RiskScoreService` composite weights `+40/+30/+20/+10`).
   - `/system/health` (DB, queue pending/failed jobs, scheduler heartbeat, backup disk usage).
   - `/audit` (Activitylog diff viewer showing old vs new attribute changes).

### Minute 12–14 · Live REST API v1 Smoke Check (7A)
Run from terminal against `http://localhost:8000`:

```bash
# 1. Login as Demo Student → copy bearer token
curl -s -X POST http://localhost:8000/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"login":"student@demo.test","password":"Password@123","device_name":"demo"}'

# 2. Fetch attendance & fees (replace TOKEN)
curl -s http://localhost:8000/api/v1/students/1/attendance -H "Authorization: Bearer TOKEN"
curl -s http://localhost:8000/api/v1/students/1/fees -H "Authorization: Bearer TOKEN"

# 3. Show Admin login is blocked from API (HTTP 403)
curl -i -s -X POST http://localhost:8000/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"login":"admin@demo.test","password":"Password@123","device_name":"demo"}'
```

---

## Part 2: Viva Questions & Concrete Code Answers (§15)

### 1. Why use a Service/Action layer instead of putting logic in controllers or Livewire components?
- **Answer:** Keeps HTTP and Livewire components focused strictly on authorization, input validation, and UI/response mapping, while encapsulating multi-table invariants in reusable, transaction-safe domain classes (`StudentProvisioningService`, `ApproveAdmissionAction`, `RecordPaymentAction`, `BatchAssignmentService`, `MarksService`, `ComputeResultsAction`). Web UI, REST API v1 controllers, console commands, and queued jobs all invoke the exact same service methods and business rules without duplicating logic.

### 2. How do you prevent two users from creating a conflicting timetable slot or paying an invoice twice?
- **Answer:** Every critical concurrency boundary combines three layers:
  1. **Database unique constraints & generated columns:** `timetable_faculty_slot_unique`, `timetable_room_slot_unique`, `payments.reference_no` (unique idempotency key), `webhook_events(provider, event_id)`, `student_fees(student_id, academic_year_id, fee_structure_id)`, and stored keys like `attendance_sessions.batch_key` and `academic_years.current_marker`.
  2. **Pessimistic locking inside `DB::transaction()`:** `RecordPaymentAction` acquires `FeeLedgerService::lock()` (`lockForUpdate()`), `NumberSequenceService::next()` locks counter rows (`SELECT ... FOR UPDATE`), and `DivisionSeatService::reserve()` locks division capacity rows.
  3. **Conflict & optimistic checks:** `TimetableService` checks faculty, room, division, and batch overlaps; `MarksService::saveRow()` checks optimistic `updated_at`.

### 3. Why store money as integer paise (`bigint unsigned`) and marks as integer hundredths?
- **Answer:** IEEE-754 binary floats (`float`/`double`) cannot represent base-10 fractions like `0.10` or split percentages accurately, leading to off-by-one-paisa ledger mismatches (`0.1 + 0.2 !== 0.3`). All money columns store exact integer paise (`gross_paise`, `amount_paise`) wrapped in `App\Support\Money` / `App\Casts\MoneyCast`, with deterministic remainder distribution in `FeeMath::split()` / `FeeMath::allocate()`. Similarly, `GradeCalculator` computes marks, SGPA, and CGPA in integer hundredths (`× 100`) and evaluates pass/grade thresholds on exact un-rounded scores (`total×100×100 ≥ min_percent×100 × max_total`).

### 4. How is a student's data protected from other students, parents, or cross-department faculty?
- **Answer:** Four defense-in-depth layers:
  1. **Route middleware:** `portal` (`auth`, `AuthenticateSession`, `active`, `password.changed`, `2fa`) plus Spatie `role`/`permission` gates and Sanctum `ability` middleware on `/api/v1`.
  2. **Policies:** Every model is mapped to its Policy in `AppServiceProvider::boot()` (e.g., `StudentPolicy`, `FeePolicy`, `AcademicPolicy`, `AttendanceSessionPolicy`, `ResultPolicy`).
  3. **`VisibleTo` Eloquent scopes:** `Student::scopeVisibleTo()`, `SubjectAllocation::scopeVisibleTo()`, `AttendanceSession::scopeVisibleTo()`, and `Notice::scopeVisibleTo()` restrict queries per caller role (Admin/Accountant all, HOD own department, Faculty allocated divisions, Student self, Parent linked children via `guardian_student`).
  4. **PII Masking & Scoped `404`:** `DataMask` masks mobile/email columns for Faculty/Student/Parent, and REST API endpoints return `404` for out-of-scope IDs (`AuthorizesApiStudent`) so record existence cannot be enumerated.

### 5. How does the Razorpay online payment flow prevent amount tampering and double webhooks?
- **Answer:** `OnlinePaymentService::initiate()` ignores client totals, locks the `StudentFee` row inside a transaction, recalculates accrued fines via `FeeLedgerService`, computes the payable due server-side, and creates a Razorpay order pinned to that exact paise amount behind `PaymentGateway` (`RazorpayGateway` / `FakeGateway`). On callback (`confirm`) and server webhook (`webhook`), HMAC-SHA256 signatures (`X-Razorpay-Signature`) are verified against `.env` secrets, webhook delivery events are deduplicated via unique `(provider, event_id)` in `webhook_events`, and settlement checks prevent double allocation (`Payment` `reference_no` / `razorpay_payment_id` unique indexes).

### 6. How are SGPA and CGPA calculated (`GradeCalculator`)?
- **Answer:** Each scheduled subject carries credits $c_i$ and a maximum total. `GradeCalculator` matches the student's exact score against `grade_scales` (cached by `GradeScaleService`) to obtain `grade_point` $g_i$ (`0.00` when absent or failing internal/external/total cutoffs). For a semester:
  $$\text{SGPA} = \frac{\sum (c_i \times g_i)}{\sum c_i}$$
  computed strictly in integer hundredths with half-up rounding to 2 decimals. `CgpaSnapshotService` maintains one row per `(student_id, semester_id)` across published, non-withheld **effective** semester results (when a student passes an ATKT paper in a `Supplementary` exam, `ComputeResultsAction` carries forward passed subjects, updates `attempt_no + 1`, and refreshes CGPA across that semester and all later semesters).

### 7. What runs in the background (Queues & Scheduler) and why?
- **Answer:** Slow, external-I/O, or periodic batch tasks stay off HTTP requests (`routes/console.php`, `QUEUE_CONNECTION=database`):
  - **Every minute:** `system:heartbeat` updates scheduler liveness for `/system/health`.
  - **Every 5 minutes:** `PublishNoticesJob` notifies recipients of newly published notices; `ExpireOnlinePaymentsJob` reconciles abandoned Razorpay checkouts.
  - **Daily (`00:30`–`18:00`):** `RecalculateFinesJob` (`00:30`), `attendance:lock` (`01:00`), `DeactivateTcStudentsJob` (`01:30`), `erp:backup` (`02:00`), `exports:prune` (`03:00`), `SendFeeRemindersJob` (`08:00`), `CheckAttendanceShortageJob` (`18:00`).
  - **On-demand Queued Jobs:** Invitation emails, receipt/result notifications, large report exports (`> 2,000` rows → `ExportReportJob`), and heavy student privacy archives (`> 500` records → `ExportStudentDataJob`).

### 8. How would you scale College ERP for multi-campus or high traffic?
- **Answer:** Config-driven components already separate drivers (`CACHE_STORE`, `QUEUE_CONNECTION`, `SESSION_DRIVER`, `FILESYSTEM_DISK`):
  1. Switch `.env` drivers from `database` to **Redis** (`redis` cache/queue/sessions) and scale stateless `queue` worker replicas (`docker-compose.yml` already isolates `queue` and `scheduler` containers).
  2. Configure MySQL read replicas in `config/database.php` for heavy reporting endpoints while writes stay on primary.
  3. Serve private/large uploads from **S3 / object storage** (`FILESYSTEM_DISK=s3`) instead of local disk, and leverage covering indexes already added in Phase 7C plus per-version `DashboardCache` invalidation.

### 9. How do you audit sensitive financial, academic, and security changes?
- **Answer:** Domain models use `HasAuditTrail` (`spatie/laravel-activitylog`, excluding secret fields like passwords/2FA keys), and critical domain actions write explicit contextual events (`activity('auth')` for logins/logouts/2FA failures, `activity('audit')` for `roles_changed`, `fine_waived`, `batches_assigned`, `privacy_export`, queue retry/forget, and settings diffs). In addition, domain-specific immutable history tables capture full before/after snapshots: `attendance_overrides`, `mark_revisions`, and negative `payment_allocations` reversal entries with `credit_note` receipts.

### 10. What would you build next?
- **Answer:** Multi-college/multi-campus tenant isolation (`college_id` global scoping), the optional Phase 8 modules (`Library` book circulation feeding into TC no-dues checks, `Hostel-lite` fee billing, PWA offline schedule/results shell, and weekly email digests), native mobile apps consuming `/api/v1`, and hardware biometric/RFID attendance webhook adapters feeding directly into `AttendanceService`.
