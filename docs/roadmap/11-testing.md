## 11. Bug-Prevention & Testing Strategy

### 11.1 Root causes of ERP bugs and the guard for each
| Typical bug | Guard |
|---|---|
| Double submission / duplicate rows | DB unique constraints + idempotent actions + disabled buttons + idempotency keys |
| Race conditions (two users, same record) | `DB::transaction` + `lockForUpdate`, optimistic `updated_at` check on edit forms |
| Wrong totals (float rounding) | Integer paise, single `Money` class, single `GradeCalculator`/`AttendanceCalculator` |
| Data leaks between roles | `visibleTo` scopes + Policies + IDOR tests |
| Partial writes | Transactions around every multi-table operation |
| Divide-by-zero / null percentages | Calculators return `null` and UI shows "—" |
| Timezone/date bugs | App timezone `Asia/Kolkata`, store dates as `date`, use `Carbon` immutably (`CarbonImmutable`) |
| N+1 / slow pages | `preventLazyLoading`, eager loading, indexes, pagination everywhere |
| Stale cache | Cache keys cleared in the same service that changes the data |
| Orphan records on delete | Soft deletes + restrict FKs + "in use" checks |
| Job runs twice | Idempotent jobs + `ShouldBeUnique` |
| Payment mismatches | Server-side amounts, signature verify, webhook idempotency, reconciliation report |
| Silent failures | Domain exceptions, failed-job handler, health page |

### 11.2 Test pyramid (Pest)
- **Unit (fast, pure):** `GradeCalculator`, `AttendanceCalculator`, `Money`, `RiskScoreService`, fine calculation, installment allocation, number formatting, enum helpers.
- **Feature (HTTP + DB):** every Action/Service and every route: happy path, validation errors, 403/404 for unauthorized, edge cases from Section 7. Use factories and `RefreshDatabase`.
- **Livewire tests:** list pages (search/sort/filter), forms, attendance grid, marks grid.
- **Integration:** payment flow with `FakeGateway` (callback + webhook race), result processing → publish → marksheet PDF generated, admission approval → account creation → invoice → welcome notification (use `Notification::fake()`, `Queue::fake()`, `Event::fake()` selectively).
- **Browser (optional, Pest v4 / Dusk):** login → mark attendance → logout smoke tests.
- **Coverage target:** ≥ 80% lines overall, **100% on calculators and money/allocation code**. CI fails below the threshold.

### 11.3 Mandatory test cases (minimum)
1. Faculty A cannot mark/see attendance for Faculty B's allocation.
2. Attendance cannot be marked twice; resubmission updates, not duplicates.
3. Locked session blocks faculty edit; HOD override requires reason and logs.
4. Attendance % with 0 sessions → `null`; with leave counted/not counted per setting.
5. Fee payment allocates fine → oldest installment → next; overpayment rejected.
6. Concurrent payments for the same student produce correct totals (simulate with two transactions).
7. Razorpay callback with a bad signature is rejected; duplicate webhook processed once.
8. Late fine recalculation is idempotent (run 3×, same value) and stops after payment.
9. Timetable: faculty/room/division/batch conflicts rejected; different batches in the same slot allowed.
10. Marks > max rejected; absent handling; faculty cannot edit after verify; only Admin publishes; students cannot see unpublished results.
11. SGPA/CGPA golden-value tests (hand-calculated sample sheets, including failed subject and cleared backlog).
12. Admission approval twice → one student, one user; sibling shares parent account.
13. Deactivated user cannot log in and existing sessions/tokens die.
14. Promotion dry-run changes nothing; real run is idempotent; detained students stay.
15. Public verification token cannot be forged or enumerated.

### 11.4 CI pipeline (`.github/workflows/ci.yml`)
Checkout → PHP 8.3 + extensions → composer install (cache) → copy `.env.ci` → MySQL service → `php artisan key:generate && migrate --seed` → `composer lint -- --test` → `composer analyse` → `php artisan test --coverage --min=80` → `composer audit` → (optional) build assets.

### 11.5 Manual QA checklist before submission
- [x] Verified in [docs/QA_REPORT.md](../QA_REPORT.md) (2026-12-13): full role-wise journey on fresh `migrate:fresh --seed`, responsive layout check, 520-student performance benchmark (`PerformanceDataSeeder` / `PerformanceAuditTest`), form validation & XSS/IDOR boundary checks, PDF & HMAC QR verification tests, queued mails/jobs telemetry & `/system/health`, and live REST API + Gujarati locale smoke verification.

---

