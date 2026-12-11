### Appendix A — Enum reference (create in `app/Enums`)
`UserStatus {Invited, Active, Inactive, Suspended}` • `AttendanceStatus {Present, Absent, Late, Leave}` • `SessionStatus {Open, Locked}` • `LeaveStatus {Pending, Approved, Rejected, Cancelled}` • `AdmissionStatus {Submitted, UnderReview, DocumentsPending, Approved, Rejected, Waitlisted}` • `StudentStatus {Active, Detained, PassedOut, Dropped, TcIssued}` • `FeeStatus {Pending, Partial, Paid, Overdue, Cancelled}` • `PaymentMode {Cash, Cheque, Dd, Upi, Online}` • `PaymentStatus {Initiated, Captured, Failed, Refunded}` • `ExamType {Internal, External, Practical, Supplementary}` • `ExamStatus {Draft, Scheduled, MarksEntry, Verification, Published}` • `MarkStatus {Draft, Submitted, Returned, Verified, Published}` • `ResultStatus {Pass, Fail, Atkt, Absent, Withheld}` • `CertificateType {Bonafide, Character, Tc, MarksheetCopy}` • `AudienceType {All, Role, Department, Course, Division}`

### Appendix B — Default settings (`config/erp.php`, overridable in Settings UI)
```php
return [
    'attendance' => ['min_percent' => 75, 'warn_buffer' => 5, 'edit_window_hours' => 48,
                     'leave_counts_as_present' => true, 'late_counts_as_present' => true,
                     'alert_cooldown_days' => 7, 'qr_token_ttl_seconds' => 60],
    'fees'       => ['fine_per_day_paise' => 1000, 'grace_days' => 3, 'max_fine_paise' => 500000,
                     'reminder_days_before' => 3],
    'exams'      => ['atkt_limit' => 2, 'block_hall_ticket_if_defaulter' => true],
    'leave'      => ['backdate_days' => 7],
    'risk'       => ['attendance' => 40, 'failed_subject' => 30, 'fee_overdue' => 20, 'pending_assignments' => 10,
                     'high' => 50, 'medium' => 30],
    'grades'     => [ // percent_min => [grade, points]
        90 => ['O', 10], 80 => ['A+', 9], 70 => ['A', 8], 60 => ['B+', 7],
        55 => ['B', 6], 50 => ['C', 5], 40 => ['P', 4], 0 => ['F', 0],
    ],
    'timezone' => 'Asia/Kolkata',
];
```

### Appendix C — Sample golden test (SGPA)
Semester with 3 subjects: S1 (4 credits, grade A+, 9), S2 (3 credits, grade B, 6), S3 (3 credits, **F**, 0).
`SGPA = (4×9 + 3×6 + 3×0) / (4+3+3) = 54 / 10 = 5.40`; result = `atkt` (1 failure ≤ limit 2). Credits earned = 7.

### Appendix D — Sample golden test (fee allocation)
Installments: #1 ₹25,000 due 01-Jul (paid ₹0, fine ₹500), #2 ₹25,000 due 01-Jan. Payment ₹26,000 → fine ₹500 → #1 principal ₹25,000 → ₹500 to #2. Result: #1 `paid`, #2 `partial` (₹24,500 left). Overpayment of ₹60,000 on a ₹50,500 outstanding → rejected.

---
*End of roadmap. Build phase by phase, keep tests green, and keep this file updated if decisions change.*
