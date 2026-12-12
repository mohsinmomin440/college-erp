# Performance Audit & Indexing Report (Phase 7C)

This report documents the Phase 7C performance audit run against a MySQL 8 benchmark dataset seeded by [`Database\Seeders\PerformanceDataSeeder`](../database/seeders/PerformanceDataSeeder.php) (520 students across 4 divisions, 288 attendance sessions / 74,880 attendance records across 6 weeks, 520 fee invoices / 1,040 installments / 390 payments + receipts, 1 published exam with marks/results/CGPA snapshots, notices, assignments, and activity logs).

## 1. Benchmark Summary (520 Students, MySQL)

Measured on MySQL with `CACHE_STORE=database` (or uncached `useCache=false`) and `Model::preventLazyLoading(true)` enabled throughout.

| Workload / Service | Queries (Before) | Queries (After) | Cold Time (520 Students, After) | Scaling Complexity |
|---|---:|---:|---:|---|
| `StudentIndex` (Admin paginate 25) | 6 | 6 | 15.52 ms | `O(1)` |
| `StudentIndex` (Faculty paginate 25) | 6 | 6 | 13.52 ms | `O(1)` |
| `AttendanceReportService::forDivision()` | 7 | 7 | 61.90 ms | `O(1)` |
| `AttendanceReportService::shortages()` | 1 | 1 | 119.51 ms | `O(1)` |
| `AttendanceReportService::compliance()` | 5 | 5 | 13.94 ms | `O(1)` |
| `FeeReportService::defaulters()` | 7 | 7 | 50.02 ms | `O(1)` |
| `FeeReportService::headWise()` | 3 | 3 | 45.86 ms | `O(1)` |
| `FeeReportService::forecast()` | 1 | 1 | 24.24 ms | `O(1)` |
| `ResultReportService::rankList()` | 5 | 5 | 45.03 ms | `O(1)` |
| `ResultReportService::subjectAnalysis()` | 3 | 3 | 44.70 ms | `O(1)` |
| `ResultReportService::cgpaDistribution()` | 1 | 1 | 3.49 ms | `O(1)` |
| `RiskReportService::evaluate()` | 5 | 5 | 121.77 ms | `O(1)` |
| `AdminDashboardService::metrics()` (uncached -> warm DB cache) | 17 | 17 (warm: 2 DB / 0 array) | 265.99 ms -> **2.94 ms** | `O(1)` |
| `HodDashboardService::metrics()` (uncached) | 19 | 19 | 312.86 ms | `O(1)` |
| `AccountantDashboardService::metrics()` (uncached) | 20 | 20 | 115.69 ms | `O(1)` |
| `FacultyDashboardService::forUser()` | 23 | **21** | 67.89 ms | `O(1)` |
| `StudentDashboardService::forStudent()` | 29 | 29 | 43.96 ms | `O(1)` |
| API `GET /api/v1/notices` (paginate 25) | 14 | 14 | 10.80 ms | `O(1)` |
| API `GET /api/v1/students/{id}/receipts` | 4 | 4 | 3.69 ms | `O(1)` |
| API `GET /api/v1/students/{id}/results` | 5 | 5 | 4.53 ms | `O(1)` |

Bounded query scaling is enforced automatically by [`tests/Feature/Performance/PerformanceAuditTest.php`](../tests/Feature/Performance/PerformanceAuditTest.php), which asserts that SQL query counts do not increase between 12 and 100 students and pins exact report/dashboard numerical outputs.

---

## 2. Composite Indexes Added (`2026_12_12_300000_add_phase_7c_performance_indexes.php`)

| Table | Index Name & Columns | Query / Service Optimized | MySQL `EXPLAIN` Improvement |
|---|---|---|---|
| `attendance_records` | `att_rec_session_status_student_idx` `(session_id, status, student_id)` | `AttendanceReportService::{shortages,forDivision,monthWise,subjectWise,overallPercentsForStudents}`, `AdminDashboardService::overallAttendance()` | Switched record scan from PK/row heap access to `Using index` (100% covering index scan) |
| `attendance_sessions` | `att_sess_submitted_date_div_idx` `(submitted_at, date, division_id)` & `att_sess_div_submitted_date_idx` `(division_id, submitted_at, date)` | Submitted session date/division scans across attendance reports & dashboards | Narrowed division session lookups to `type=range`, `Using where; Using index` |
| `student_enrollments` | `enroll_yr_sem_div_status_idx` `(academic_year_id, semester_id, division_id, status)` | `AssignmentService::pendingCountsForStudents()`, promotion roster lookups | Covers `(academic_year_id, semester_id, division_id, status)` join predicates directly |
| `student_fees` | `sf_year_status_idx` `(academic_year_id, status)` | `AdminDashboardService`, `AccountantDashboardService`, `FeeReportService::headWise()` | Eliminated full table scan (`type=ALL, key=NULL` -> `type=range, key=sf_year_status_idx, Using index`) |
| `fee_installments` | `fi_fee_due_status_idx` `(student_fee_id, due_date, status)` & `fi_status_due_idx` `(status, due_date)` | `RiskReportService::maxOverdueDaysMap()`, `FeeReportService::forecast()` | Uses `fi_status_due_idx` / `sf_year_status_idx` and `fee_installments_student_fee_id_sequence_unique` without full table scan on filtered queries |
| `payments` | `pay_paid_status_amt_ref_idx` `(paid_at, status, amount_paise, refunded_paise)` | `AdminDashboardService::feeCollectionTrendChart()`, `AccountantDashboardService::monthlyTrendChart()` | Eliminated full table scan (`type=ALL, key=NULL` -> `type=range, key=pay_paid_status_amt_ref_idx, Using where; Using index`) |
| `marks` | `marks_sheet_status_idx` `(mark_sheet_id, status)` | Mark sheet verification & entry status counts | `type=ref`, `key=marks_sheet_status_idx`, `Using where; Using index` |
| `notices` | `notices_pub_exp_pinned_idx` `(publish_at, expires_at, is_pinned)` | `Notice::scopeLive()->ordered()` on dashboards and notice feeds | Supports live publish/expiry window predicates |
| `activity_log` | `act_log_name_created_idx` `(log_name, created_at)` & `act_log_event_created_idx` `(event, created_at)` | `AuditLogIndex` date/log/event filters & sorting (`/system/audit-logs`) | Eliminated filesort on log/date queries (`type=ref, key=act_log_name_created_idx`) |

---

## 3. Query Refactors Applied

1. **Direct `DATE` Comparisons Instead of `whereDate()` (`TimetableEntry`, `AttendanceService`):**
   - `holidays.date`, `attendance_sessions.date`, `timetable_entries.effective_from`, and `timetable_entries.effective_to` are SQL `DATE` columns. Replacing `whereDate(col, $date)` with `where(col, $date->toDateString())` inside `TimetableEntry::{scopeOn,scopeOverlapping}` and `AttendanceService::{lecturesFor,dayBlocker,find}` allows MySQL to use `holidays_date_index` (`type=ref, rows=1`) and timetable/session date indexes.
2. **Eliminated Redundant Queries in `FacultyDashboardService`:**
   - Reuses a single `AttendanceService::dayBlocker(today())` check rather than querying `holidays` twice (reducing `FacultyDashboardService::forUser()` from 23 -> 21 queries).
   - Merged the two separate `assignment_submissions` count queries (graded vs. ungraded in year) into a single conditional `SUM(CASE WHEN ...)` aggregate query.

---

## 4. Caching & Invalidation Strategy (`DashboardCache`)

Aggregate institution/department/accounts dashboards cache expensive multi-table metrics for **5 minutes**, while personal dashboards (`FacultyDashboardService`, `StudentDashboardService`) and all per-student API endpoints remain **un-cached** so students, parents, and faculty always observe real-time marks, attendance, fees, and notices.

Cache keys use monotonic version counters in [`App\Services\Dashboard\DashboardCache`](../app/Services/Dashboard/DashboardCache.php), ensuring immediate driver-agnostic invalidation across `array`, `database`, `file`, and `redis` cache stores without cache tags:

| Dashboard Service | Cache Key Pattern | TTL | Invalidated On Mutations In |
|---|---|---:|---|
| `AdminDashboardService` | `dashboard.admin.v{ver}.y{yearId}.{date}` | 5 min | Attendance submit/override, Leave apply/cancel/decide, Fee ledger/payment/concession/refund, Marks/Result publish, Admissions approve, Student move/status/promotion, Assignments create/delete |
| `HodDashboardService` | `dashboard.hod.v{ver}.d{deptIds}.y{yearId}.{date}` | 5 min | Attendance submit/override, Leave apply/cancel/decide, Marks/Result publish, Admissions approve, Student move/status/promotion, Assignments create/delete |
| `AccountantDashboardService` | `dashboard.accountant.v{ver}.y{yearId}.{date}` | 5 min | Fee ledger refresh, Counter/Online payment capture, Concession request/decision, Refund request/decision, Admissions approve, Student move/status/promotion |
| Settings & Grade Scales | `SettingsService::CACHE_KEY`, `GradeScaleService::CACHE_KEY` | Forever | Settings save/reset (`SettingsService`), Grade scale save (`GradeScaleService`) |
