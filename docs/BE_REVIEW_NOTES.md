# BE Review Notes

> **Purpose:** Findings from a docs-vs-code audit that should NOT be silently
> fixed in the documentation, because the *code* (not the doc) appears to be
> the thing that needs a decision or a follow-up change. Each entry is either
> a convention violation (code deviates from a documented architectural rule)
> or an item needing a maintainer decision (doc and code disagree and it's
> unclear which one is "correct").

---

## [Severity: high] Service-calling-Service: OrderService → CartService

- File: src/app/Services/OrderService.php:28,50,88
- Convention violated: 03-architecture.md § Service ("Service không gọi Service khác trực tiếp — refactor chung thành Action nếu cần reuse.") / codebase-guide.md § Layer Rules (Service "Không làm: Gọi Service khác").
- Issue: `OrderService` injects `CartService` in its constructor and calls `$this->cartService->show($user)` and `$this->cartService->clearAfterCheckout($cart)` directly from `create()`.
- Suggested fix direction: Extract the cart-read and cart-clear logic into shared Actions (e.g. `GetUserCart`, `ClearCart`) that both `OrderService` and `CartService` depend on instead of one Service calling the other.

## [Severity: high] Service-calling-Service: RoomSceneService → CartService + OrderService

- File: src/app/Services/RoomSceneService.php:141-155
- Convention violated: 03-architecture.md § Service ("Service không gọi Service khác trực tiếp — refactor chung thành Action nếu cần reuse.") / codebase-guide.md § Layer Rules (Service "Không làm: Gọi Service khác").
- Issue: `RoomSceneService::convertToOrder()` injects both `CartService` and `OrderService` and calls `cartService->show()`, `cartService->clearAfterCheckout()`, `cartService->addItem()` (in a loop), then `orderService->create()`.
- Suggested fix direction: Extract a shared Action (e.g. `ReplaceCartItems` / `BuildOrderFromItems`) that both `RoomSceneService` and `OrderService`/`CartService` can call, removing the cross-Service dependencies.

## [Severity: medium] Controller runs a direct Eloquent query: Admin/ProductController::index()

- File: src/app/Http/Controllers/Admin/ProductController.php (`index()`)
- Convention violated: 03-architecture.md § Controller ("KHÔNG có if, loop xử lý data, query Eloquent trực tiếp, gọi external API trong Controller.") / codebase-guide.md § Layer Rules (Controller "Không làm: Business logic, DB queries, external calls").
- Issue: `index()` builds and executes `Product::with(['category','variants'])->latest()->paginate(20)` directly in the controller instead of delegating to a Service.
- Suggested fix direction: Move the query into a Service method (e.g. `ProductService::listForAdmin()`) and have the controller call it and wrap the result in a Resource.

## [Severity: medium] Controller runs a direct Eloquent query: Admin/OrderController::index()

- File: src/app/Http/Controllers/Admin/OrderController.php:26-29
- Convention violated: 03-architecture.md § Controller ("KHÔNG có if, loop xử lý data, query Eloquent trực tiếp, gọi external API trong Controller.") / codebase-guide.md § Layer Rules (Controller "Không làm: Business logic, DB queries, external calls").
- Issue: `index()` builds and executes `Order::with(['user:id,name,email', 'items'])->when($request->query('status'), ...)->latest()->paginate(20)` directly in the controller instead of delegating to a Service.
- Suggested fix direction: Move the filtered/paginated query into `OrderService` (e.g. `listForAdmin(?string $status)`) and have the controller call it.

## [Severity: high] Policies are defined but never invoked via `$this->authorize()`

- File: src/app/Policies/** (all policy classes); e.g. src/app/Http/Controllers/RoomSceneController.php (show/update/destroy/share/convertToOrder)
- Convention violated: 03-architecture.md § Authentication & Authorization ("Policy — fine-grained... Dùng `$this->authorize('update', $order)` trong Controller.") / codebase-guide.md § Directory Tree ("Policies/ ← Resource ownership checks. Dùng $this->authorize() trong Controller.").
- Issue: No controller calls `$this->authorize(...)`. Ownership checks for "own" resources (room scenes, addresses, orders, etc.) are instead enforced ad hoc via manual query scoping, e.g. `$request->user()->roomScenes()->find($id)` returning a hand-rolled `NOT_FOUND` JSON response.
- Suggested fix direction: Either wire the existing Policy classes into the relevant Controller actions via `$this->authorize()`, or update 03-architecture.md / codebase-guide.md to document query-scoping as the chosen ownership-enforcement pattern and clarify what the Policy classes are for.

## [Severity: medium] Admin/CategoryController validates inline instead of via FormRequest

- File: src/app/Http/Controllers/Admin/CategoryController.php (`store()`, `update()`)
- Convention violated: codebase-guide.md § Directory Tree ("Requests/ ← FormRequest per domain. Validation + authorization.") / 03-architecture.md § Controller ("1. Accept FormRequest (validation đã chạy auto).").
- Issue: `store()` and `update()` call `$request->validate([...])` inline rather than accepting a dedicated `FormRequest` class.
- Suggested fix direction: Extract `StoreCategoryRequest` / `UpdateCategoryRequest` FormRequest classes under `app/Http/Requests/Admin/Category/` and type-hint them in the controller methods.

---

## Needs Maintainer Decision

### 1. `apiResource` registers a `show` route for Admin categories/products with no controller method

- **Variant A (code):** `Route::apiResource('categories', AdminCategoryController::class)` and `Route::apiResource('products', AdminProductController::class)` (src/routes/api.php:94,97) register all 5 REST routes including `GET /api/admin/{categories|products}/{id}`, but neither `AdminCategoryController` nor `AdminProductController` implements `show()` — calling that route would error at runtime.
- **Variant B (doc + pattern):** docs/06-api.md's Admin endpoint matrix does not list `GET /api/admin/categories/{id}` or `GET /api/admin/products/{id}`, and `Route::apiResource('vouchers', AdminVoucherController::class)` (src/routes/api.php:121) pairs a full apiResource with a controller that *does* implement `show()` (src/app/Http/Controllers/Admin/VoucherController.php).
- Files: src/routes/api.php:94,97,121; src/app/Http/Controllers/Admin/CategoryController.php; src/app/Http/Controllers/Admin/ProductController.php; src/app/Http/Controllers/Admin/VoucherController.php; docs/06-api.md (Admin endpoint matrix).
- Decision needed: add `show()` to the Category/Product admin controllers (for consistency with Vouchers), or add `->except(['show'])` to those two `apiResource()` calls to match the documented contract.

### 2. Refund flow: documented async multi-step pipeline vs. actual synchronous implementation

- **Variant A (doc):** docs/12-payment.md § "PayOS flow (manual)" / "Stripe flow (programmatic)" describe a separate `refunds` table with `status='pending_manual'`/`'pending'`, an admin confirm endpoint `PATCH /api/admin/refunds/{id}/confirm`, and a `ProcessStripeRefund` job.
- **Variant B (code):** `PaymentService::refund()` (src/app/Services/PaymentService.php:102-157) does everything synchronously in one transaction: calls `$gateway->refund()` (which is unimplemented/returns `false` for PayOS — src/app/Services/Payment/PayOsGateway.php:75-79) and updates the existing `payments` row's `status`/`refunded_amount` directly. No `refunds` table, confirm endpoint, or job exists anywhere in `src/app`.
- This ties directly to the still-open `docs/decisions-pending.md` P1 item #5 "Refund UX for PayOS" (option A — the 2-step async flow — is *recommended* but not marked closed/implemented).
- Files: docs/12-payment.md ("PayOS flow (manual)" / "Stripe flow (programmatic)" sections); docs/decisions-pending.md (P1 #5); src/app/Services/PaymentService.php:102-157; src/app/Services/Payment/PayOsGateway.php:75-79.
- Decision needed: implement the documented async flow (and close decision #5 as option A), or rewrite docs/12-payment.md's refund-flow sections to describe the current synchronous design and re-scope/re-word decision #5.

### 3. Payment-session gateway selection: P0 decision #2 looks already implemented

- **Variant A (doc):** docs/decisions-pending.md P0 item #2 "Default gateway at checkout" lists options A/B/C as still open and says it "Blocks `POST /orders/{id}/payment-session` endpoint contract with frontend."
- **Variant B (code):** `src/app/Http/Requests/Payment/CreatePaymentSessionRequest.php` already requires a `gateway` field (`required|string|in:payos,stripe`) plus `return_url` — i.e. option A ("user picks manually at checkout") appears to already be the implemented contract.
- Files: docs/decisions-pending.md (P0 #2); src/app/Http/Requests/Payment/CreatePaymentSessionRequest.php.
- Decision needed: confirm option A and move item #2 to the "Closed decisions" table (with the implementing commit), or clarify what additional default-routing behavior is still pending beyond the explicit `gateway` field.
