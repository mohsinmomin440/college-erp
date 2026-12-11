## 15. Documentation & Viva Preparation

**Deliverables:** `README.md` (setup, demo logins, architecture summary), `docs/ERD.md` (Mermaid ER diagram), `docs/API.md`, `docs/USER_MANUAL.md` (role-wise with screenshots), `docs/DECISIONS.md`, test report (coverage screenshot), demo video script.

**Likely viva questions — be ready:**
1. Why Service/Action layer instead of fat controllers? (testability, reuse, single responsibility)
2. How do you prevent two users from creating a conflicting timetable slot or paying twice? (unique indexes, transactions, row locks, idempotency)
3. Why store money as integer paise? (floating-point errors)
4. How is a student's data protected from other students/parents? (Policies, `visibleTo` scopes, tests)
5. How does the Razorpay flow ensure the amount can't be tampered? (server-side amount, signature verify, webhook)
6. How are SGPA/CGPA calculated? (formula in Module 11)
7. What runs in background and why? (queues: PDFs, mail/SMS, result processing; scheduler: fines, alerts)
8. How would you scale this? (Redis, read replicas, queue workers, caching, indexing, chunked jobs)
9. How do you audit sensitive changes? (activitylog + override/revision tables)
10. What would you add next? (multi-college tenancy, mobile app on the API, biometric/face attendance integration)

---

