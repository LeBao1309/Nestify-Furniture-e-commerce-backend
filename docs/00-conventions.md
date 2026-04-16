# 00 — Conventions

> **Status:** Stable reference.
> **Last updated:** 2026-04-16
> **See also:** [`03-architecture.md`](03-architecture.md) cho layer responsibility.

---

## Naming

| Kind | Convention | Example |
|---|---|---|
| Table | `snake_case`, plural | `product_variants` |
| Column | `snake_case`, singular | `user_id`, `created_at` |
| FK column | `<table_singular>_id` | `user_id`, `variant_id` |
| Boolean column | `is_*` / `has_*` | `is_default`, `has_warranty` |
| PHP class | `PascalCase` | `OrderService`, `CreateOrderRequest` |
| PHP method | `camelCase` | `reserveInventory()` |
| PHP variable | `$camelCase` | `$orderId` |
| Route path | `kebab-case` | `/api/room-scenes` |
| Route name | `dot.case` | `orders.show` |
| Env var | `UPPER_SNAKE_CASE` | `PAYOS_CLIENT_ID` |
| Log key | `domain.action` | `order.created`, `payment.webhook.received` |

---

## Git

### Branch names

- `feat/<domain>-<short>` — new feature
- `fix/<short>` — bug fix
- `chore/<short>` — non-functional (deps, config)
- `docs/<short>` — docs only
- `refactor/<short>` — no behavior change

### Commits

[Conventional Commits](https://www.conventionalcommits.org).

```
feat(order): add voucher validation
fix(cart): race on concurrent add
chore(deps): bump laravel/pint
docs(api): expand error envelope examples
refactor(service): extract snapshot action
```

Scope = domain (e.g., `order`, `cart`, `payment`, `rag`). Subject imperative, ≤ 72 chars.

### PR

- Title = commit subject.
- Body includes: **What**, **Why**, **How tested**.
- Squash merge to `main`.
- Rebase before merge if branch lags > 10 commits behind `main`.

---

## PR checklist

Every PR must tick:

- [ ] Tests green locally (`make test`).
- [ ] Pint clean (`make lint`).
- [ ] Migrations reversible, or forward-only with rollback note in PR body.
- [ ] No PII in logs (`grep` the diff for `email`, `phone`, `password`, `token`).
- [ ] `decisions-pending.md` updated if a choice changed.
- [ ] Docs updated if public interface changed.
- [ ] No `dd()`, `dump()`, `var_dump()` left in code.

---

## Code style

- `laravel/pint` defaults. Run `make lint` before push.
- No suppressions without a `// pint:ignore` comment with reason.
- Line length ≤ 120.
- Imports: use full qualified name in one-off; `use` statement if class used ≥ 2 times.

### Comments

- Default: **write no comments**. Identifiers speak.
- Add a comment only when the *why* is non-obvious (hidden constraint, workaround, surprising behavior).
- **Never** reference task/PR/issue IDs in code (they rot; use git blame instead).
- **Never** write multi-paragraph docstrings. One short line max.

### Error messages

- **User-facing** (Resource, FormRequest `messages()`): Vietnamese.
- **Log messages / exception classes**: English (for grep + future contributors).

Example:

```php
// Log
Log::error('inventory.reservation.failed', ['variant_id' => $id, 'attempted' => $qty]);

// User-facing (lang/vi.json)
"Sản phẩm đã hết hàng hoặc không đủ số lượng."
```

---

## File organization inside `app/`

Matches `03-architecture.md` layers. Default: flat per layer. **Create a subfolder per domain when a layer has ≥ 5 classes**:

```
app/Http/Requests/Order/           # 8 classes
app/Http/Requests/Cart/            # 3 classes → can stay flat
app/Services/OrderService.php      # single file OK until ≥ 5 related files
app/Actions/Order/
    ReserveInventory.php
    ApplyVoucher.php
    SnapshotOrderData.php
```

Subfolder = domain name, singular, PascalCase.

---

## Open questions

Không có. Mọi convention trong file này là cố định; thay đổi cần PR + PR review approval.
