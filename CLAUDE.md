# College ERP (Laravel)
Stack: Laravel, PHP 8.3, MySQL, Livewire, Tailwind, Pest.

**Context:** For each phase, read only the files you need from `docs/roadmap/` (always `00-protocol.md` + `14-phases.md` + `PROGRESS.md`, then the relevant sections). Do not read the full `roadmap.md`.

- Build one phase at a time; the next phase starts only when acceptance criteria pass and tests are green.
- Don't invent requirements: take the safest default and record it in `docs/DECISIONS.md`.
- Business logic goes only in Services/Actions, never in controllers, Livewire or Blade.
- Reuse before writing (`03-architecture.md` §3.4); refactor duplicate logic.
- Every feature needs Pest tests: happy, validation, authorization, edge cases.
- Multi-table writes go in `DB::transaction()`. Money is integer paise (`Money` cast), never float.
- Enums for every status/type; FormRequests + Policies; use `$request->validated()`.
- No N+1: eager loading + `preventLazyLoading` in non-production.
- Before committing: `composer lint`, `composer analyse`, `php artisan test`, all green.
- Conventional Commits. No new dependencies without an entry in `DECISIONS.md`.
- Every task must meet the Definition of Done (`16-dod.md`); update `PROGRESS.md` after each task.
