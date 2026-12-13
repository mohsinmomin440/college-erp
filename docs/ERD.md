# College ERP — Entity Relationship Diagram (ERD)

The schema consists of 77 MySQL tables (across 24 migration files in `database/migrations/`), grouped below by domain module. History-bearing foreign keys use `restrictOnDelete()`, pure child collections (semesters, batches, structure items, receipt allocations) use `cascadeOnDelete()`, and generated columns enforce uniqueness across nullable scope fields (`academic_years.current_marker`, `subject_allocations.batch_key`, `fee_structures.semester_key`/`category_key`, `attendance_sessions.batch_key`, `receipts.payment_receipt_key`).

---

## 1. Identity, RBAC & Staff

```mermaid
erDiagram
    users ||--o{ password_histories : logs
    users ||--o{ personal_access_tokens : holds
    users ||--o| faculties : "faculty profile"
    users ||--o| staff_profiles : "staff profile"
    users ||--o| guardians : "guardian login"
    users }o--o{ roles : "model_has_roles"
    roles }o--o{ permissions : "role_has_permissions"
    departments ||--o{ faculties : employs
    faculties |o--o| departments : "hod_faculty_id"

    users {
        bigint id PK
        string name
        string email UK
        string phone UK
        string login_id UK
        string status
        string locale
        boolean must_change_password
        timestamp two_factor_confirmed_at
        json notification_settings
    }
    departments {
        bigint id PK
        string name
        string code UK
        bigint hod_faculty_id FK
        boolean is_active
    }
    faculties {
        bigint id PK
        bigint user_id FK
        string employee_code UK
        bigint department_id FK
        string designation
        string status
    }
    staff_profiles {
        bigint id PK
        bigint user_id FK
        string employee_code UK
        string designation
    }
```

---

## 2. Academic Setup & Calendar

```mermaid
erDiagram
    departments ||--o{ courses : offers
    courses ||--o{ semesters : contains
    courses ||--o{ subjects : defines
    semesters ||--o{ subjects : schedules
    academic_years ||--o{ divisions : runs
    courses ||--o{ divisions : splits
    semesters ||--o{ divisions : groups
    divisions ||--o{ batches : subdivides
    academic_years ||--o{ subject_allocations : "year scope"
    subjects ||--o{ subject_allocations : assigned
    divisions ||--o{ subject_allocations : taught
    batches |o--o{ subject_allocations : "optional practical"
    faculties ||--o{ subject_allocations : teaches
    academic_years ||--o{ holidays : observes

    academic_years {
        bigint id PK
        string name UK
        date start_date
        date end_date
        boolean is_current
        boolean current_marker UK
    }
    divisions {
        bigint id PK
        bigint course_id FK
        bigint semester_id FK
        bigint academic_year_id FK
        string name
        int capacity
    }
    batches {
        bigint id PK
        bigint division_id FK
        string name
        boolean is_active
    }
    subject_allocations {
        bigint id PK
        bigint academic_year_id FK
        bigint subject_id FK
        bigint division_id FK
        bigint batch_id FK
        bigint faculty_id FK
        bigint batch_key
    }
    periods {
        bigint id PK
        string name UK
        time start_time
        time end_time
        boolean is_break
    }
    rooms {
        bigint id PK
        string name UK
        string type
        int capacity
    }
    grade_scales {
        bigint id PK
        decimal min_percent
        decimal max_percent
        string grade UK
        decimal grade_point
        boolean is_pass
    }
```

---

## 3. Admissions, Students & Guardians

```mermaid
erDiagram
    academic_years ||--o{ admissions : receives
    courses ||--o{ admissions : targets
    admissions ||--o{ admission_documents : includes
    uploads ||--o{ admission_documents : stores
    admissions |o--o| students : produces
    users ||--|| students : account
    courses ||--o{ students : enrolled_in
    semesters ||--o{ students : current_semester
    divisions |o--o{ students : current_division
    academic_years ||--o{ students : admission_year
    uploads |o--o| students : photo
    students ||--o{ student_enrollments : history
    academic_years ||--o{ student_enrollments : year
    semesters ||--o{ student_enrollments : semester
    divisions ||--o{ student_enrollments : division
    students }o--o{ batches : "student_batches (<=1 per div)"
    guardians }o--o{ students : "guardian_student"

    admissions {
        bigint id PK
        string application_no UK
        bigint academic_year_id FK
        bigint course_id FK
        bigint student_id FK
        string status
    }
    students {
        bigint id PK
        bigint user_id FK
        string enrollment_no UK
        bigint admission_id FK
        bigint course_id FK
        bigint current_semester_id FK
        bigint division_id FK
        bigint academic_year_id FK
        string category
        string status
    }
    guardians {
        bigint id PK
        bigint user_id FK
        string name
        string relation
        string phone UK
    }
```

---

## 4. Timetable, Attendance & Student Leave

```mermaid
erDiagram
    subject_allocations ||--o{ timetable_entries : schedules
    periods ||--o{ timetable_entries : slot
    rooms |o--o{ timetable_entries : room
    faculties ||--o{ timetable_entries : assigned_faculty
    timetable_entries |o--o{ attendance_sessions : opens
    subject_allocations ||--o{ attendance_sessions : tracks
    divisions ||--o{ attendance_sessions : division
    batches |o--o{ attendance_sessions : "optional batch"
    periods ||--o{ attendance_sessions : period
    faculties ||--o{ attendance_sessions : marked_by
    attendance_sessions ||--o{ attendance_records : contains
    students ||--o{ attendance_records : status
    attendance_records ||--o{ attendance_overrides : audit_trail
    students ||--o{ leave_requests : submits
    uploads |o--o{ leave_requests : attachment
    students ||--o{ attendance_alert_logs : alerts

    attendance_sessions {
        bigint id PK
        bigint timetable_entry_id FK
        bigint subject_allocation_id FK
        bigint division_id FK
        bigint batch_id FK
        bigint batch_key
        date date
        bigint period_id FK
        string status
        timestamp submitted_at
        timestamp locked_at
    }
    attendance_records {
        bigint id PK
        bigint session_id FK
        bigint student_id FK
        string status
        boolean via_qr
    }
    leave_requests {
        bigint id PK
        bigint student_id FK
        date from_date
        date to_date
        string type
        string status
        bigint decided_by FK
    }
```

---

## 5. Fees, Payments & Receipts

```mermaid
erDiagram
    academic_years ||--o{ fee_structures : defines
    courses ||--o{ fee_structures : applies
    fee_structures ||--o{ fee_structure_items : lines
    fee_heads ||--o{ fee_structure_items : categorized
    fee_structures ||--o{ fee_installment_templates : schedule
    students ||--o{ student_fees : billed
    fee_structures ||--o{ student_fees : based_on
    student_fees ||--o{ student_fee_items : items
    student_fees ||--o{ fee_installments : installments
    students ||--o{ concessions : granted
    student_fees |o--o{ concessions : applied_to
    student_fees ||--o{ payments : collects
    students ||--o{ payments : pays
    payments ||--o{ payment_allocations : settles
    fee_installments ||--o{ payment_allocations : allocates
    payments ||--o{ refunds : reverses
    payments ||--o{ receipts : issues
    refunds |o--o| receipts : credit_note

    student_fees {
        bigint id PK
        bigint student_id FK
        bigint academic_year_id FK
        bigint fee_structure_id FK
        string invoice_no UK
        bigint gross_paise
        bigint concession_paise
        bigint net_paise
        bigint paid_paise
        string status
    }
    payments {
        bigint id PK
        bigint student_fee_id FK
        bigint student_id FK
        string mode
        bigint amount_paise
        bigint refunded_paise
        string status
        string reference_no UK
        string razorpay_order_id UK
        string razorpay_payment_id UK
    }
    receipts {
        bigint id PK
        string receipt_no UK
        string type
        bigint payment_id FK
        bigint refund_id FK
        bigint amount_paise
        bigint payment_receipt_key UK
    }
```

---

## 6. Exams, Marks, Results & Certificates

```mermaid
erDiagram
    academic_years ||--o{ exams : conducts
    semesters ||--o{ exams : targets
    exams ||--o{ exam_schedules : timetable
    subjects ||--o{ exam_schedules : paper
    rooms |o--o{ exam_schedules : venue
    exams ||--o{ hall_tickets : issues
    students ||--o{ hall_tickets : receives
    exams ||--o{ mark_sheets : opens
    subjects ||--o{ mark_sheets : subject
    divisions ||--o{ mark_sheets : division
    mark_sheets ||--o{ marks : records
    students ||--o{ marks : scored
    marks ||--o{ mark_revisions : audit
    exams ||--o{ results : publishes
    students ||--o{ results : earns
    results ||--o{ result_subjects : breakdown
    students ||--o{ cgpa_snapshots : tracks
    results ||--o{ revaluation_requests : appeals
    students ||--o{ certificate_requests : requests
    uploads |o--o{ certificate_requests : frozen_pdf
    results |o--o{ certificate_requests : attempt_cert

    results {
        bigint id PK
        bigint student_id FK
        bigint exam_id FK
        bigint semester_id FK
        decimal total_marks
        int max_marks
        decimal percentage
        decimal sgpa
        string result_status
        int backlog_count
        timestamp published_at
        string verification_id UK
    }
    certificate_requests {
        bigint id PK
        bigint student_id FK
        string type
        string status
        string certificate_no UK
        int copy_no
        bigint pdf_upload_id FK
        string verification_id UK
    }
```

---

## 7. Communication, LMS & Operations

```mermaid
erDiagram
    users ||--o{ notices : publishes
    uploads |o--o{ notices : attachment
    notices ||--o{ notice_reads : read_receipts
    users ||--o{ notice_reads : reads
    subject_allocations ||--o{ assignments : assigns
    uploads |o--o{ assignments : attachment
    assignments ||--o{ assignment_submissions : collects
    students ||--o{ assignment_submissions : submits
    uploads ||--|| assignment_submissions : file
    subjects ||--o{ study_materials : shares
    academic_years ||--o{ study_materials : year
    uploads ||--|| study_materials : material_file

    settings {
        bigint id PK
        string key UK
        json value
        string group
    }
    number_sequences {
        bigint id PK
        string key
        string scope
        bigint last_number
    }
    activity_log {
        bigint id PK
        string log_name
        string event
        string subject_type
        bigint subject_id
        string causer_type
        bigint causer_id
        json properties
    }
```

> Additional framework/infrastructure tables present in MySQL: `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`, `notifications`, `password_reset_tokens`, `sessions`, `webhook_events`, `model_has_permissions`, `uploads`.
