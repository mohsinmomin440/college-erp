# College ERP REST API (v1)

## 1. Base URL & Headers

- **Base URL:** `/api/v1` (e.g. `http://localhost:8000/api/v1`)
- **Content-Type:** `application/json`
- **Response Negotiation:** All `/api/*` routes run through `ForceJsonResponse`, forcing `Accept: application/json`.
- **Timestamps & Dates:** Timestamps use ISO 8601 with the `Asia/Kolkata` offset (`+05:30`). Calendar dates use `YYYY-MM-DD`.
- **Enums:** Returned as `{"value": "...", "label": "..."}`.
- **Money:** Returned as integer paise plus an Indian-formatted string: `{"amount_paise": 150000, "amount": "₹1,500.00"}`. Floats are never used for money.
- **Percentages:** Returned as `null` when the denominator is `0`.
- **Language:** API error and status messages are English in Phase 7.

---

## 2. Authentication Flow & Token Rules

1. Call `POST /api/v1/auth/login` with `login` (`login_id` or `email`), `password`, `device_name`, and optional `otp` (TOTP or recovery code when 2FA is enabled).
2. Store the returned Bearer `token` and pass `Authorization: Bearer <token>` on authenticated requests.
3. Call `POST /api/v1/auth/logout` to revoke only the current token.

### Allowed Roles & Abilities

Only **Student**, **Parent**, and **Faculty** accounts may obtain API tokens. `super-admin`, `admin`, `accountant`, and `hod`-only accounts receive `403`. A user who holds both `hod` and `faculty` receives only the faculty abilities. Multi-role users holding combinations of Student/Parent/Faculty receive the union.

| Role | Abilities Granted | Scope |
|---|---|---|
| `student` | `student:read` | Own student summary, attendance, fees, receipts, published results, timetable, notices |
| `parent` | `parent:read` | Linked children's attendance, fees, receipts, published results, timetable, notices |
| `faculty` | `faculty:read`, `faculty:attendance` | Notices, today's lectures, open/view/save/submit own or substituted attendance sessions |

### Token Lifecycle & Account Guards

- **Expiry:** 30 days (`config/sanctum.php` → `SANCTUM_TOKEN_EXPIRATION=43200` minutes). Expired tokens return `401`.
- **Max Active Tokens:** Up to **5** tokens per user. A 6th login deletes the oldest token inside a transaction.
- **Account Deactivation:** Deactivating a user revokes all tokens immediately and `EnsureActiveUser` returns `401` on any request from a non-active user.
- **Must Change Password:** Users with `must_change_password = true` receive `403` (`"Change your password on the website first."`) on authenticated API routes (except `/auth/logout`).
- **Dropped / TC-Issued Students:** While the user account (or parent account) remains active, read-only access to published results, fees, and receipts remains permitted (`200`).

---

## 3. Response Envelopes & Error Format

### Success

```json
{
  "success": true,
  "data": {},
  "message": null
}
```

### Paginated

Default `per_page` is `20`; maximum `per_page` is `100` (larger values are clamped to `100`).

```json
{
  "success": true,
  "data": [],
  "message": null,
  "meta": {
    "current_page": 1,
    "per_page": 20,
    "total": 42,
    "last_page": 3
  },
  "links": {
    "next": "http://localhost:8000/api/v1/notices?page=2",
    "prev": null
  }
}
```

### Error

```json
{
  "success": false,
  "data": null,
  "message": "The given data was invalid.",
  "errors": {
    "otp": ["The two-factor authentication code is required."]
  }
}
```

### HTTP Status Codes

| Code | Meaning |
|---|---|
| `200` | Success |
| `401` | Unauthenticated, expired token, or deactivated user |
| `403` | Forbidden (non-API role on login, missing token ability, `must_change_password` block, or non-marker policy denial) |
| `404` | Model not found **or record outside the user's scope** (existence is never leaked) |
| `409` | Domain conflict (`SlotConflictException`) |
| `422` | Validation failure (`errors` object) or business-rule `DomainException` |
| `429` | Rate limit exceeded (`Retry-After` header included) |
| `500` | Unexpected server error (when `APP_DEBUG=false`, generic message only with no trace) |

---

## 4. Rate Limits

- **Global API Limiter (`throttle:api`):** `60` requests/minute per authenticated user ID, or per IP when unauthenticated. Returns `429` with `Retry-After`.
- **Login & 2FA Limiter (`LoginService`):** Reuses web limits — `5` failed login attempts/minute per `(login + IP)` and a `15`-minute lockout after `10` failed attempts per `login` from any IP; `5` 2FA attempts/minute per user.

---

## 5. Auth Endpoints

```bash
# Login
curl -s -X POST http://localhost:8000/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"login":"student@demo.test","password":"Password@123","device_name":"curl-demo"}'

# Current user profile
curl -s http://localhost:8000/api/v1/me \
  -H "Authorization: Bearer YOUR_TOKEN"

# Logout (revokes current token only)
curl -s -X POST http://localhost:8000/api/v1/auth/logout \
  -H "Authorization: Bearer YOUR_TOKEN"
```

### `POST /api/v1/auth/login` (`api.v1.auth.login`)
- **Auth:** Public (rate-limited via `throttle:api` + `LoginService`)
- **Body:**
  - `login` (string, required, max 150) — `login_id` or `email`
  - `password` (string, required, max 255)
  - `device_name` (string, required, max 100)
  - `otp` (string, optional, max 32) — TOTP 6-digit code or recovery code when 2FA is enabled
- **Sample `200` Response:**
```json
{
  "success": true,
  "data": {
    "token": "1|abcdef...",
    "token_type": "Bearer",
    "expires_at": "2027-01-11T19:40:00+05:30",
    "abilities": ["student:read"],
    "user": {
      "id": 12,
      "name": "Aarav Patel",
      "email": "student@demo.test",
      "login_id": "2026BCA0001",
      "roles": ["student"]
    }
  },
  "message": null
}
```
- **Errors:** `403`, `422`, `429`

### `POST /api/v1/auth/logout` (`api.v1.auth.logout`)
- **Auth:** `auth:sanctum`, `active`, `password.changed`
- **Sample `200` Response:**
```json
{
  "success": true,
  "data": null,
  "message": "Logged out."
}
```
- **Errors:** `401`, `429`

### `GET /api/v1/me` (`api.v1.me`)
- **Auth:** `auth:sanctum`, `active`, `password.changed`
- **Sample `200` Response (Student / Parent / Faculty):**
```json
{
  "success": true,
  "data": {
    "id": 12,
    "name": "Aarav Patel",
    "email": "student@demo.test",
    "login_id": "2026BCA0001",
    "roles": ["student"],
    "student": {
      "id": 1,
      "enrollment_no": "2026BCA0001",
      "name": "Aarav Patel",
      "status": {"value": "active", "label": "Active"},
      "course": {"id": 1, "code": "BCA", "name": "Bachelor of Computer Applications"},
      "semester": {"id": 1, "number": 1, "name": "Semester 1"},
      "division": {"id": 1, "name": "A"}
    },
    "children": [],
    "faculty": null
  },
  "message": null
}
```
- **Errors:** `401`, `403`, `429`

---

## 6. Student & Parent Endpoints

All `{student}`, `{receipt}`, and `{result}` endpoints require token ability `student:read` or `parent:read` **plus** existing Policy / `visibleTo` authorization. Requests from faculty tokens or for students outside the caller's ownership return `404`.

```bash
curl -s http://localhost:8000/api/v1/students/1/attendance \
  -H "Authorization: Bearer STUDENT_OR_PARENT_TOKEN"
```

### `GET /api/v1/students/{student}/attendance` (`api.v1.students.attendance`)
- **Ability:** `student:read` or `parent:read` (`attendance.view`)
- **Query Params:** `academic_year_id` (optional int; must be an academic year the student was enrolled in)
- **Sample `200` Response:**
```json
{
  "success": true,
  "data": {
    "academic_year": {"id": 1, "name": "2026-27"},
    "overall": {"held": 20, "attended": 17, "percent": 85, "band": "ok"},
    "subjects": [
      {
        "subject": {"id": 1, "code": "CS101", "name": "Programming in C"},
        "held": 10,
        "attended": 8,
        "percent": 80,
        "band": "ok"
      }
    ]
  },
  "message": null
}
```
- **Errors:** `401`, `403`, `404`, `422`, `429`

### `GET /api/v1/students/{student}/fees` (`api.v1.students.fees`)
- **Ability:** `student:read` or `parent:read` (`fees.view`)
- **Behavior:** Recalculates today's overdue fines via `FeeLedgerService` before returning invoices and totals.
- **Sample `200` Response:**
```json
{
  "success": true,
  "data": {
    "totals": {
      "gross": {"amount_paise": 5000000, "amount": "₹50,000.00"},
      "concession": {"amount_paise": 0, "amount": "₹0.00"},
      "net": {"amount_paise": 5000000, "amount": "₹50,000.00"},
      "paid": {"amount_paise": 2500000, "amount": "₹25,000.00"},
      "fine_due": {"amount_paise": 0, "amount": "₹0.00"},
      "outstanding": {"amount_paise": 2500000, "amount": "₹25,000.00"}
    },
    "invoices": [
      {
        "id": 1,
        "invoice_no": "INV/2026-27/000001",
        "academic_year": {"id": 1, "name": "2026-27"},
        "structure_name": "BCA Sem 1 Standard",
        "gross": {"amount_paise": 5000000, "amount": "₹50,000.00"},
        "concession": {"amount_paise": 0, "amount": "₹0.00"},
        "net": {"amount_paise": 5000000, "amount": "₹50,000.00"},
        "paid": {"amount_paise": 2500000, "amount": "₹25,000.00"},
        "fine_due": {"amount_paise": 0, "amount": "₹0.00"},
        "outstanding": {"amount_paise": 2500000, "amount": "₹25,000.00"},
        "status": {"value": "partial", "label": "Partial"},
        "installments": [
          {
            "id": 1,
            "sequence": 1,
            "due_date": "2026-07-01",
            "principal": {"amount_paise": 2500000, "amount": "₹25,000.00"},
            "fine": {"amount_paise": 0, "amount": "₹0.00"},
            "paid": {"amount_paise": 2500000, "amount": "₹25,000.00"},
            "fine_paid": {"amount_paise": 0, "amount": "₹0.00"},
            "outstanding": {"amount_paise": 0, "amount": "₹0.00"},
            "status": {"value": "paid", "label": "Paid"},
            "fine_waived_at": null
          }
        ]
      }
    ]
  },
  "message": null
}
```
- **Errors:** `401`, `403`, `404`, `429`

### `GET /api/v1/students/{student}/receipts` (`api.v1.students.receipts`)
- **Ability:** `student:read` or `parent:read` (`fees.view`)
- **Query Params:** `page`, `per_page` (default `20`, max `100`)
- **Sample `200` Response:** Paginated array of Receipt objects (see `/api/v1/receipts/{receipt}`).
- **Errors:** `401`, `403`, `404`, `429`

### `GET /api/v1/receipts/{receipt}` (`api.v1.receipts.show`)
- **Ability:** `student:read` or `parent:read` (`fees.view`)
- **Sample `200` Response:**
```json
{
  "success": true,
  "data": {
    "id": 1,
    "receipt_no": "REC/2026-27/000001",
    "type": {"value": "payment", "label": "Receipt"},
    "amount": {"amount_paise": 2500000, "amount": "₹25,000.00"},
    "issued_at": "2026-07-01T10:15:00+05:30",
    "verify_url": "http://localhost:8000/receipts/1/verify?signature=...",
    "payment": {
      "id": 1,
      "mode": {"value": "cash", "label": "Cash"},
      "status": {"value": "captured", "label": "Captured"},
      "reference_no": "b8c1...",
      "instrument_no": null,
      "paid_at": "2026-07-01T10:15:00+05:30",
      "invoice_no": "INV/2026-27/000001"
    },
    "refund": null
  },
  "message": null
}
```
- **Errors:** `401`, `403`, `404`, `429`

### `GET /api/v1/students/{student}/results` (`api.v1.students.results`)
- **Ability:** `student:read` or `parent:read` (`results.view`)
- **Query Params:** `page`, `per_page` (default `20`, max `100`)
- **Behavior:** Returns only published, non-withheld results with `sgpa`, `cgpa`, and `status`.
- **Sample `200` Response:** Paginated array of Result summaries.
- **Errors:** `401`, `403`, `404`, `429`

### `GET /api/v1/results/{result}` (`api.v1.results.show`)
- **Ability:** `student:read` or `parent:read` (`results.view`)
- **Behavior:** Returns `404` if unpublished, withheld, or outside scope.
- **Sample `200` Response:**
```json
{
  "success": true,
  "data": {
    "id": 1,
    "exam": {
      "id": 1,
      "name": "BCA Sem 1 External",
      "type": {"value": "external", "label": "External"},
      "academic_year": {"id": 1, "name": "2026-27"}
    },
    "semester": {"id": 1, "number": 1, "name": "Semester 1"},
    "total_marks": "420.00",
    "max_marks": 500,
    "percentage": "84.00",
    "sgpa": "8.75",
    "cgpa": "8.75",
    "status": {"value": "pass", "label": "Pass"},
    "backlog_count": 0,
    "published_at": "2026-12-12T15:00:00+05:30",
    "revised_at": null,
    "verify_url": "http://localhost:8000/verify/result/...",
    "subjects": [
      {
        "id": 1,
        "subject": {"id": 1, "code": "CS101", "name": "Programming in C"},
        "internal": "25.00",
        "external": "60.00",
        "total": "85.00",
        "max_total": 100,
        "grade": "A+",
        "grade_point": "9.00",
        "credits": 4,
        "credits_earned": 4,
        "is_pass": true,
        "is_absent": false,
        "attempt_no": 1
      }
    ]
  },
  "message": null
}
```
- **Errors:** `401`, `403`, `404`, `429`

### `GET /api/v1/students/{student}/timetable` (`api.v1.students.timetable`)
- **Ability:** `student:read` or `parent:read` (`timetable.view`)
- **Sample `200` Response:**
```json
{
  "success": true,
  "data": {
    "division": {"id": 1, "name": "A", "label": "BCA Sem 1 · A"},
    "entries": [
      {
        "id": 1,
        "day_of_week": {"value": 1, "label": "Monday"},
        "period": {"id": 1, "name": "Period 1", "start_time": "08:00", "end_time": "09:00"},
        "subject": {"id": 1, "code": "CS101", "name": "Programming in C"},
        "faculty": {"id": 1, "name": "Prof. Asha Rao"},
        "room": {"id": 1, "name": "Room 101"},
        "batch": null,
        "effective_from": "2026-06-15",
        "effective_to": null
      }
    ]
  },
  "message": null
}
```
- **Errors:** `401`, `403`, `404`, `429`

---

## 7. Notice Endpoints

```bash
curl -s "http://localhost:8000/api/v1/notices?per_page=10" \
  -H "Authorization: Bearer ANY_VALID_TOKEN"
```

### `GET /api/v1/notices` (`api.v1.notices.index`)
- **Abilities:** `student:read`, `parent:read`, or `faculty:read` (`notices.view`)
- **Query Params:** `page`, `per_page` (default `20`, max `100`)
- **Behavior:** Returns live notices matching `Notice::scopeVisibleTo`, ordered pinned-first then newest `publish_at`.
- **Sample `200` Response:** Paginated list of Notice objects.
- **Errors:** `401`, `403`, `429`

### `GET /api/v1/notices/{notice}` (`api.v1.notices.show`)
- **Abilities:** `student:read`, `parent:read`, or `faculty:read` (`notices.view`)
- **Behavior:** Marks the notice read for the authenticated user via `NoticeService::markRead`. Out-of-scope, unpublished, or expired notices return `404`.
- **Sample `200` Response:**
```json
{
  "success": true,
  "data": {
    "id": 1,
    "title": "Internal Exam Schedule",
    "body": "Internal exams start **Monday**.",
    "body_html": "<p>Internal exams start <strong>Monday</strong>.</p>\n",
    "audience_type": {"value": "all", "label": "All users"},
    "is_pinned": true,
    "publish_at": "2026-12-10T09:00:00+05:30",
    "expires_at": null,
    "created_by": {"id": 2, "name": "Admin User"},
    "attachment": null,
    "is_read": true,
    "read_at": "2026-12-12T19:45:00+05:30"
  },
  "message": null
}
```
- **Errors:** `401`, `403`, `404`, `429`

---

## 8. Faculty Attendance Endpoints

All endpoints require ability `faculty:attendance` and route through `AttendanceService` and `AttendanceSessionPolicy` (QR attendance and post-lock overrides remain web-only).

```bash
# Open lecture and submit attendance
curl -s -X POST http://localhost:8000/api/v1/faculty/lectures/open \
  -H "Authorization: Bearer FACULTY_TOKEN" \
  -H "Content-Type: application/json" \
  -d '{"subject_allocation_id":1,"period_id":1,"timetable_entry_id":1}'
```

### `GET /api/v1/faculty/lectures/today` (`api.v1.faculty.lectures.today`)
- **Ability:** `faculty:attendance`
- **Sample `200` Response:**
```json
{
  "success": true,
  "data": {
    "date": "2026-12-12",
    "day_blocker": null,
    "lectures": [
      {
        "label": "CS101 Programming in C · BCA Sem 1 · A",
        "subject_allocation_id": 1,
        "period_id": 1,
        "timetable_entry_id": 1,
        "is_extra": false,
        "is_substitution": false,
        "session_id": null,
        "state": "not_started",
        "subject": {"id": 1, "code": "CS101", "name": "Programming in C"},
        "division": {"id": 1, "name": "A", "label": "BCA Sem 1 · A"},
        "batch": null,
        "period": {"id": 1, "name": "Period 1", "start_time": "08:00", "end_time": "09:00"},
        "room": {"id": 1, "name": "Room 101"}
      }
    ]
  },
  "message": null
}
```
- **Errors:** `401`, `403`, `429`

### `POST /api/v1/faculty/lectures/open` (`api.v1.faculty.lectures.open`)
- **Ability:** `faculty:attendance`
- **Body:**
  - `subject_allocation_id` (int, required)
  - `period_id` (int, required)
  - `timetable_entry_id` (int, optional)
  - `date` (`YYYY-MM-DD`, optional; defaults to today)
  - `is_extra` (bool, optional; defaults to `false`)
- **Behavior:** Idempotent; calling twice for the same `(allocation, date, period)` returns the same `AttendanceSession`.
- **Errors:** `401`, `403`, `422`, `429`

### `GET /api/v1/attendance-sessions/{session}` (`api.v1.attendance-sessions.show`)
- **Ability:** `faculty:attendance` (`AttendanceSessionPolicy::view` — returns `404` outside scope)
- **Sample `200` Response:**
```json
{
  "success": true,
  "data": {
    "session": {
      "id": 5,
      "date": "2026-12-12",
      "status": {"value": "open", "label": "Open"},
      "state": "draft",
      "editable": true,
      "is_extra": false,
      "topic": null,
      "submitted_at": null,
      "locked_at": null,
      "subject_allocation_id": 1,
      "subject": {"id": 1, "code": "CS101", "name": "Programming in C"},
      "division": {"id": 1, "name": "A", "label": "BCA Sem 1 · A"},
      "batch": null,
      "period": {"id": 1, "name": "Period 1", "start_time": "08:00", "end_time": "09:00"},
      "marked_by": {"id": 1, "name": "Prof. Asha Rao"}
    },
    "roster": [
      {
        "student_id": 1,
        "enrollment_no": "2026BCA0001",
        "name": "Aarav Patel",
        "status": {"value": "present", "label": "Present"},
        "via_qr": false
      }
    ]
  },
  "message": null
}
```
- **Errors:** `401`, `403`, `404`, `429`

### `PUT /api/v1/attendance-sessions/{session}/records` (`api.v1.attendance-sessions.records`)
- **Ability:** `faculty:attendance` (`AttendanceSessionPolicy::mark` — `404` outside view scope, `403` if non-marker)
- **Body:**
  - `records` (required non-empty array of `{student_id: int, status: "present"|"absent"|"late"|"leave"}`)
  - `topic` (nullable string, max 255)
- **Behavior:** Saves draft records without marking `submitted_at`; every `student_id` must belong to the session roster (`422` otherwise); locked or past-edit-window sessions return `422`.
- **Errors:** `401`, `403`, `404`, `422`, `429`

### `POST /api/v1/attendance-sessions/{session}/submit` (`api.v1.attendance-sessions.submit`)
- **Ability:** `faculty:attendance` (`AttendanceSessionPolicy::mark`)
- **Body:**
  - `records` (optional array of `{student_id: int, status: "present"|"absent"|"late"|"leave"}`)
  - `topic` (nullable string, max 255)
- **Behavior:** Upserts defaults/draft/submitted statuses and sets `submitted_at` (same edit-window and lock rules as web).
- **Errors:** `401`, `403`, `404`, `422`, `429`
