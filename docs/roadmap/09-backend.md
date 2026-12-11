## 9. Backend Cross-Cutting Concerns

### 9.1 Routing
- `routes/web.php` includes role files: `routes/web/admin.php`, `hod.php`, `faculty.php`, `accountant.php`, `student.php`, `parent.php`, `public.php`. Each group: `Route::middleware(['auth','verified','active','password.changed','role:...'])->prefix('admin')->name('admin.')`.
- Resource routes named consistently (`admin.students.index`). Route model binding uses **route keys that are not guessable** for public links (signed tokens/UUIDs), numeric IDs only behind auth + Policy.
- `routes/api.php` → `/api/v1/*` with `auth:sanctum`, `throttle:api`, ability checks.
- Webhook route `/webhooks/razorpay`: no CSRF, signature-verified, rate-limited, logs raw payload.

### 9.2 Events → Listeners (examples)
| Event | Listeners |
|---|---|
| `StaffInvited` | SendInviteMail |
| `AdmissionApproved` | CreateStudentAccount (inside action), GenerateInvoice, SendWelcome |
| `AttendanceSubmitted` | UpdateAttendanceCache, DispatchShortageCheck (for affected students) |
| `LeaveDecided` | NotifyStudent, ApplyLeaveToAttendance |
| `PaymentRecorded` | GenerateReceiptPdf (queued), SendReceiptMail/SMS, LogActivity |
| `MarksVerified` | NotifyAdmin |
| `ResultsPublished` | NotifyStudentsAndParents (chunked), GenerateMarksheets (queued, lazy) |
| `CertificateIssued` | NotifyStudent |

### 9.3 Queue jobs
`SendNotificationJob`, `GenerateReceiptPdfJob`, `GenerateMarksheetPdfJob`, `ComputeResultsJob` (chunk 200), `BulkImportJob`, `ExportReportJob`, `CheckAttendanceShortageJob`, `RecalculateFinesJob`.
**All jobs must be idempotent**, have `$tries = 3`, `backoff = [60, 300, 900]`, `failed()` handler logging, and unique locks (`ShouldBeUnique`) where double-run is harmful.

### 9.4 Scheduler (`routes/console.php`)
| Time | Task |
|---|---|
| every 5 min | Expire abandoned online payments |
| daily 00:30 | `RecalculateFinesJob` |
| daily 08:00 | Fee due reminders (3 days before / on due date) |
| daily 18:00 | `CheckAttendanceShortageJob` |
| daily 01:00 | Auto-lock attendance sessions older than the edit window |
| daily 02:00 | DB backup + prune old logs (`activitylog:clean`, `queue:prune-failed`) |
`withoutOverlapping()` + `onOneServer()` on all tasks; heartbeat row for the health page.

### 9.5 File handling
Private disk by default; validate MIME + extension + size; random stored names; serve through authorized controller (`Storage::temporaryUrl` or streamed response after Policy check); thumbnails not needed.

### 9.6 Caching
Cache settings, grade scale, current academic year, permission tables, dashboard aggregates (5 min TTL with tags where driver supports). **Never cache per-user authorization decisions longer than the session**; clear on role/permission/setting change.

### 9.7 Error handling & logging
Domain exceptions → friendly flash/422. Unexpected exceptions → generic message with reference id, logged with context (user id, route). Separate log channels: `payments`, `audit`, `jobs`.

### 9.8 API specifics
API Resources for every model; consistent error format; `Accept: application/json` forced on `/api/*`; abilities `student:read`, `faculty:attendance`, etc.

---

