## 10. Security Checklist

- [x] CSRF on all web forms (Livewire handles); webhook exempt + signature verified
- [x] XSS: escape output (`{{ }}`); never `{!! !!}` with user input; sanitize rich-text notices (HTMLPurifier or restrict to plain text + Markdown)
- [x] SQL injection: Eloquent/query builder bindings only; no raw string concatenation
- [x] Mass assignment: `$fillable` explicit on every model (no `$guarded = []`)
- [x] IDOR: every route with an id is protected by Policy + `visibleTo` scope (tests prove it)
- [x] Authorization on Livewire actions (Livewire public methods are endpoints!) — call `$this->authorize()` in each action; lock sensitive public properties with `#[Locked]`
- [x] Passwords hashed (bcrypt/argon), password rules, rate limits, lockout, 2FA for privileged roles
- [x] Session: secure, httpOnly, SameSite=Lax, regenerate on login, invalidate on password change/deactivation
- [x] File uploads validated and stored privately; no execution of uploaded files
- [x] Razorpay secret only in `.env`; amounts always computed **server-side**, never trusted from client
- [x] HTTPS enforced in production, HSTS, security headers (CSP report-only → enforce), `APP_DEBUG=false`
- [x] Audit logs for all sensitive operations (login, role change, payment, marks edit, result publish, override)
- [x] Dependency audit in CI (`composer audit`)
- [x] Personal data: mask phone/email in lists for roles that don't need full values; student data export/delete on request process documented

---

