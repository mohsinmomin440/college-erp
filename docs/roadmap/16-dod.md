## 16. Definition of Done

A task is done only when **all** are true:
- [ ] Meets the module's Rules and handles listed Edge cases
- [ ] Logic in Service/Action (no business logic in controller/Blade/Livewire view)
- [ ] FormRequest/Form Object validation + Policy authorization implemented
- [ ] Multi-table writes wrapped in transactions; unique constraints present
- [ ] Reusable components used (no copy-pasted logic)
- [ ] Pest tests written and passing (happy, validation, authorization, edge)
- [ ] Pint + Larastan clean; no N+1 (lazy-loading prevention doesn't throw)
- [ ] UI has loading/empty/error/success states and works on mobile width
- [ ] Audit log / notifications wired where the module requires
- [ ] `PROGRESS.md` updated; decisions recorded in `docs/DECISIONS.md`

---

