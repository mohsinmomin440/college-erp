## 5. Roles, Permissions & Account Management

### 5.1 Roles

| Role | Created by | Login ID | Scope of data |
|---|---|---|---|
| **Super Admin** | Seeder / `php artisan erp:create-super-admin` | email | Everything, including settings, roles, audit |
| **Admin (Principal/Office)** | Super Admin | email / employee code | Whole college |
| **HOD** | Admin (promotes an existing Faculty; a Faculty with the `hod` role + `departments.hod_faculty_id`) | employee code | Own department |
| **Faculty** | Admin or HOD (own department) | employee code / email | Only allocated subjects/divisions |
| **Accountant** | Admin | employee code / email | Fees, payments, fee reports |
| **Student** | Created automatically when Admin approves an admission | enrollment no / email | Own records only |
| **Parent** | Created automatically on student approval (or linked if guardian already exists) | phone / email | Linked children only |

A user may hold multiple roles (e.g., Faculty + HOD). The UI shows a role switcher in the top bar when more than one role exists; the active role is stored in session and drives the sidebar.

### 5.2 Account tables (summary)
- `users`: identity + credentials + status (`active`, `inactive`, `suspended`, `invited`), `login_id` (unique), `must_change_password`, `last_login_at`, `two_factor_*`.
- Profile tables: `students`, `faculties`, `staff_profiles` (admin/accountant), `guardians`. Each has a one-to-one `user_id`.
- Spatie tables: `roles`, `permissions`, `model_has_roles`, `role_has_permissions`, `model_has_permissions`.

### 5.3 Account lifecycle (how accounts are created)

**A. Super Admin** — seeded once; forced to set a strong password and enable 2FA on first login.

**B. Faculty / HOD / Accountant / Admin staff** (created from *Admin → Staff → Add*):
1. Admin fills a single form (name, email, phone, department, designation, qualification, joining date, role(s)). Bulk Excel import is also supported.
2. `UserProvisioningService::createStaff()` runs in one transaction: create `users` row (status `invited`, random unusable password) → assign Spatie role → create `faculties`/`staff_profiles` row with auto employee code (`NumberSequenceService`, format `EMP-{YY}-{0001}`) → dispatch `StaffInvited` event.
3. Listener sends an **invite email with a signed, expiring (48h) set-password link** (never email a plain password). On first login: user sets password → status becomes `active`.
4. Admin can resend invite, deactivate, or reset password. Deactivation never deletes (soft delete + status) and invalidates all sessions/tokens.
5. HOD can create Faculty only inside their own department (Policy-enforced).

**C. Students** (admission pipeline, see Module 5):
`Application submitted → Documents verified → Merit/Approval → Admission approved`.
On approval, `ApproveAdmissionAction` (transaction): create `users` (role student) → generate enrollment number → create `students` row → assign Division → generate fee invoice → create or link Parent account → send welcome email/SMS. Idempotent: approving twice must not create duplicates (unique constraints + status check).

**D. Parents:** keyed by phone (primary) / email. If a `guardians` row with the same phone exists, link via `guardian_student` pivot (siblings share one parent login). Parents never register themselves.

**E. Password & session rules:** min 10 chars, mixed; login rate limit 5/min per login_id+IP; lockout 15 min after 10 failures; email verification for staff; optional TOTP 2FA (mandatory for Super Admin/Admin/Accountant); `must_change_password` middleware blocks everything except the change-password page; "log out other devices" on password change.

### 5.4 Permission matrix (granular permissions; roles are just bundles)

Naming: `<resource>.<action>`. Seeded by `RolePermissionSeeder` (idempotent: uses `firstOrCreate` + `syncPermissions`).

| Permission group | Super Admin | Admin | HOD | Faculty | Accountant | Student | Parent |
|---|:-:|:-:|:-:|:-:|:-:|:-:|:-:|
| `settings.manage`, `roles.manage`, `audit.view` | ✔ | audit only | – | – | – | – | – |
| `academic.manage` (year, dept, course, semester, subject, division) | ✔ | ✔ | view | view | – | – | – |
| `staff.manage` | ✔ | ✔ | dept faculty | – | – | – | – |
| `students.manage` / `admissions.approve` | ✔ | ✔ | view dept | view allocated | view | own | children |
| `timetable.manage` | ✔ | ✔ | dept | view own | – | view own | view child |
| `attendance.mark` | – | – | – | allocated | – | – | – |
| `attendance.override` (after lock) | ✔ | ✔ | dept | – | – | – | – |
| `attendance.view` | all | all | dept | allocated | – | own | children |
| `leave.apply` / `leave.approve` | – / ✔ | – / ✔ | – / dept | apply (own) / approve students | – | apply | – |
| `fees.structure.manage` | ✔ | ✔ | – | – | ✔ (view) | – | – |
| `fees.collect`, `fees.refund.request` | – | – | – | – | ✔ | – | – |
| `fees.refund.approve`, `fees.concession.approve` | ✔ | ✔ | – | – | – | – | – |
| `fees.view` | all | all | – | – | all | own (pay online) | children (pay online) |
| `exams.manage` (schedule) | ✔ | ✔ | dept | – | – | view | view |
| `marks.enter` | – | – | – | allocated | – | – | – |
| `marks.verify` | – | – | dept | – | – | – | – |
| `results.publish` | ✔ | ✔ | – | – | – | – | – |
| `results.view` | all | all | dept | allocated | – | own (published) | children (published) |
| `notices.manage` | ✔ | ✔ | dept | class | – | view | view |
| `assignments.manage` | – | – | – | allocated | – | submit | view |
| `certificates.approve` | ✔ | ✔ | – | – | – | request | request |
| `reports.view`, `reports.export` | all | all | dept | limited | fees | – | – |

### 5.5 Data scoping (prevents data leaks — the #1 ERP bug)
- Every model with ownership implements `scopeVisibleTo(Builder $q, User $user)`:
  - Super Admin/Admin: no filter.
  - HOD: `department_id = hod's department`.
  - Faculty: only rows linked through `subject_allocations`.
  - Student: `student_id = own`.
  - Parent: `student_id IN (linked children)`.
- All list queries call `->visibleTo(auth()->user())`. Policies re-check on single-record access (`view`, `update`).
- Feature tests must assert: *Faculty A cannot open Faculty B's attendance session (403)*; *Student cannot open another student's receipt (403/404)*.

---

