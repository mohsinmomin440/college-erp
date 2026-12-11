## 6. Database Design

**Conventions:** `bigint unsigned` PKs, `timestamps`, `softDeletes` on business entities, FKs with explicit `onDelete` (`restrict` for history-bearing tables, `cascade` only for pure children), money in **paise (bigint)**, dates as `date`/`datetime`, all status columns backed by Enums, indexes on every FK and on every filter column, unique constraints for every business uniqueness rule (never rely on app-level checks alone).

### 6.1 Core & Settings
- `users` (id, name, email unique nullable, phone unique nullable, login_id unique, password, status, must_change_password, email_verified_at, two_factor_secret, two_factor_confirmed_at, last_login_at, locale, timestamps, softDeletes)
- `settings` (key unique, value json, group)
- `number_sequences` (key, scope e.g. `ENR-2026-CS`, last_number; **unique(key, scope)**; always incremented with `lockForUpdate()`)
- `activity_log` (Spatie), `notifications` (Laravel), `jobs`, `failed_jobs`, `personal_access_tokens`
- `uploads` (id, uploadable_type/id, disk, path, original_name, mime, size, uploaded_by)

### 6.2 Academic structure
- `academic_years` (name `2026-27`, start_date, end_date, is_current; only one current — enforced in service + partial uniqueness via transaction)
- `departments` (name, code unique, hod_faculty_id nullable)
- `courses` (department_id, name, code unique, duration_years, total_semesters, credits_required)
- `semesters` (course_id, number, name; unique(course_id, number))
- `subjects` (course_id, semester_id, code unique, name, type `theory|practical|elective`, credits, internal_max, external_max, internal_pass, external_pass, total_pass)
- `divisions` (course_id, semester_id, academic_year_id, name, capacity; unique(semester_id, academic_year_id, name))
- `batches` (division_id, name) — practical sub-groups
- `student_batches` (batch_id, student_id)
- `subject_allocations` (academic_year_id, subject_id, division_id, batch_id nullable, faculty_id; **unique(academic_year_id, subject_id, division_id, batch_id)**)
- `grade_scales` (min_percent, max_percent, grade, grade_point, is_pass) — editable
- `holidays` (date, title, type, academic_year_id)

### 6.3 People
- `faculties` (user_id, employee_code unique, department_id, designation, qualification, experience_years, joining_date, status)
- `staff_profiles` (user_id, employee_code unique, designation, joining_date)
- `students` (user_id, enrollment_no unique, admission_id, course_id, current_semester_id, division_id, academic_year_id (admission year), dob, gender, category `general|obc|sc|st|ews`, blood_group, address fields, status `active|detained|passed_out|dropped|tc_issued`)
- `guardians` (user_id, name, relation, phone, email, occupation)
- `guardian_student` (guardian_id, student_id, is_primary; unique pair)
- `student_enrollments` (student_id, academic_year_id, semester_id, division_id, status; **unique(student_id, academic_year_id, semester_id)**) — history of promotion

### 6.4 Admissions
- `admissions` (application_no unique, academic_year_id, course_id, applicant fields, category, previous_marks, status `submitted|under_review|documents_pending|approved|rejected|waitlisted`, reviewed_by, reviewed_at, remarks, student_id nullable)
- `admission_documents` (admission_id, type, upload_id, verified_by, verified_at, status)

### 6.5 Timetable & Attendance
- `periods` (name, start_time, end_time, is_break)
- `rooms` (name, type, capacity)
- `timetable_entries` (academic_year_id, semester_id, division_id, batch_id nullable, day_of_week 1–6, period_id, subject_allocation_id, room_id, effective_from, effective_to)
  - **unique** (academic_year_id, day_of_week, period_id, faculty_id) and (…, room_id) — a faculty or a room can't be in two places. Division/batch overlap validated in `TimetableService` (a whole-division entry conflicts with any batch entry of the same slot).
- `attendance_sessions` (timetable_entry_id nullable, subject_allocation_id, division_id, batch_id nullable, date, period_id, marked_by faculty_id, status `open|locked`, locked_at, is_extra bool, topic, **unique(subject_allocation_id, division_id, batch_id, date, period_id)**)
- `attendance_records` (session_id, student_id, status `present|absent|late|leave`, remarks; **unique(session_id, student_id)**)
- `attendance_overrides` (record_id, old_status, new_status, reason, changed_by) — audit of post-lock edits
- `leave_requests` (student_id, from_date, to_date, type `medical|personal|event|other`, reason, attachment_id, status `pending|approved|rejected|cancelled`, decided_by, decided_at, decision_remarks)
- `attendance_alert_logs` (student_id, subject_id nullable, percent, sent_at, channel) — prevents duplicate alerts

### 6.6 Fees
- `fee_heads` (name `Tuition|Exam|Library|Lab|Transport`, is_refundable)
- `fee_structures` (academic_year_id, course_id, semester_id nullable, category nullable, name, due_policy json) 
- `fee_structure_items` (fee_structure_id, fee_head_id, amount_paise)
- `fee_installment_templates` (fee_structure_id, sequence, percent or amount_paise, due_date)
- `student_fees` / invoices (student_id, academic_year_id, fee_structure_id, invoice_no unique, gross_paise, concession_paise, net_paise, paid_paise, status `pending|partial|paid|overdue|cancelled`)
- `student_fee_items` (student_fee_id, fee_head_id, amount_paise)
- `fee_installments` (student_fee_id, sequence, due_date, amount_paise, paid_paise, fine_paise, status)
- `concessions` (student_id, type `scholarship|waiver|sibling`, amount_paise or percent, status `requested|approved|rejected`, approved_by, reason)
- `payments` (student_fee_id, mode `cash|cheque|dd|online|upi`, amount_paise, status `initiated|captured|failed|refunded`, razorpay_order_id, razorpay_payment_id **unique nullable**, razorpay_signature, collected_by, paid_at, reference_no)
- `payment_allocations` (payment_id, fee_installment_id, amount_paise, fine_paise) — which installment each payment cleared
- `receipts` (receipt_no unique per fiscal year, payment_id unique, pdf_upload_id, issued_at)
- `refunds` (payment_id, amount_paise, reason, status, approved_by)
- `webhook_events` (provider, event_id **unique**, payload json, processed_at) — idempotency

### 6.7 Exams & Results
- `exams` (academic_year_id, semester_id, name, type `internal|external|practical|supplementary`, start_date, end_date, status `draft|scheduled|marks_entry|verification|published`)
- `exam_schedules` (exam_id, subject_id, date, start_time, end_time, room_id, max_marks)
- `marks` (exam_schedule_id or (exam_id, subject_id), student_id, internal_marks decimal, external_marks decimal, is_absent bool, status `draft|submitted|verified|published`, entered_by, verified_by, **unique(exam_id, subject_id, student_id)**)
- `mark_revisions` (mark_id, old_values json, new_values json, reason, changed_by) — revaluation/audit
- `results` (student_id, exam_id/semester_id, total_marks, percentage, sgpa, result_status `pass|fail|atkt|absent|withheld`, backlog_count, published_at; unique(student_id, semester_id, exam_id))
- `result_subjects` (result_id, subject_id, internal, external, total, grade, grade_point, credits_earned, is_pass, attempt_no)
- `cgpa_snapshots` (student_id, semester_id, cgpa, total_credits)
- `hall_tickets` (student_id, exam_id, ticket_no unique)
- `revaluation_requests` (student_id, subject_id, exam_id, fee_payment_id, status)

### 6.8 Communication & content
- `notices` (title, body, audience_type `all|role|department|course|division`, audience_ids json, attachment_id, publish_at, expires_at, is_pinned, created_by)
- `notice_reads` (notice_id, user_id, read_at)
- `assignments` (subject_allocation_id, title, description, due_at, max_marks, attachment_id, allow_late bool)
- `assignment_submissions` (assignment_id, student_id, upload_id, submitted_at, is_late, marks, feedback; unique pair)
- `study_materials` (subject_id, title, upload_id, uploaded_by)
- `certificate_requests` (student_id, type `bonafide|character|tc|marksheet_copy`, purpose, status `requested|approved|rejected|issued`, certificate_no unique, issued_at, pdf_upload_id, verification_token unique)
- `events` (title, date, description) — calendar

### 6.9 Optional Library
- `books`, `book_copies`, `book_issues` (member user_id, issued_at, due_at, returned_at, fine_paise)

### 6.10 Required indexes (examples)
`attendance_records(student_id, session_id)`, `attendance_sessions(date, division_id)`, `payments(student_fee_id, status)`, `fee_installments(due_date, status)`, `marks(student_id, exam_id)`, `students(division_id, status)`, `notices(publish_at)`.

---

