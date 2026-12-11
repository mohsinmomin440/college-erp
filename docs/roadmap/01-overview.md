## 1. Project Overview & Goals

**Problem:** Colleges manage admissions, attendance, fees and results in disconnected registers and spreadsheets, causing errors, duplicate work and zero visibility for parents/students.

**Solution:** One web platform where each role gets a tailored dashboard, and every critical workflow (admission → attendance → fees → exams → result → certificate) is automated, auditable and reportable.

### Goals
- Real-life, production-style workflows with correct business rules.
- Clean, layered, testable, reusable codebase.
- Mostly PHP codebase (target **60–65% PHP** in the repository language stats) — see 2.3.
- Zero known bugs at submission: all flows covered by automated tests.

### Out of Scope (v1)
Hostel, transport, payroll, online exam proctoring, multi-college (multi-tenant). (Design keeps `college_id` out of v1 but avoids hard-coded assumptions.)

### Summary of Scale
| Item | Count |
|---|---|
| Roles | 7 (Super Admin, Admin/Principal, HOD, Faculty, Accountant, Student, Parent) |
| Core modules | 16 (+1 optional Library) |
| Database tables | ~60 |
| Scheduled jobs | 6 |
| Queued jobs | 8+ |
| PDFs | Fee receipt, Marksheet, Hall ticket, Certificates, Reports |

---

