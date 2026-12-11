## 2. Tech Stack & Packages

### 2.1 Core
| Layer | Choice |
|---|---|
| Language | PHP 8.3+ |
| Framework | Laravel (latest stable) |
| Database | MySQL 8 (InnoDB, utf8mb4) |
| Cache / Queue / Session | Redis (fallback: `database` driver for local dev) |
| Frontend | **Blade + Livewire 3 + Alpine.js (bundled with Livewire) + Tailwind CSS** |
| Charts | Chart.js (small JS init only; all data prepared in PHP) |
| PDF | barryvdh/laravel-dompdf |
| Excel | maatwebsite/excel |
| Payments | razorpay/razorpay (test mode) |
| QR | simplesoftwareio/simple-qrcode |
| Auth scaffolding | Laravel Breeze (Livewire stack) or the official Livewire starter kit |
| API auth | Laravel Sanctum |
| RBAC | spatie/laravel-permission |
| Audit | spatie/laravel-activitylog |
| Tests | Pest + pest-plugin-laravel + pest-plugin-livewire |
| Quality | Laravel Pint, Larastan (PHPStan), Rector (optional) |
| Dev tools | Laravel Telescope or Debugbar (dev only), Laravel Sail/Docker |

### 2.2 Optional
- `spatie/laravel-backup` (DB backups), `spatie/laravel-medialibrary` (uploads), `laravel/pulse` (monitoring), `laravel/scout` (search; skip in v1).

### 2.3 Keeping PHP at 60–65% of repo language stats
GitHub counts **Blade** as a separate language. To keep PHP dominant:
- Put logic in PHP classes: Services, Actions, Livewire classes, Policies, Form Requests, Enums, DTOs, Jobs, Notifications, Exports, Tests, Seeders, Factories, Migrations.
- Keep Blade files thin: use class-based Blade components and Livewire components; no logic in Blade.
- Write **extensive Pest tests, factories and seeders** (all PHP).
- Use Tailwind via Vite but **do not commit** `node_modules`, `vendor`, `public/build`, `storage`.
- Keep custom JavaScript minimal (< 150 lines total: Chart.js init + QR scanner helper).
- Do not commit third-party JS/CSS libraries; load Chart.js/QR scanner from a CDN or npm.
- Optionally add `.gitattributes` entries (`public/build/* linguist-generated`, `*.min.js linguist-vendored`) so generated/vendored files are excluded from stats.

---

