## 0. AI Working Protocol (READ FIRST)

These rules apply to every AI session working on this repo.

1. **Build one phase at a time** (Section 14). Never start Phase N+1 until Phase N's acceptance criteria pass and tests are green.
2. **Before writing code in a session**, read: this file, `PROGRESS.md` (create it in Phase 0; update after every task), and the files you will touch.
3. **Never invent requirements.** If something is ambiguous, pick the safest default documented here and record the decision in `docs/DECISIONS.md`.
4. **Business logic lives in Services/Actions, never in controllers, Livewire views or Blade.** (Section 3.)
5. **Reuse before writing.** Check the Reusability Catalogue (3.4). If a similar thing exists, extend it. If you write the same logic twice, refactor into a shared class.
6. **Every feature ships with tests** (Pest): happy path, validation failure, authorization failure, and edge cases listed in the module.
7. **Every state-changing operation** that touches more than one table runs inside `DB::transaction()`.
8. **Money is stored as integer paise** (`bigint`), never float. Use the `Money` cast / value object everywhere.
9. **Use Enums** (PHP 8.1+ backed enums) for every status/type column. No magic strings.
10. **Use Form Requests** for all validation and **Policies** for all authorization. Never trust `request()->all()`; use `$request->validated()`.
11. **No N+1 queries.** Use eager loading; add `Model::preventLazyLoading(! app()->isProduction())` in `AppServiceProvider`.
12. **Run before every commit:** `composer lint` (Pint), `composer analyse` (Larastan level 6+), `php artisan test`. All must pass.
13. **Commit style:** Conventional Commits (`feat(attendance): ...`, `fix(fees): ...`, `test(results): ...`).
14. **Do not add dependencies** beyond Section 2 without recording why in `docs/DECISIONS.md`.
15. **Definition of Done** (Section 16) must be satisfied for each task.

**Session prompt template** (copy for each phase):

```
Read roadmap.md and PROGRESS.md. We are building Phase <N>: <name>.
Implement every task of the phase, following Section 0 rules and Section 3 architecture.
Write Pest tests for each task. When finished: run lint, analyse and tests,
update PROGRESS.md, and list any decisions made in docs/DECISIONS.md.
Do not start the next phase.
```

---

