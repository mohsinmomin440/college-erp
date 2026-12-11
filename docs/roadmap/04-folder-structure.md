## 4. Folder Structure

```
app/
├── Actions/                 # Single-use-case classes
│   ├── Students/ (ApproveAdmissionAction, PromoteStudentsAction)
│   ├── Attendance/ (MarkAttendanceAction, LockSessionAction)
│   ├── Fees/ (GenerateInvoicesAction, RecordPaymentAction)
│   └── Results/ (ComputeResultsAction, PublishResultsAction)
├── Casts/                   # MoneyCast
├── Contracts/               # PaymentGateway, SmsGateway
├── DTOs/
├── Enums/                   # UserStatus, AttendanceStatus, LeaveStatus, PaymentStatus, ...
├── Events/ + Listeners/
├── Exceptions/Domain/
├── Exports/ + Imports/
├── Http/
│   ├── Controllers/ (Web thin controllers, Api/V1/*, PdfController, PublicVerifyController, WebhookController)
│   ├── Middleware/ (EnsurePasswordChanged, SetAcademicContext, EnsureActiveUser)
│   ├── Requests/ (per module)
│   └── Resources/
├── Jobs/
├── Livewire/
│   ├── Base/ (BaseDataTable, BaseForm)
│   ├── Admin/ Faculty/ Student/ Parent/ Accountant/ Hod/ Shared/
├── Models/ + Models/Concerns/
├── Notifications/
├── Observers/
├── Policies/
├── Providers/
├── Repositories/            # Only where queries are complex (reports)
├── Services/
│   ├── Core/ (NumberSequence, Pdf, BulkImport, Settings)
│   ├── Accounts/ (UserProvisioningService, InviteService)
│   ├── Academic/ Students/ Faculty/ Timetable/ Attendance/ Fees/ Exams/ Certificates/ Reports/
│   └── Notifications/ Sms/
├── Support/                 # Money, AcademicContext, Toast, helpers
└── View/Components/
config/erp.php               # defaults for thresholds, grades, fine, formats
database/
├── factories/ migrations/ seeders/ (RolePermissionSeeder, DemoDataSeeder, ...)
resources/views/
├── components/ layouts/ livewire/ pdf/ emails/ public/
routes/ web.php  api.php  console.php  (split by role: routes/web/admin.php etc.)
tests/ Feature/<Module>/  Unit/  Pest.php
docs/ DECISIONS.md  ERD.md  API.md  USER_MANUAL.md
docker/ Dockerfile  docker-compose.yml  nginx.conf
.github/workflows/ci.yml
PROGRESS.md  roadmap.md  README.md
```

---

