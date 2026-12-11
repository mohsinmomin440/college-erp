## 8. UI / UX Design System & Screens

### 8.1 Principles
Role-based, task-first screens; max 3 clicks to any frequent action; consistent patterns (every list page = search + filters + table + bulk actions + export; every form page = sections + sticky save bar); every screen has **loading, empty, error and success states**; fully responsive (mobile-first for Student/Parent/Faculty attendance marking); accessible (labels, focus rings, contrast ≥ 4.5:1, keyboard operable modals, `aria-live` for toasts).

### 8.2 Design tokens (Tailwind config)
- Brand primary `indigo-600`, success `emerald-600`, warning `amber-500`, danger `rose-600`, neutral `slate`.
- Font: Inter (system fallback). Radius `rounded-xl` cards, `rounded-lg` inputs. Spacing scale 4/8/16/24.
- Light and dark mode via `dark:` classes with a toggle (persisted in user settings).
- Status badge colours come from Enum `color()` so they are consistent everywhere.

### 8.3 Layout
```
┌────────────────────────────────────────────────────────────┐
│ Topbar: ☰  Breadcrumb      🔍 Search   Academic Year ▾  🔔  👤 Role ▾ │
├───────────┬────────────────────────────────────────────────┤
│ Sidebar   │  Page header: Title + primary action button     │
│ (per role,│  ───────────────────────────────────────────── │
│ collapsible│  Filters bar                                   │
│ groups)   │  Content: cards / table / form                  │
│           │  Pagination                                     │
└───────────┴────────────────────────────────────────────────┘
```
Sidebar groups are built from a single `config/navigation.php` array filtered by permission, so adding a module = one config entry. Mobile: sidebar becomes a slide-over; tables become stacked cards.

### 8.4 Dashboards (per role)
| Role | Widgets |
|---|---|
| Admin/Principal | KPI cards (students, faculty, today's attendance %, fees collected today/month, pending admissions), fee collection line chart, department attendance bar chart, result pass-% chart, recent activity, at-risk count |
| HOD | Department attendance heat-map by subject, pending marks verification, pending leave approvals, shortage list, at-risk students |
| Faculty | *Today's lectures* (with "Mark attendance" CTA), pending marks entry, assignments to grade, notices |
| Accountant | Today's collection (by mode), defaulters count, quick "Collect fee" search box, recent receipts |
| Student | Attendance ring (overall + per subject with 75% marker), fee due card with **Pay now**, next exam, latest result/SGPA, notices, today's timetable |
| Parent | Child switcher; same cards as Student (read-only except pay fee) |

### 8.5 Screen inventory (route → screen)

**Common:** Login, Forgot/Reset password, Set password (invite), Change password, 2FA setup, Profile, Notification center, Notice board, Error pages (403/404/419/500).

**Admin:** Dashboard • Academic Years • Departments • Courses • Semesters • Subjects • Divisions/Batches • Subject Allocation • Periods & Rooms • Timetable Builder • Staff list/create/import/view • Admissions (list, review, approve) • Students (list, create, import, profile, promote) • Fee Heads • Fee Structures • Concession/Refund approvals • Exams • Exam Schedule • Hall Tickets • Result Processing & Publish • Certificate Requests • Reports hub • Settings • Roles & Permissions (Super Admin) • Audit Log.

**HOD:** Dashboard • Dept Faculty • Dept Students • Dept Timetable • Attendance overrides • Marks verification • Leave approvals • Shortage & At-risk • Dept reports.

**Faculty:** Dashboard • My Timetable • Mark Attendance (list → session) • Attendance history/edit • QR session screen • Marks Entry • Assignments (create/grade) • Study Material • Leave approvals (students) • My students.

**Accountant:** Dashboard • Collect Fee • Receipts (search/reprint) • Defaulters • Collection reports • Refund requests.

**Student:** Dashboard • My Attendance (subject-wise + calendar view) • Apply Leave / Leave history • Fees (invoice, installments, pay online, receipts) • Results (semester-wise, download marksheet) • Timetable • Assignments (submit) • Study Material • Certificates (request/download) • Exam schedule & hall ticket • QR scan page.

**Parent:** Child switcher • Attendance • Fees (pay) • Results • Notices • Leave status.

**Public:** Admission form • Result/Certificate verification page • Login.

### 8.6 Key screen wireframes

**Mark Attendance (Faculty, mobile-friendly)**
```
CS-301 · Data Structures · Div A · Period 2 · 12 Dec 2026
[All Present] [All Absent] [Invert]            Present 58 / 62
┌───────────────────────────────────────────────────────┐
│ 01  Aarav Patel      2601CS0012     (● P) ( A) ( L) ( LV) │
│ 02  Bhavna Shah      2601CS0013     ( P) (● A) ( L) ( LV) │
│ …                                                       │
└───────────────────────────────────────────────────────┘
Topic: [____________]               [Save draft] [Submit]
```
**Collect Fee (Accountant)**: left = student search & profile card; right = dues table (installment, due, amount, fine, paid, balance) + payment form (mode, amount with "Pay full due" button, reference) + live "allocation preview" before confirming; success → receipt PDF opens in new tab.

**Marks Entry**: spreadsheet-like grid with keyboard navigation (Tab/Enter), per-cell validation (red border + message), progress "42/62 entered", auto-save indicator, Submit disabled until all rows filled or marked absent.

**Student Dashboard**: top row — attendance ring, fee-due card, SGPA card; below — today's timetable timeline, notices list, upcoming exam card.

### 8.7 UX details
- Toasts for success/error (Livewire dispatch → Alpine); confirm modal for destructive actions; form errors under fields + summary; `wire:loading` skeletons; disable buttons while submitting (prevents double submission); remember filters in session; breadcrumb on every page; date format `dd MMM yyyy`; currency `₹1,23,456.00` (Indian grouping) via one helper `Money::format()`.
- Localization: `lang/en`, `lang/gu`; all UI strings through `__()`; language switcher in profile menu; dates/numbers localized.

### 8.8 Frontend technical approach
- **Blade layouts** (`app.blade.php`, `guest.blade.php`, `pdf.blade.php`), **class-based Blade components** for UI primitives, **Livewire 3** components for all interactive pages (tables, forms, attendance, marks grid, notifications), **Alpine** only for UI micro-interactions (dropdowns, modals, toasts), **Chart.js** initialised from a single `charts.js` reading `data-*` JSON that PHP prepared.
- No SPA, no React/Vue. Assets via Vite + Tailwind; production build ignored by git.

---

