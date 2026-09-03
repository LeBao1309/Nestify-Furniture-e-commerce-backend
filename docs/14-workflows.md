# 14 — Workflow các chức năng (tài liệu học & phản biện)

> **Cách nối khi bảo vệ:** thứ tự nói/demo nằm trong
> [Kịch bản 6 thành viên](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md); thao tác UI, query key và client state nằm
> trong [FE workflow](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md). Tài liệu này giải thích
> phần server thực sự enforce: route/middleware → controller → service/action → transaction/DB.

| Mã | Hành trình | Kịch bản | Mục FE gọi sang | Mục BE hiện tại |
|---|---|---|---|---|
| `J1` | Auth và phân quyền | Chương 2, 4B | FE §1, §10–§11 | §1, §12, §13b |
| `J2` | Catalog và variant | Chương 2, 4A | FE §2–§3 | §2 |
| `J3` | Personalization | Chương 4A | FE §9b | §10b |
| `J4` | AI Chatbot | Chương 4B, 5 | FE §9 | §10 |
| `J5` | Room Planner | Chương 3, 4B, 5 | FE §10b | §9 |
| `J6` | Admin product/variant/media/model | Chương 3 | FE §10, §10c | §10d–§10e, §11.11–§11.12 |
| `J7` | Cart và voucher | Chương 2, 6 | FE §4 | §3 |
| `J8` | Checkout và create order | Chương 5–6 | FE §6.1–§6.2 | §4.1 |
| `J9` | PayOS và reconcile | Chương 5–6 | FE §6.3–§6.5 | §5 |
| `J10` | Order, cancel và inventory | Chương 5–6 | FE §7 | §4b, §13 |
| `J11` | Review và moderation | Chương 2, hậu demo | FE §8 | §8 |
| `J12` | Admin, RBAC và audit | Chương 2–3 | FE §10–§10a | §11–§12, §14 |

> Khi trả lời: bắt đầu từ trigger FE ở cột 4, đi theo operation BE ở cột 5, rồi kết bằng invariant hoặc giới hạn thật;
> không nhận UI validation/disable button là bằng chứng bảo mật hay chống concurrency.

> **Mục đích:** 1 tài liệu duy nhất mô tả **luồng end-to-end** của từng chức năng để
> teammate đọc, hiểu hệ thống, và **phản biện** (trả lời câu hỏi hội đồng).
> **Cách đọc mỗi mục:** *Actor → Entry point → Luồng qua các tầng → Side-effect/Event →
> Lỗi → **Điểm phản biện*** (vì sao thiết kế thế, câu hỏi hay bị hỏi).
> **Last updated:** 2026-07-29 (đồng bộ shell email giao dịch thương hiệu hóa; xác minh purchase lifecycle và câu hỏi phản biện) · **See also:** [`03-architecture.md`](03-architecture.md), [`06-api.md`](06-api.md), [`04-database.md`](04-database.md), [`12-payment.md`](12-payment.md), [`11-ai-rag.md`](11-ai-rag.md), [`defense-question-bank.md`](defense-question-bank.md).

---

## 0. Kiến trúc & cách 1 request chạy

4 tầng, mỗi tầng 1 trách nhiệm:

```
HTTP → Controller → Service → Action → Model/DB
         (HTTP)    (orchestrate)  (1 việc nguyên tử)
```

- **Controller:** nhận `FormRequest` (validation đã chạy), gọi 1 Service, trả `Resource`. Không có business logic.
- **Service:** điều phối 1 use-case, mở **transaction**, gọi nhiều Action + Model.
- **Action:** 1 thao tác nguyên tử tái dùng (vd `ReserveInventory`), có `execute()`.
- **Model/Resource:** Eloquent + định dạng JSON output.

**Bao bọc ngang:** Sanctum (auth bearer token) · `verified` middleware · `check.permission:<slug>` (RBAC) · Policy/ownership · `FormRequest` (validation) · exception handler render lỗi chuẩn `{error:{code,message,details}}` · Observer → Outbox/Event (side-effect).

> **Phản biện — vì sao tách 4 tầng?** Dễ test từng phần, transaction nằm đúng ở Service (khớp ranh giới nghiệp vụ), Controller mỏng nên đổi giao thức (HTTP→queue) không đụng logic. *Nợ đã biết:* vài Service còn gọi Service khác và vài Controller còn query trực tiếp — xem `internal/AI_CONTEXT.md`.

---

## 1. Tài khoản & xác thực — CHI TIẾT

> **Liên kết bảo vệ `J1`:** [Kịch bản Chương 2](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §1, §10–§11](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#1-tài-khoản--xác-thực) · Tài/BE2 ↔ FE3/FE4.

**Actor:** Guest → Customer. Sanctum personal access token (không dùng session cookie — SPA gọi API bằng Bearer token).

```mermaid
sequenceDiagram
  actor U as Guest
  participant API as Laravel
  participant Q as Queue(mail)
  participant FE as SPA verify page
  U->>API: POST /auth/register (name,email,password)
  API->>API: tạo User (email_verified_at=null) + cấp token NGAY (đăng nhập liền)
  API->>Q: sendEmailVerificationNotification (queued, best-effort)
  Q-->>U: mail chứa link FRONTEND_URL/verify-email?id=&expires=&signature=HMAC
  U->>FE: bấm link
  FE->>API: POST /auth/verify-email {id, expires, signature}
  API->>API: check expires còn hạn → hash_equals(HMAC kỳ vọng, signature) → markEmailAsVerified + event(Verified)
```

### 1.1. Đăng ký (`AuthService::register`, trong `DB::transaction`)
1. `User::create` (name/email/password **hashed** qua cast `'password'=>'hashed'`); `email_verified_at` để **null** (chưa verify).
2. Gán system role `customer` cho tài khoản mới trong cùng transaction. Để tương thích dữ liệu cũ, user `roles: []` vẫn được xem là customer; mọi user có ít nhất một role khác `customer` là staff.
3. **Cấp Sanctum token ngay** (TTL 30 ngày) → đăng ký xong **đăng nhập được liền**, nhưng bị chặn ở các route cần verify (xem 1.3).
4. Gửi mail verify **best-effort**: bọc `try/catch` NGOÀI transaction — user đã commit rồi; SMTP lỗi thì chỉ `Log::warning`, **không** rollback đăng ký. Notification `implements ShouldQueue` → đẩy vào queue, mail chậm không block response.

### 1.2. Verify email — **bằng gì & như thế nào** (câu hỏi trọng tâm) — ĐÃ VÁ 2026-07-04
- **Token = HMAC ký + có hạn** (đã thay cho `sha1(email)` cũ). Cơ chế:
  - `signature = hash_hmac('sha256', "{id}|{email}|{expires}", APP_KEY)` + mốc `expires` (TTL **60'**, hằng `VerifyEmailNotification::EXPIRY_MINUTES`). Công thức đặt 1 chỗ: **`VerifyEmailNotification::signature()`** — cả bên gửi mail lẫn bên verify dùng chung.
  - Link trỏ **trang FE** `FRONTEND_URL/verify-email?id=&expires=&signature=`. FE forward nguyên params (`Object.fromEntries` → generic) POST lên `POST /api/auth/verify-email` (**route public**, `throttle:auth`).
  - `EmailVerificationController::verify`: `findOrFail(id)` → **hết hạn?** (`expires < now`) → 403 `LINK_EXPIRED`; → tính lại HMAC kỳ vọng từ email thật của user, **`hash_equals`** (timing-safe) → sai → 403 `INVALID_LINK`; đúng & chưa verify → `markEmailAsVerified()` + `event(Verified)`. **Idempotent** (đã verify → no-op, vẫn 200).
- **Vì sao an toàn hơn bản cũ:** signature phụ thuộc **APP_KEY** (bí mật) ⇒ biết email vẫn **không tự dựng link** được; link **hết hạn 60'**. Test phủ: forge signature (sai key) → 403, expires quá khứ → 403.
- **Gửi lại:** `POST /auth/email/verification-notification` — `auth:sanctum` nhưng **KHÔNG** sau `verified` (chưa verify mới cần gửi lại), `throttle:6,1`. No-op nếu đã verify. (Link cũ theo `sha1` — nếu còn user nào giữ link cũ — sẽ 403, phải bấm gửi lại.)
- **Mail presentation:** các `MailMessage` dùng shell chung tại `resources/views/vendor/{mail,notifications}`:
  wordmark HTML không phụ thuộc tải ảnh, màu/token email-safe theo The Becoming Room, CTA + fallback URL tiếng Việt
  và footer giao dịch. Sau lỗi runtime trên iPhone Mail (CTA hiện nhưng không nhận tap), fallback
  được render bằng thẻ `<a>` HTML trực tiếp với tap target tối thiểu `44px`, thay cho Markdown lồng
  trong HTML; test `test_verification_email_has_a_tappable_fallback_link_for_mobile_mail_clients`
  khóa hợp đồng này. Verify, reset password và order confirmed có copy riêng; token, URL, queue và expiry không đổi.

### 1.3. Chốt chặn verify (`EnsureEmailVerified`, alias `verified` trong `bootstrap/app.php`)
- Middleware kiểm `request()->user()->email_verified_at`; null → **403 `FORBIDDEN` "Vui lòng xác thực email trước."**
- Gắn cho **cả nhóm route nhạy cảm** (`auth:sanctum` + `verified`): giỏ hàng, đặt hàng, review, wishlist… → user chưa verify **xem được catalog** nhưng **không mua/không tương tác tài khoản** được. AI chat là ngoại lệ public có rate limit riêng để khách vãng lai được tư vấn trước đăng nhập.

### 1.4. Đăng nhập (`AuthService::login`)
- `/auth/login` là entry point Customer; tài khoản có vai trò nhân viên bị từ chối trước khi cấp token.
- `/auth/admin/login` là entry point Staff/Admin; credentials đúng nhưng tài khoản không phải staff theo RBAC hiện hữu vẫn nhận lỗi 401 chung. Hai luồng dùng chung kiểm tra mật khẩu và phát Sanctum token; admin API vẫn kiểm permission ở từng request.
- Sai email/mật khẩu → 401. Tài khoản `Archived` (khoá) → **403 `ACCOUNT_INACTIVE`** (xem §13b).
- **Chưa verify VẪN đăng nhập được** (trả token) — để gọi resend & verify; chặn nằm ở route `verified`, không ở login.
- Xoá token cũ cùng tên trước khi cấp token mới (1 phiên/thiết-bị-loại). Rate-limit `auth` = 5/phút theo `email+ip` + 20/phút theo `ip`.
### 1.5. Quên / đặt lại mật khẩu (KHÁC verify email — cái này CÓ token ký + TTL)

**Forgot password:** `POST /auth/forgot-password` → `PasswordResetController::sendLink` → `Password::sendResetLink` (Laravel Password broker chuẩn). Gửi mail chứa token đặt lại. Không lộ email tồn tại hay không (trả 200 chung). Rate limit: `throttle:auth`.
**Reset password:** `POST /auth/reset-password {email, token, password}` → `PasswordResetController::reset` → `Password::reset` kiểm token trong bảng `password_reset_tokens`.
- **Token hết hạn sau 60'** (`config/auth.php` `passwords.users.expire=60`).
- **Throttle 60s** (`throttle:60,1` ở route).
- **Side effect:** Đặt lại xong → `$user->tokens()->delete()` (xoá toàn bộ Sanctum token) → đá mọi phiên cũ.
- **Khác với verify email:** Verify dùng HMAC stateless trên `id|email|expires` với `APP_KEY`; reset dùng token do Laravel broker phát và đối chiếu qua `password_reset_tokens`. Không dùng token/cách verify của luồng này thay cho luồng kia.
- **FE:** `ForgotPasswordPage` → form email → luôn nhận 200. `ResetPasswordPage` → đọc token từ query param → form password mới + confirm → thành công redirect `/login`.
- **Code evidence:** `PasswordResetController.php`, `config/auth.php`, route `POST /auth/forgot-password` + `POST /auth/reset-password`. Middleware: `throttle:auth`.

### 1.5a. Mời tài khoản Staff/Admin
- Actor phải có permission `manage_users`; entry `POST /api/admin/users`.
- Backend chỉ nhận `name`, `email`, `role_id`, khóa role về một role non-customer đã tồn tại và không nhận danh sách permission tùy ý.
- Tạo user với mật khẩu ngẫu nhiên chỉ lưu dạng hash, gán role, ghi `user.staff_created`, rồi gửi notification password-reset hiện hữu để nhân viên tự đặt mật khẩu.
- Email trùng bị 422 và không có `/admin/register`; promote Customer là action riêng, không nằm trong create.

### 1.6. Profile / mật khẩu
- `PATCH /auth/profile`: đổi tên; đổi mật khẩu **bắt `current_password`** (chống chiếm phiên); mật khẩu mới chỉ đổi khi có nhập.

### 1.7 GET /auth/me - Lấy thông tin người dùng hiện tại (A7)
**Trigger:** FE page load hoặc auth store hydration.
**Route:** `GET /auth/me`, middleware `auth:sanctum` + `verified`.
**Controller:** `LoginController::me` -> user->load('roles.permissions') -> UserResource.
**Response:** `{data: {id, name, email, email_verified_at, status, roles[{name, permissions[{slug}]}]}}`.
**Security:** Không serialize `password`. Token revoked/expired -> 401.
**Code evidence:** `LoginController.php:44-49`, `UserResource.php`, `User.php:44-65`.

> **Phản biện (nói thật khi bị hỏi):** (1) **Verify email dùng HMAC ký + TTL 60'** (`hash_hmac(sha256, id|email|expires, APP_KEY)`): không biết APP_KEY thì không forge được link, và link hết hạn sau 60'. *(Bản đầu dùng `sha1(email)` không ký/không hạn — đã vá 2026-07-04 vì email không bí mật thì ai cũng tự dựng được link.)* Cùng ý tưởng Laravel signed URL nhưng tự implement để hợp mô hình SPA (link về FE, FE forward params). (2) Vì sao cấp token ngay lúc đăng ký thay vì bắt verify trước? UX mượt; rủi ro chặn ở tầng route `verified` (không mua được khi chưa verify) nên vẫn an toàn nghiệp vụ. (3) Vì sao mail best-effort + queued? Đăng ký đã commit; mail hỏng không được làm hỏng việc tạo tài khoản. (4) `hash_equals` thay vì `==`? Timing-safe. (5) Token lưu **hash** phía server (Sanctum), không plaintext.

---

## 2. Catalog (duyệt sản phẩm) — CHI TIẾT TỪNG OPERATION

> **Liên kết bảo vệ `J2`:** [Kịch bản Chương 2, 4A](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §2–§3](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#2-catalog-trang-chủ--danh-mục--breadcrumb--chi-tiết) · Tài/BE2 ↔ FE1.

**Actor:** Guest+. **Entry:** `GET /products`, `GET /products/{slug}`, `GET /categories`.

### 2.1 Danh sách sản phẩm (L1) — `GET /products`

**Trigger:** `CategoryPage` load hoặc infinite scroll. **FE:** `useInfiniteProducts(filters)` → `useCursorQuery` → `catalogApi.getProducts({category, brand, woodType, priceMin, priceMax, sort, cursor, limit, search})`.

**API:** `GET /products?filter[category]=&filter[brand]=&filter[wood_type]=&filter[price_min]=&filter[price_max]=&filter[search]=&sort=&cursor=&limit=` (public, không auth).

`filter[category]` nhận slug và gom sản phẩm gắn trực tiếp vào danh mục đó cùng mọi danh mục hậu duệ. Service duyệt adjacency list `categories.parent_id` theo từng tầng rồi lọc `products.category_id IN (...)`; vì vậy chọn danh mục cha không làm mất sản phẩm đang gắn ở danh mục con/cháu. Slug không tồn tại trả collection rỗng.

**Controller:** `ProductController::index` → `ProductFilterDTO::fromRequest($request)` → `ProductService::list($dto)`.

**Service — ProductService::list (code: `ProductService.php:23-89`):**
```php
$query = Product::active()
    ->with(['category', 'variants'=>active(), 'media'=>orderBy('sort_order')->limit(1)]);

// Filter: category → whereHas('category', slug=?)
// Filter: brand → attributes @> '{"brand":...}' (JSONB containment, GIN index)
// Filter: woodType → attributes->>'wood_type' = ?
// Filter: priceMin/Max → whereHas('variants', active & price >=/<= ?)
// Search: search_vector @@ websearch_to_tsquery('simple', ?)  (GIN index, không crash cú pháp)
// Sort: whitelist {created_at, name, slug, price→min_price, base_price→min_price}; default created_at DESC
return $query->cursorPaginate($dto->limit);
```

**DB reads:** `products` (active, với GIN index `search_vector` + `attributes`), `categories`, `product_variants` (active). `min_price` denormalized vẫn giữ giá thường; filter/sort giá dùng aggregate giá hiệu lực trực tiếp vì sale có thể tự bắt đầu/kết thúc mà không có DB write.

**Response:** `{data: ProductResource[], meta: {pagination: {next_cursor, has_more, limit}}}`.

**Pagination:** Cursor (không offset) — mỗi page trả `next_cursor`. FE gửi cursor để lấy page tiếp. Keyset dựa trên cột sort + `id` (fallback unique key). Limit: max 100/item.

**FE state:** `useInfiniteQuery` nối page result. `queryKey` thay đổi theo filter → tự refetch. Loading: spinner/skeleton. Empty: hiện "Không tìm thấy sản phẩm".

**Failure:** Lỗi mạng → retry 1 lần (TanStack default). Filter không hợp lệ → bỏ qua (không crash). Sort ngoài whitelist → fallback `created_at DESC`.

**Concurrency:** Không áp dụng (read-only). Kết quả có thể stale ngay sau response (variant bị archive/đổi giá).

**Security:** Public endpoint — không auth, không rate limit đặc biệt.

### 2.2 Featured và best sellers (L2)

**Featured trigger:** `HomePage` load. **FE:** `useFeaturedProducts(limit=8)` → `GET /products/featured?limit=`. Đây là danh sách biên tập: admin đặt `is_featured` và `featured_position`; chỉ product active được công khai, field nội bộ không serialize cho customer.

**Best-seller API:** `GET /products/best-sellers?limit=` (public, limit clamp 1–24). Đây là ranking khách quan và không dùng làm alias cho featured.

**Service — ProductService::bestSellers (code: `ProductService.php:100-134`):**
```sql
SELECT product_variants.product_id, SUM(order_items.quantity) as sold
FROM order_items
JOIN orders ON orders.id = order_items.order_id
JOIN product_variants ON product_variants.id = order_items.variant_id
WHERE orders.status = delivered
GROUP BY product_variants.product_id
ORDER BY sold DESC
LIMIT ?
```
Sau đó load `Product::active()->whereIn(id, $orderedIds)` với eager-load category + variants + media, rồi sort theo thứ tự ranking.

**DB reads:** `order_items`, `orders`, `product_variants`, `products`. INNER JOIN → loại variant đã xóa.

**Response:** `{data: ProductResource[]}` (không pagination).

### 2.3 Chi tiết sản phẩm (L3) — `GET /products/{slug}`

**Trigger:** `ProductPage` load. **FE:** `useProduct(slug)` → `catalogApi.getProduct(slug)`.

**API:** `GET /products/{slug}` (public).

**Service — ProductService::findBySlug (code: `ProductService.php:141-153`):**
```php
Product::active()
    ->with(['category', 'variants'=>active(), 'media'])
    ->where('slug', $slug)
    ->firstOrFail();
```

**DB reads:** `products` (active, where slug), `categories`, `product_variants` (active), `product_media` (with asset). `available_stock = stock_quantity - reserved_quantity` qua accessor.

**Response:** `{data: ProductResource}`. Chứa `variant_options`, `variants[].available_stock`, `variants[].attributes`, `media[].asset.url`, `category.slug`. **KHÔNG** serialize `cloudinary_id`, `reserved_quantity`.

**Error:** 404 `NOT_FOUND` nếu slug không tồn tại hoặc product archived.

**FE:** `ProductPage` render variant selector (Shopify-style nếu có `variant_options`), gallery ảnh/video theo `sort_order`, mô tả HTML sanitized bằng DOMPurify. `available_stock=0` → disable nút Add-to-cart. SEO: `<title>`, `<meta>`, Product JSON-LD.

**Concurrency:** Read-only — không lock, không transaction. `available_stock` có thể stale ngay sau response.

### 2.4 Cây danh mục (L4) — `GET /categories`

**Trigger:** `Header` mega-menu + `CategoryPage`. **FE:** `useCategories()` → `catalogApi.getCategories()`.

**API:** `GET /categories` (public).

**Service — CategoryService::allWithChildren (code: `CategoryService.php:29-36`):**
```php
Category::root()->with(['asset', 'children.asset'])->get();
```
`scopeRoot` = `whereNull('parent_id')`. Load 2 cấp (root + children). Mỗi node có `asset.url` (nếu gắn qua Media Library) hoặc `image_url` (backward-compat).

**Response:** `{data: CategoryResource[]}` dạng cây lồng `children`.

**FE:** Cache `['categories']`. `CategoryNav` dùng để render mega-menu. `CategoryPage` dùng làm filter. `Breadcrumb` dùng `findCategoryPath(tree, slug)` để tạo breadcrumb trail.

### 2.5 Chi tiết danh mục (L5) — `GET /categories/{slug}`

**API:** `GET /categories/{slug}` (public). **Service:** `CategoryService::findBySlug` → `Category::where('slug', $slug)->with(['asset', 'children.asset'])->firstOrFail()`.

**Response:** `{data: CategoryResource}` với children. **Error:** 404 nếu không tồn tại.

### 2.6 Product reviews (L6) — `GET /products/{slug}/reviews`

**Trigger:** `ProductPage` scroll xuống section đánh giá. **FE:** `useProductReviews(slug)` → `useCursorQuery` → `catalogApi.getProductReviews(slug, {cursor})`.

**API:** `GET /products/{slug}/reviews?cursor=&limit=` (public).

**Service:** `ReviewService::listForProduct(productId, limit=20)` → `Review::where('product_id', $id)->approved()->with('user')->orderByDesc('created_at')->cursorPaginate(limit)`.

**Response:** `{data: ReviewResource[], meta: {pagination: {next_cursor, has_more}}}`. Mỗi review có `user.name`, `rating`, `body`, `created_at`.

**Filter:** Chỉ review `status=approved`. Review pending/rejected không hiện.

### 2.7 min_price đồng bộ (OB1)

**Trigger:** `ProductVariantObserver::saved` và `::deleted`. **Code:** `ProductVariantObserver.php:21-38`.
- `saved`: sau mỗi create/update variant → `Product::refreshMinPrice()` = `min(price)` các variant `is_active=true`.
- `deleted`: sau khi xóa variant → tương tự.
- **Không bắn event** → tránh đệ quy observer. Dùng `$this->newQuery()->whereKey($id)->update([...])` để bypass Eloquent events.
- **Không transaction riêng** — chạy trong cùng transaction với thao tác variant nếu có, hoặc standalone nếu observer trigger từ Eloquent save đơn lẻ.

### 2.8 Code evidence

| Item | File |
|---|---|
| Product list | `ProductController.php:18-33`, `ProductService.php:23-89`, `ProductFilterDTO.php` |
| Best sellers | `ProductController.php:38-46`, `ProductService.php:100-134` |
| Product detail | `ProductController.php:51-64`, `ProductService.php:141-153` |
| Category tree | `CategoryController.php:17-24`, `CategoryService.php:29-36` |
| Category detail | `CategoryController.php:29-42`, `CategoryService.php:43-50` |
| Product reviews | `ReviewService.php:22-31` |
| Model variant | `ProductVariant.php:62-75` (available_stock accessor, scopeInStock, scopeActive) |
| min_price refresh | `Product.php:17-25`, `ProductVariantObserver.php:21-38` |
| FE catalog hooks | `features/catalog/hooks.js` |
| FE catalog API | `features/catalog/api.js` |

---

## 3. Giỏ hàng & Voucher

> **Liên kết bảo vệ `J7`:** [Kịch bản Chương 6](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §4](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#4-giỏ-hàng--voucher) · Tài/BE2 ↔ FE2.

**Actor:** Customer. **Entry:** `POST /cart/items`, `PATCH/DELETE /cart/items/{id}`, `POST /cart/items/{id}/removal`, `POST /cart/removals/{token}/restore`, `GET /cart/available-vouchers`, `POST /cart/apply-voucher`.

- Thêm/tăng variant trong cart → lưu **`unit_price_snapshot`** bằng giá hiệu lực server (`sale_price` trong window, ngược lại `price`). `GET /cart` và checkout reprice lại, nên sale hết hạn không bị giữ lại.
- Với Flash Sale, cart chỉ cảnh báo theo quota hiện tại; checkout mới là correctness boundary. Transaction khóa variant, kiểm lại window/giá/quota/giới hạn mỗi đơn, tạo unique `flash_sale_allocations(order_id,variant_id)` rồi mới reserve kho. Hủy đơn đánh allocation `released` và giảm quota đã phân bổ đúng một lần.
- Mọi payment row lock dùng query trực tiếp `payments WHERE order_id = ? ORDER BY id DESC FOR UPDATE`. Không gắn `FOR UPDATE` lên quan hệ Eloquent `latestOfMany`, vì PostgreSQL từ chối khóa query có subquery `GROUP BY`.
- **Voucher** (`ApplyVoucher` action): 2 loại percentage (có max cap) / fixed; có ngưỡng min order; giới hạn tổng lượt dùng toàn hệ thống + lượt/user; mã `claim_required` phải có trong `user_vouchers`; `stack_with_sale=false` chặn kết hợp với dòng đang sale.

> **Phản biện:** Vì sao snapshot giá ở cart? Để minh bạch với khách khi giá biến động, nhưng không "khóa" giá (tránh lạm dụng). Chống race khi nhiều người dùng cùng voucher → atomic UPDATE lúc consume (xem §5).

### 3.1 Cơ chế thật, chốt chặn và khoảng hở

- `CartService::getOrCreate` dùng một cart bền vững cho mỗi user. `addItem` chỉ nhận variant active, tính `available_stock = stock_quantity - reserved_quantity`, từ chối số lượng sau khi gộp nếu vượt phần còn bán được, rồi `updateOrCreate` theo `(cart_id, variant_id)`. Nếu item đến từ Room Planner, `room_scene_id` chỉ là provenance; cùng variant vẫn gộp thành một dòng nên provenance cuối cùng có thể bị ghi đè. `updateItem` lặp lại kiểm tra tồn; `removeItem`/`updateItem` đều scope qua cart của user nên không sửa được dòng của người khác. Luồng Undo dùng `cart_item_removals`: remove tạo token ngẫu nhiên chỉ trả một lần và snapshot variant/quantity/room trong 5 phút; restore khóa token+cart, ràng buộc đúng user, chỉ dùng một lần, rồi kiểm lại active/stock/Flash Sale trước khi phục hồi.
- `unit_price_snapshot` là giá đầu vào mà `OrderService::create` dùng tính subtotal/order snapshot, nhưng được server làm mới trước khi tính. Đây không phải price lock hay stock lock: **không có reservation khi thêm cart**; chốt chống oversell thật nằm ở `ReserveInventory` trong transaction tạo order.
- `ApplyVoucher` chuẩn hoá code, chỉ chấp nhận voucher active, đúng cửa sổ `starts_at/expires_at`, đạt `min_order_amount`, chưa vượt global `usage_limit` và per-user limit. Percentage tính trên subtotal và bị chặn bởi `max_discount_amount`; fixed bị chặn không cho discount lớn hơn subtotal. `applyVoucher` chỉ trả phép tính, **không consume lượt**; `ConsumeVoucher` mới lock/cập nhật trong order transaction, nên voucher có thể hợp lệ khi xem cart nhưng thất bại lúc checkout nếu người khác dùng hết trước.
- `availableVouchers` áp cùng điều kiện không biến đổi dữ liệu để Cart chỉ đưa ra mã dùng được cho subtotal/user hiện tại, tính `discount_amount/final_total`, xếp tiết kiệm thực giảm dần (cùng mức thì mã hết hạn sớm hơn đứng trước), trả `remaining_usage` và đánh đúng một `is_best_value`. FE cho so sánh/chọn/bỏ mã; Checkout vẫn xác minh lại mã đã chọn, không sở hữu editor voucher thứ hai.
- `GET /voucher-campaigns` công khai chiến dịch đang mở; customer verified claim idempotent vào `user_vouchers`, xem tại `GET /me/vouchers`. Claim chỉ cấp quyền dùng, không consume quota đơn hàng; staff bị chặn như mọi purchase action.
- `clearAfterCheckout` xoá item sau khi order, nhưng rollback cùng transaction nếu reserve/snapshot/consume voucher thất bại. Client có `stockShortfall` để disable/giải thích sớm; đó là UX, không thay thế server validation.

**Edge cases:** cart rỗng bị chặn ở order service, variant bị archive hoặc hết hàng bị chặn lại khi add/update và lúc reserve; voucher hết hạn giữa lúc hiển thị và lúc đặt bị từ chối tại server. Cart không khoá giá, không khoá voucher và không giữ hàng.

---

## 4. Đặt hàng (Order)

> **Liên kết bảo vệ `J8`, `J10`:** [Kịch bản Chương 5–6](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §6–§7](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#6-thanh-toán-checkout--trang-trả-về) · Bảo/BE1 ↔ FE2.

Đơn PayOS chỉ mở phiên thanh toán khi tổng tiền sau voucher lớn hơn 0. Nếu voucher giảm toàn bộ giá trị đơn, đơn được chuyển thẳng sang `processing`, tồn kho được commit trong giao dịch tạo đơn và FE không gọi PayOS; quy tắc này tránh gửi `amount=0` khiến PayOS từ chối yêu cầu.

**Actor:** Customer. **Entry:** `GET/POST /orders`, `GET/POST /orders/{id}`.

### 4.0 Order — List (O1) & Detail (O3)
**List (O1):** `GET /orders` → `OrderService::list($user)` → `$user->orders()->with(['items','latestPayment','returnRequest'])->latest()->paginate(10)`. Owner scope tự động qua Eloquent relationship. Response: `{data: OrderResource[], meta: {total, last_page}}`; mỗi row có `fulfillment.carrier_name/tracking_number` để FE hiện bằng chứng vận chuyển mà không gọi detail theo từng đơn.
**Detail (O3):** `GET /orders/{id}` → `OrderService::show($id, $user)` → `Order::with(['items','shippingAddress'])->findOrFail($id); abort_unless($user->id === $order->user_id, 403)`. Items đọc từ `variant_snapshot` (JSONB bất biến). Response: `{data: OrderResource}`.
**Code evidence:** `OrderService.php:261-280`, `OrderController.php:27-38, 75-80`.

### 4.1 Create order

Luồng:
0. Nếu có `Idempotency-Key`: lock user row, tìm `(user_id,key)` trước khi đọc cart. Cùng fingerprint → trả order cũ; khác fingerprint → `409 DUPLICATE_IDEMPOTENCY_KEY`. Unique DB index là invariant cuối cùng.
1. Lấy cart, chặn nếu rỗng (422).
2. Kiểm địa chỉ thuộc về user (`findOrFail` → 404/403).
3. **Reserve tồn kho** từng item (`ReserveInventory`, atomic UPDATE) → thiếu hàng ném `InsufficientStockException`.
4. Tính subtotal từ `unit_price_snapshot`; áp voucher nếu có (`ApplyVoucher`).
5. Tạo `Order` status **PendingPayment** cùng idempotency fingerprint; `ConsumeVoucher` (trong transaction → vượt cap thì rollback cả đơn).
6. **Snapshot** variant + địa chỉ giao hàng vào order (`SnapshotOrderData`) → bất biến.
7. Clear cart.

### 4b. Khách tự HỦY ĐƠN trước khi giao (`OrderService::cancel($id, $user, $reason?)`)
**Actor:** Customer (chủ đơn). **Entry:** `POST /orders/{id}/cancel` body `{reason?}`.
- **Được hủy khi** status ∈ `pending_payment` | `paid` | `processing` (**chưa `shipped`**) — yêu cầu giảng viên: chưa giao thì khách vẫn hủy + hoàn tiền được. Request lặp khi đã `cancelled` trả lại cùng order và không lặp side effect; `shipped`/`delivered` → **422**. Không phải chủ → **403**.
- **Trong 1 transaction:** lock order row trước khi kiểm tra lại status để serialize request hủy đồng thời; event chỉ dispatch bằng `DB::afterCommit`.
  1. `reverseOrderHolds($order)` — inventory theo status hiện tại (pending→**release**; paid/processing→**restock**) + nhả voucher (§13.4).
  2. `PaymentService::recordCancellationRefund($order, $reason)` — nếu đơn **có Payment success** (PayOS đã trả) → set `payment=refunded, refunded_amount=amount` + audit `payment.refund (source=customer_cancellation)`. **Chỉ ghi tiền**, KHÔNG restock/cancel (bước 1+3 lo → tránh double-restock). COD (không có Payment) → bỏ qua. Idempotent.
  3. `order → cancelled` + audit `order.cancel` (kèm `reason`, `refund_recorded`).
  4. `OrderCancelledByCustomer::dispatch($order, $refundOwed)` → `NotifyAdminOrderCancelled` mail nhân viên có quyền `refund` (đơn đã trả cần **chuyển tiền tay** qua PayOS dashboard — PayOS không hoàn tự động).
- **FE:** `OrderDetailPage` hiện nút "Hủy đơn" cho pending/paid/processing → Modal xác nhận + **ô lý do** (optional) + ghi chú hoàn tiền nếu đơn đã trả online (`paid`, hoặc `processing`+`payos`).
- Sau giao hàng dùng workflow riêng: owner gửi một `return_requests` cho toàn đơn trong 7 ngày, bắt buộc chọn `reason_category` (`damaged|wrong_item|not_as_described|changed_mind|other`) và vẫn mô tả tình trạng bằng `reason`. Transaction khóa order, kiểm `delivered`/ownership/deadline và tạo lũy đẳng nhờ UNIQUE `order_id`; retry không ghi đè category/mô tả ban đầu. Nhân viên `manage_orders` duyệt hoặc từ chối đúng một lần, bắt buộc phản hồi và ghi audit. `orders.status` vẫn là `delivered`; bước duyệt không tự restock hay refund vì hàng chưa được xác nhận quay về.
- `OrderResource.return_policy` công bố cùng quy tắc từ server (`window_days`, `eligible_until`, `can_request`, `ineligible_reason`) trên list/detail. Storefront chỉ mở form khi `can_request=true`; đơn hết 7 ngày hoặc thiếu bằng chứng `delivered_at` hiện giải thích cụ thể và không đưa ra hành động chắc chắn bị API từ chối.
- Sau khi duyệt, owner có thể lưu trước đơn vị vận chuyển mà vẫn giữ `approved`; chỉ khi bổ sung mã vận đơn thì request mới chuyển `approved -> in_transit` và ghi `shipped_at`. Admin chỉ xác nhận `received` sau kiểm tra thực tế và chọn rõ hàng có đủ điều kiện nhập lại kho hay không. Restock dùng movement key theo return request/variant nên request lặp không cộng tồn hai lần; nhận hàng vẫn chưa tự ghi refund. Dashboard đếm `requested` và drill-down sang hàng đợi riêng `/admin/returns?status=...` để không trộn đổi trả với trạng thái đơn hàng.
- Nhân viên có quyền `refund` mới được chuyển `received -> refund_pending`: hệ thống hoàn đúng phần payment còn lại và ghi audit, nhưng chưa tuyên bố đã chuyển tiền. Sau khi payout PayOS/COD thực tế hoàn tất, admin bắt buộc nhập reference để chuyển `refund_pending -> completed`; trace được lưu cả payment và return. Dashboard tách hàng đợi chờ ghi hoàn với chờ chuyển tiền. Order vẫn `delivered`, còn doanh thu ròng phản ánh `payments.refunded_at`.
- **Ngoài phạm vi (chưa làm):** hủy khi `shipped` (đang giao) — hướng tương lai: đổi-trả sau giao.

> **Phản biện:** (1) Vì sao snapshot variant + địa chỉ? Bất biến: khách xóa địa chỉ / shop đổi giá sau này không làm sai đơn cũ. (2) Vì sao reserve ngay lúc đặt (chưa trả tiền)? Chống oversell trong 30' chờ thanh toán (§13). (3) Toàn bộ trong 1 transaction → lỗi bước nào rollback sạch. (4) Vì sao tách `recordCancellationRefund` khỏi `PaymentService::refund` (admin)? `refund()` full tự restock+cancel → tái dùng trong hủy sẽ **double-restock**; nên tách phần "chỉ ghi tiền" dùng chung. (5) Vì sao hủy đơn đã trả chỉ **ghi nhận** refund mà admin chuyển tiền tay? PayOS không có API hoàn tự động — giữ đúng luồng recorded-refund (§6), có audit + báo admin.

---

## 5. Thanh toán (PayOS) & callback

> **Liên kết bảo vệ `J9`:** [Kịch bản Chương 5–6](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §6.3–§6.5](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#63-tạo-payment-session--post-ordersidpayment-session) · Bảo/BE1 ↔ FE2.

**Actor:** Customer + cổng PayOS (webhook).

```mermaid
sequenceDiagram
  actor U as Customer
  participant API as Laravel
  participant PayOS
  participant DB
  U->>API: POST /orders/{id}/payment-session
  API->>PayOS: tạo phiên (Http::post)
  PayOS-->>U: trang/QR thanh toán
  PayOS->>API: POST /webhooks/payment/payos (HMAC)
  API->>DB: verify chữ ký → cập nhật Payment + Order
  API-->>API: dispatch OrderPaid / PaymentFailed (SAU commit)
```

- **Tạo phiên:** `PaymentSessionController` → gateway PayOS thật (`Http::post`), throttle 10/phút. Client chỉ chọn `gateway`; backend tự dựng URL trả về từ `payment.payos.return_url` đã cấu hình và `order_id`, nên không tồn tại redirect đích tùy ý do client cung cấp. Order row được lock; URL + expiry được lưu trước response. Retry khi URL còn hạn trả cache, không gọi PayOS lần hai. `returnUrl` và `cancelUrl` cùng giữ nguyên URL tin cậy có `order_id`; PayOS tự append trạng thái return.
- **Reconcile:** `POST /orders/{id}/payment/reconcile` hỏi PayOS đồng bộ và trả `meta.payment_status=success|pending|failed`. Gateway không liên lạc được → `503 GATEWAY_UNAVAILABLE`. Lookup `PAID` không giả định transaction item có trường webhook-only `code`: ưu tiên bank `reference`, và dùng khóa lũy đẳng `payos-link:{paymentLinkId}` nếu provider bỏ trống danh sách transactions. Local cancelled/expired vẫn được lookup; provider `PAID` đi qua cùng verified-payment handler, tạo một event + `PAID_AFTER_CANCELLATION`, không phục hồi order/kho/voucher.
- **Reconcile nền:** `ReconcileStalePaymentsCommand` (`payments:reconcile-stale`) chạy mỗi 5 phút, chọn order còn `pending_payment` với `created_at <= now-10'` và `> now-30'`, cũ nhất trước. `--limit` mặc định 50, clamp 1–200 để chặn số call PayOS mỗi batch. Từng order gọi lại chính `PaymentService::reconcile` (không có nhánh chuyển trạng thái riêng): `PAID` đi qua `recordTransaction` + conditional paid transition + commit kho; `PENDING` không ghi; `CANCELLED/EXPIRED` xóa link/session cache nhưng để order cho expiry sweep. Lỗi một order được log + `report()` rồi tiếp tục, và làm command trả exit code failure; retry là tick 5 phút sau, không có exponential backoff.
- **Quan hệ với expiry:** trong `routes/console.php`, reconcile được đăng ký trước `release:expired-reservations`; cả hai chạy mỗi 5 phút và có mutex `withoutOverlapping` riêng. Trên một scheduler, reconciliation vì vậy chạy trước sweep cùng tick. Cửa sổ cũng không chồng (`reconcile > now-30'`, expiry `< now-30'`; đúng mốc bằng chưa thuộc tập nào cho tới tick sau). Mutex không dùng chung giữa command/host: nếu deployment nhiều scheduler cho hai flow chạy đồng thời đúng ranh giới, bên thắng state transition trước quyết định—paid trước thì expiry re-check bỏ qua; cancelled trước thì paid transition affected=0. **Needs human confirmation:** cardinality scheduler production ngoài repository; Compose hiện có một scheduler service.
- **Webhook:** `PaymentWebhookController@payos` → **verify HMAC** (sai → 400 `PAYMENT_SIGNATURE_INVALID`) → `PaymentService::handleCallback` trong transaction:
  - **Success:** cập nhật `Payment` + Order → **Paid** (chỉ khi đang PendingPayment, `$updated>0`), rồi **commit tồn kho** từng item (`CommitInventory`: trừ stock thật, nhả reserved). Dispatch `OrderPaid` **sau commit**.
  - **Failed:** dispatch `PaymentFailed` nếu đơn còn PendingPayment.
- **PayOS identity + idempotency:** `orderCode` (merchant request), `paymentLinkId` (provider link) và `reference` (transaction evidence) được lưu riêng. Webhook/reconcile hội tụ bằng unique `(gateway, gateway_transaction_reference)` trên `payment_events`; lookup thiếu bank reference dùng payment-link identity có prefix rõ ràng làm khóa hội tụ, không giả mạo mã tham chiếu ngân hàng.
- **Webhook registration:** callback probe đã ký và cố định theo tài liệu PayOS được acknowledge `200` nhưng không ghi dữ liệu giao dịch. `payments:configure-payos-webhook` đăng ký `PAYOS_WEBHOOK_URL` (mặc định `APP_URL/api/webhooks/payment/payos`); deploy gọi lệnh sau khi app/nginx thoát maintenance, lỗi provider chỉ tạo warning để các reconcile fallback vẫn phục vụ được.
- **Idempotency order/tồn kho:** guard `$updated>0` của nguyên conditional `pending_payment -> paid` giữ nguyên và chỉ winner mới gọi `CommitInventory`; xử lý race Payment không thay thế guard này. Vì vậy callback/reconcile trùng hoặc đến trễ **không** trừ kho hai lần.
- `OrderPaid` → `SendOrderPaidNotification` (mail xác nhận); `PaymentFailed` → `SendPaymentFailedNotification` (mail + link retry). 1 đơn **retry thanh toán nhiều lần** được.

> **Phản biện:** (1) Vì sao dispatch event **sau** commit? Tránh gửi mail "đã thanh toán" rồi transaction rollback. (2) Có hai lớp idempotency khác nhau: order key chống browser retry tạo đơn; `gateway_transaction_id` chống webhook/reconcile commit hai lần. (3) Vì sao tách `reserved` và `commit`? Reserve giữ chỗ lúc đặt; commit trừ kho thật khi đã trả tiền → không double-count.

---

## 6. Hoàn tiền (Refund — admin, ghi nhận thủ công)

**Actor:** Admin (perm `refund`). **Entry:** `POST /admin/orders/{id}/refund` → `PaymentService::refund`.

- **KHÔNG gọi gateway** (PayOS hoàn tay qua dashboard). Hệ thống chỉ **ghi nhận**:
  - **Partial:** cập nhật `Payment.refunded_amount`/status — chỉ ghi tiền.
  - **Full** (status→Refunded & order đang Paid): **restock** từng item + **nhả voucher** + set Order **Cancelled** (1 điểm restock duy nhất do flow huỷ sở hữu).
- Khi khách tự hủy đơn PayOS đã thu tiền, detail admin đọc latest payment + audit `order.cancel` để hiện số tiền đã ghi nhận, lý do hủy và cảnh báo chuyển trả PayOS thủ công; form hoàn mới bị ẩn khi payment đã `refunded` để tránh ghi trùng.

> **Phản biện:** Vì sao không gọi API hoàn tiền tự động? PayOS không có sandbox hoàn tiền tiện trong scope đồ án → chọn **recorded refund** (an toàn, kiểm toán được) thay vì giả lập gateway luôn-thành-công (anti-pattern A3). Full refund huỷ đơn để tránh restock 2 lần.

---

## 7. Wishlist — CHI TIẾT TỪNG OPERATION

**Actor:** Customer (auth:sanctum + verified). **Entry:** `GET /wishlist`, `POST /wishlist/items`, `DELETE /wishlist/items/{id}`, `PATCH /wishlist/items/{id}`, `POST /wishlist/items/{id}/move-to-cart`.

### 7.1 Show wishlist
`WishlistService::show`: `Wishlist::firstOrCreate(['user_id' => $user->id])` → load `items.variant.product.media`. 1 user luôn có 1 wishlist (tự tạo nếu chưa có).

### 7.2 Add item ← `WishlistService::addItem`
**Input:** `variant_id`, `notify_on_restock` (default true).
**Logic:** `Wishlist::firstOrCreate` → find **active** variant → `WishlistItem::upsert` theo unique `(wishlist_id, product_id)` (migration 2026-07-22). Thêm được **cả khi hết hàng**, nhưng không thêm variant đã dừng bán. Add lại cùng product → update `variant_id` hiện hành, không nhân đôi. Atomic upsert → chống race 2 request cùng add.
**Response:** `WishlistItem` có variant.product.media.

### 7.3 Remove item ← `WishlistService::removeItem`
**Ownership:** `WishlistItem::whereHas('wishlist', fn($q) => $q->where('user_id', $user->id))->findOrFail($itemId)`. Xoá cứng, không ảnh hưởng stock.

### 7.4 Update notify_on_restock ← `WishlistService::updateItem`
**Input:** `notify_on_restock` (boolean). Cập nhật trường này — không đụng variant_id.

### 7.5 Move to cart ← `WishlistService::moveToCart`
**Transaction:** kiểm tra variant vẫn active (không active → `409 INACTIVE_VARIANT`) → `DB::transaction` → `CartService::addItem(user, variant_id, 1)` (có validate available_stock, ném `InsufficientStockException` nếu hết) → `$item->delete()`. Lỗi → rollback, wishlist item không bị mất.
**Response:** Không trả body (cart đã thay đổi — FE invalidate cả `['cart']` và `['wishlist']`).

### 7.6 Restock notification
Khi variant chuyển `available ≤ 0 → > 0` qua **Eloquent save** (admin sửa variant), `ProductVariantObserver::updated` bắn `VariantRestocked` event → `SendRestockNotifications` listener (queued) gửi mail cho mọi user có wishlist item đó + `notify_on_restock=true`. Các Action inventory (Reserve/Commit/Release/Restock) dùng `DB::update` thô → **không** trigger observer → không spam mail khi dao động reserved.

---

## 8. Review & moderation

> **Liên kết bảo vệ `J11`:** [Kịch bản Chương 2](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §8](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#8-đánh-giá-review) · Tài/BE2 ↔ FE2/FE4.

**Actor:** Customer (đã mua) + Admin. **Entry:** `GET /products/{id}/review-eligibility`, `POST /products/{id}/reviews`, admin `PATCH /admin/reviews/{id}/approve|reject`.

- **Verified Purchase (logic INLINE trong `ReviewService::create`, không phải Rule riêng):** request **bắt buộc gửi `order_id`**; review chỉ qua khi tồn tại order thoả **cả 3**: `id = order_id` **AND** `user_id = người gửi` **AND** `status = Delivered` **AND** order có item mà variant thuộc `product_id`. Sai bất kỳ điều nào → `NotVerifiedPurchaseException`. Nghĩa là **phải mua VÀ đã nhận hàng (Delivered)** mới review được — chưa giao thì chưa review.
- **1 review/user/sản phẩm:** kiểm `Review::where(product_id,user_id)->exists()` → `DuplicateReviewException`, backup bằng **unique DB** `(product_id, user_id)`.
- **Eligibility trước khi mở form:** endpoint authenticated trả review hiện có trước; nếu chưa có thì chọn đơn `Delivered` mới nhất chứa sản phẩm và trả `order_id`. Chi tiết đơn cũng gắn `review` vào từng item theo product trên toàn bộ lịch sử mua của user, nên đơn mua lại hiện “Đã đánh giá” thay vì CTA chắc chắn nhận 409. Đây là UX guard; unique DB và `ReviewService::create` vẫn là enforcement cuối.
- **Risk-based moderation:** review sạch từ đơn đã giao được tạo thẳng `approved`; URL hoặc thông tin liên hệ tạo `moderation_flags` và giữ ở `pending`. Điểm thấp không bao giờ là tín hiệu kiểm duyệt. Admin chỉ xử lý hàng chờ ngoại lệ `pending` → `approved`/`rejected`.
- Ngoài `rating/title/body`, khách có thể gửi bằng chứng sở hữu có cấu trúc: độ chính xác màu, độ vừa kích thước, chất lượng vật liệu, giao nhận và thời gian sử dụng. Không có luồng bình luận/đối đáp dưới review.
- Chỉ review có cờ mới phát `ReviewSubmitted` → `NotifyAdminNewReview`. `ReviewObserver` ghi outbox ngay khi review sạch được tạo `approved`, hoặc khi admin đổi một review pending sang `approved`; nội dung pending/rejected không vào RAG.

> **Phản biện:** (1) Vì sao chặn review nếu chưa **Delivered**? Chỉ người thực sự nhận hàng mới đánh giá được. (2) Vì sao vẫn giữ unique DB dù đã check `exists()`? Chống race 2 request cùng lúc lọt qua check ở tầng app. (3) Vì sao không duyệt tay tất cả? Verified purchase đã là lớp tin cậy mạnh; nhân sự chỉ cần xử lý tín hiệu rủi ro rõ ràng, còn phê bình/điểm thấp hợp lệ phải được đăng bình thường.

---

## 9. 3D Room Planner (BE persistence/order bridge) — CHI TIẾT TỪNG OPERATION

> **Liên kết bảo vệ `J5`:** [Kịch bản Chương 3–5](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §10b](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#10b-thiết-kế-phòng-3d-room-planner--chức-năng-nâng-cao) · Bảo/BE1 ↔ FE3/FE4.

**Actor:** Customer (auth:sanctum+verified). **Service:** `RoomSceneService`. **Entry:** `room-scenes` prefix.

**Boundary:** một user là một căn hộ; mỗi `RoomScene` là một phòng chữ nhật
trong căn hộ, tối đa 8 phòng. Không có entity project thứ hai và không có dữ
liệu tường tự do/polygon. `room_type` chỉ phân loại không gian, không thay đổi
geometry.

### 9.0 Shared scene (RP11)
`GET /room-scenes/share/{token}` (public, no auth) → `RoomSceneController::showByToken` → `RoomSceneService::findByToken($token)` → `RoomScene::with('items.variant.product.media')->where('share_token', $token)->where('is_public', true)->firstOrFail()` → 404 nếu không tồn tại hoặc không public.

### 9.1 List my scenes (RP1)
`GET /room-scenes` → `RoomSceneController::index` → `RoomSceneService::listForUser($user)` → `$user->roomScenes()->with('items.variant.product.media')->latest()->paginate(10)`. Response: paginated `RoomSceneResource[]` + `meta.limits {max_rooms: 8, remaining_rooms}` để FE khóa entry tạo mới.

### 9.2 Create scene (RP2)
`POST /room-scenes` → `CreateRoomSceneDTO` → `RoomSceneController::store` → `RoomSceneService::create($dto, $user)`.
**Transaction:** lock row user → đếm room hiện có → nếu đã có 8 thì 422
`error.details.fields.room` → tạo `RoomScene` (name, `room_type`,
width/depth 2–30 m, height 2–5 m, wall flags, `obstacles` JSON, is_public=false,
share_token=null) → tạo từng `RoomSceneItem` (variant_id,
position/rotation/scale). Scale mỗi axis phải `1 ± 0.000001`.
**Response:** 201 `RoomSceneResource`.

### 9.3 Show scene (RP3)
`GET /room-scenes/{id}` → `RoomSceneController::show` → `RoomSceneService::findForUser($id, $user)`. **Ownership:** owner luôn xem được; người khác chỉ xem nếu `is_public=true`, nếu không → 403.

### 9.4 Update scene (RP4)
`PATCH /room-scenes/{id}` → `UpdateRoomSceneDTO` → `RoomSceneController::update` → `RoomSceneService::update($scene, $dto)`.
**Transaction:** nếu `attributes` có → update scene fields, gồm replace toàn bộ `obstacles` khi key này được gửi. Nếu `items` có → **delete toàn bộ items cũ + create mới** (replace all). Nếu không có `items` → giữ nguyên items.
**Obstacle contract:** tối đa 50 phần tử `{id,type,x,z,width,depth,rotation}`; type thuộc `column|cutout|restricted|door_swing`. Backend kiểm kiểu/range và toàn footprint sau xoay phải nằm trong biên phòng.
**Geometry guard:** mỗi scale component `1 ± 0.000001`, Y=0. Backend kiểm bounds, footprint model đã xác nhận sau xoay Y và overlap với item/obstacle; PATCH kích thước kiểm lại geometry đang lưu. Model legacy chưa xác nhận chỉ kiểm tâm/Y vì chưa có footprint đáng tin cậy.

### 9.5 Delete scene (RP5)
`DELETE /room-scenes/{id}` → `RoomSceneController::destroy` → `RoomSceneService::delete($scene)`: cleanup preview Cloudinary (best-effort) → `$scene->delete()` (cascade items). Ownership: route model binding scope.

### 9.6 Review scene (RP6)
`GET /room-scenes/{id}/review` → `RoomSceneController::review` → check `available_stock` cho từng item variant → trả danh sách purchasable/unavailable.

### 9.7 Share scene (RP7)
`POST /room-scenes/{id}/share` → `RoomSceneService::share($scene)`: `is_public=true`, `share_token = share_token ?? Str::random(32)` (**idempotent** — token giữ nguyên nếu đã có). Revoke: set `is_public=false` (token không tự hết hạn).

### 9.8 Convert to order (RP8)
`POST /room-scenes/{id}/convert-to-order` → `RoomSceneService::convertToOrder($scene, $user, $addressId)`.
**Transaction:** `DB::transaction` → `CartService::clearAfterCheckout(cart)` → `CartService::addItem(user, variant_id, 1)` từng item trong scene → `OrderService::create(dto{source:'scene'})`. Transaction lồng (savepoint) — nếu order creation fail → rollback cả clear+repopulate → cart cũ không bị mất.

### 9.9 Add scene to cart (RP9)
`POST /room-scenes/{id}/add-to-cart` → `RoomSceneService::addSceneToCart($scene, $user)`. **Best-effort:** variant missing/inactive được ghi thẳng vào `skipped[]`; item còn khả dụng gọi `CartService::addItem(user, variant_id, 1, sceneId)`, và `InsufficientStockException` cũng đi vào `skipped[]`. **Không clear cart cũ.** Response: `{cart, skipped[]}`.

### 9.10 Upload preview (RP10)
`POST /room-scenes/{id}/preview` → `RoomSceneService::attachPreview($scene, $file)`: upload ảnh qua `Cloudinary uploadRaw` → destroy preview cũ (best-effort) → update `preview_url`, `preview_public_id`.

### 9.11 Code evidence
| Op | Code path |
|---|---|
| RP1 | `RoomSceneService.php:44-50` |
| RP2 | `RoomSceneService.php:55-77` |
| RP3 | `RoomSceneService.php:85-94` |
| RP4 | `RoomSceneService.php:110-127` |
| RP5 | `RoomSceneService.php:151-157` |
| RP7 | `RoomSceneService.php:163-171` |
| RP8 | `RoomSceneService.php:180-203` |
| RP9 | `RoomSceneService.php:217-237` |
| RP10 | `RoomSceneService.php:133-145` |
| RP11 | `RoomSceneService.php:99-105` |

### 9.1 Xác nhận kích thước thật của GLB (admin)

1. `presign` tạo staging token/key có hết hạn; nếu không tạo được presigned URL thì token bị xóa.
2. `measure` copy object R2 về temp, kiểm GLB và chạy Node processor (timeout 120 s); bounds X/Y/Z phải dương, hữu hạn. Temp luôn xóa.
3. `confirm` preview tính `factor=(reference_cm/100)/source_axis`, map X/Y/Z sang width/height/depth và trả warning theo category; preview không ghi DB. Warning range chỉ tư vấn, không chặn commit.
4. Commit khóa row variant rồi đọc lại token, bake uniform factor, mở output đo lại và reject nếu mỗi trục lệch quá `max(0.1%, 1 mm)`. SHA-256 tạo immutable key; transaction lưu key/URL, source bounds, axis map, reference, factor, cm dimensions, timestamp và consume token. Row lock là lớp chặn double-confirm.
5. Sau commit, staging/managed model cũ được xóa best-effort. Nếu DB rollback sau khi PUT, service cố xóa object mới; R2 và DB không có distributed transaction nên crash đúng khoảng hở vẫn có thể để orphan.

Model xác nhận sau `2026-07-16T00:00:00+07:00` phải thuộc leaf category; legacy được miễn rollout guard. Range theo category nằm trong `config/furniture_dimensions.php`; fallback chung width 20–500, height 10–300, depth 20–300 cm. **Needs human confirmation:** số model legacy chưa confirm, CORS/lifecycle R2 và tính đúng thị giác của model production không thể suy ra từ static code.

Sau khi xác nhận, `ProductVariantResource` công khai `model_scale_confirmed`, bộ `width_cm`, `height_cm`, `depth_cm` theo ngữ nghĩa người dùng và `model_size {x,y,z}` theo trục local của GLB (nullable), nhưng không công khai key/factor/bounds/axis map nội bộ. Room Planner dùng `model_size` để dựng placeholder đúng hướng–tỷ lệ và kiểm tra va chạm ngay khi GLB còn tải; runtime vẫn đo lại bounding box khi model sẵn sàng. Với model chưa xác nhận, footprint `1 × 1 × 1 m` chỉ là chi tiết tạm của engine và UI không được mô tả nó như kích thước thật.

#### Presign → measure → confirm, chi tiết theo failure boundary

- `presign` tạo token cache gắn với `variant_id`, staging key `models/staging/{variant_id}/{uuid}.glb` và expiry 30 phút, rồi mới xin temporary PUT URL từ R2 với `Content-Type: model/gltf-binary`. Nếu presign lỗi token bị quên ngay; browser PUT trực tiếp vào R2 bằng đúng URL/headers, nên CORS, clock skew, URL hết hạn hoặc mạng lỗi xảy ra ngoài Laravel và không tạo model DB. Presigned PUT hiện **chưa ký/khóa `Content-Length`**, vì vậy giới hạn dung lượng tại biên upload còn thiếu; hậu kiểm GLB/timeout không ngăn file lớn tiêu tốn bandwidth hoặc staging storage trước khi bị từ chối.
- `measure` xác nhận token còn hạn/đúng variant, copy object về file tạm, kiểm magic/header GLB rồi chạy Node tối đa 120 giây. Processor yêu cầu có mesh, scene và bounding box X/Y/Z dương, hữu hạn; mọi đường ra đều xoá file tạm. Bounds được ghi lại vào token; confirm thật bắt `mustBeMeasured`, nên không thể bỏ qua bước này bằng gọi API trực tiếp.
- `confirm(false)` chỉ tính preview: admin map semantic width/height/depth sang trục X/Y/Z, chọn một reference dimension và nhập cm; factor là `(reference_cm/100)/source_axis`. Category range sinh warning chứ không chặn. Khi commit, rollout guard yêu cầu product thuộc **leaf category**; category cha không đủ cụ thể để chọn range đáng tin cậy.
- `confirm(true)` mở transaction, đọc lại variant bằng `lockForUpdate`, rồi mới đọc lại token. Hai request cùng token sẽ xếp hàng: request đầu bake/update/consume token trước khi thả lock; request sau thức dậy và thấy token mất nên 422, không ghi đè model. Output được mở lại từ bytes trên disk và đo; mỗi trục phải khớp `source × factor` trong `max(0.1%, 1 mm)`, nếu không toàn bộ DB commit bị huỷ.
- Key managed dùng SHA-256 của output (`models/variants/{id}/{hash}-scaled.glb`) và `putImmutable`, tránh overwrite một URL đang cache. Sau commit mới best-effort xoá staging và managed object cũ. Nếu PUT thành công nhưng DB rollback, catch cố xoá object mới; crash process đúng giữa PUT và cleanup vẫn có thể để orphan. DB và R2 không có distributed transaction.

#### Bake không remesh

`GlbScaleProcessor` gọi `scripts/model-pipeline/model-scale.mjs`. Script dùng glTF-Transform đọc document, lấy toàn bộ root child của từng scene, đặt chúng dưới một node mới `NestifyRealWorldScale` có uniform scale `[factor,factor,factor]`, rồi ghi GLB. Nó **không** sửa vertex, không remesh, không unwrap/rebake UV và không đổi material/texture; nhờ vậy topology và ánh xạ texture gốc được giữ. Đổi lại, transform wrapper trở thành một phần asset và pipeline chỉ kiểm hình học qua bounds—không phát hiện texture sai màu, missing external resource hay lỗi thẩm mỹ. Node.js và package glTF-Transform trong PHP image là runtime dependency bắt buộc.

---

## 10. AI Chatbot RAG (tính năng phân biệt #2)

> **Liên kết bảo vệ `J4`:** [Kịch bản Chương 4B–5](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §9](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#9-ai-chatbot-rag--phía-fe) · Bảo/BE1 ↔ FE3.

**Hai pipeline tách rời:**

**(a) Index (offline, qua Outbox):**
```
Product/Review thay đổi → Observer ghi outbox_events(pending)
  → Scheduler mỗi phút chạy ProcessOutboxEvents
  → claim batch (FOR UPDATE SKIP LOCKED, ≤50, attempts<3)
  → chunk text (3200 ký tự) → Vertex gemini-embedding-001 (dim 1536)
  → upsert embeddings(vector) → mark processed/failed
```

**Seeding lần đầu / resync thủ công** (2 bước rút gọn thành 1 lệnh):
```bash
# Backfill toàn bộ active products + approved reviews → drain outbox ngay trong 1 lần chạy
docker exec nestify_app php artisan ai:embeddings-sync

# Chỉ drain outbox đang pending (bỏ qua bước enqueue, dùng khi đã backfill rồi)
docker exec nestify_app php artisan ai:embeddings-sync --drain-only
```
> `ai:embeddings-sync` = `ai:backfill-embeddings` (enqueue outbox) + lặp `process:outbox` (50 event/round) cho đến khi không còn pending. Nếu có `Failed` event sau khi chạy → xem `laravel.log` tìm `[AI] outbox event processing failed` (thường do Vertex API lỗi/creds sai).

**(b) Truy vấn (online):** `POST /ai/chat` công khai → `ChatbotService::chat`. Bearer Sanctum hợp lệ là tùy chọn; budget 10/phút·50/ngày khóa theo user, còn guest khóa theo IP đã băm; HTTP limiter bổ sung giới hạn theo user/IP:

- FE gửi tối đa 6 lượt `history`; hai câu user gần nhất được ghép vào retrieval query để các câu nối tiếp như
  “kích thước của nó?” vẫn truy hồi đúng sản phẩm. Toàn bộ history hợp lệ được đưa vào Gemini theo role.
- Trước khi trừ hạn mức hoặc gọi Vertex, backend kiểm tra phạm vi trên câu hiện tại. Chỉ khi câu hiện tại có
  dấu hiệu nối tiếp rõ (“cái đó”, “nó”, “loại này”...) mới dùng hai câu user gần nhất để xác nhận phạm vi.
  Vì vậy từ “Nestify” ở lượt trước không thể hợp thức hóa câu độc lập `1+1=?`. Câu ngoài phạm vi được chuyển
  hướng với `sources: []`, không gọi embedding/LLM và không tiêu hao hạn mức.
- Thông tin cụ thể về sản phẩm Nestify bắt buộc bám catalog context. Nếu retrieval không có context đủ liên
  quan, backend trả fallback cố định với `sources: []` và không gọi LLM.
- Source sản phẩm trả thêm `product_price` và `product_thumbnail` để FE dựng card thay vì chip tên đơn lẻ;
  ảnh chỉ serialize URL, không bao giờ lộ `cloudinary_id`.
1. `isInScope` — ngoài phạm vi → chuyển hướng cố định, không gọi AI và không trừ budget.
2. `checkBudget` (đếm Cache theo phút/ngày) — vượt → 429 `AI_TOKEN_BUDGET_EXCEEDED`.
3. `GenerateEmbedding` câu hỏi.
4. `RetrieveContext`: cosine distance `<0.4`, top 5 (chỉ chạy pgsql/pgvector).
5. `filterRelevantContexts`: bỏ chunk gần về vector nhưng không chia sẻ từ khóa đối tượng có nghĩa với câu hỏi (ví dụ “đàn piano” không được kéo theo bàn/giường).
6. Rỗng → trả fallback cố định (**không gọi LLM** → chống bịa).
7. Có context → Gemini tổng hợp; trả `reply` + `sources` (gồm `product_slug` để FE link `/p/:slug`).
- Vertex lỗi → **hoàn budget** (decrement) để không phạt oan, trả 503.

**FE:** floating bubble (component `ChatWidget`/`ChatPanel`) hiện cho cả guest và Customer; lịch sử giữ trong phiên (không persist).

> **Phản biện:** (1) Vì sao Outbox thay vì gọi embed trực tiếp khi save? Tách side-effect, retry an toàn (`attempts<3`), `SKIP LOCKED` cho nhiều worker. (2) Vì sao fallback khi thiếu context? Chặn LLM bịa khi catalog không có dữ liệu — điểm tin cậy. (3) Budget = **đếm request** (không phải token), Redis atomic. (4) BE **stateless** (không nhớ hội thoại) — mỗi câu độc lập; nhớ ngữ cảnh là enhancement tương lai.

---

## 10b. Personalization / Recently Viewed (tính năng cá nhân hoá)

> **Liên kết bảo vệ `J3`:** [Kịch bản Chương 4A](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §9b](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#9b-personalization-cá-nhân-hoá--recently-viewed--suggestions) · Tài/BE2 ↔ FE1.

**Actor:** Customer đã đăng nhập và xác thực. **Entry:** ProductPage fire `POST /products/{slug}/view`; các surface gọi một cache `GET /me/journey-context` dùng chung.

- **Ghi lại xem:** khi customer xem chi tiết sản phẩm (`ProductPage` mounted), FE gọi `POST /products/{slug}/view` (không chờ response, không xử lý lỗi). BE ghi `audit_logs` row: `user_id, action='product_viewed', entity_type='product', entity_id=product.id`.
- **Đọc gần đây:** `GET /me/recently-viewed?limit=10` → truy vết `product_viewed` events gần nhất của user, **dedup PHP-side** (scan events, giữ lần xem mới nhất per product) → load `products` active thực → trả đều theo `ProductResource` (id/name/slug/thumbnail/base_price/category). List **không chứa sản phẩm archived** (drop out tự động khi load). Sắp xếp **mới nhất trước**.
- **Journey Context:** backend chấm trọng số category từ phòng (10), wishlist (7), lượt xem theo recency (6→1); loại sản phẩm đã xem, đã lưu, đã đặt trong phòng và đã xuất hiện trong đơn không bị hủy. Kết quả gồm continuation, signals, tối đa 8 candidates và reason/source giải thích được.
- **Consumption:** Home render continuation; Catalog và Planner stable-rank nhưng không hide; Product callback về active room; Account quản lý consent/history. Cart/Checkout/giá/voucher không dùng ranking.
- **Control:** `PATCH /me/personalization` opt-out làm view POST no-op và context rỗng; `DELETE /me/personalization/history` chỉ xóa audit event `product_viewed`, không xóa audit nghiệp vụ khác.
- **Không nhập audit admin:** `AuditLogService::list` (dùng ở admin audit page) exclude **`BEHAVIORAL_ACTIONS`** constant chứa `['product_viewed']` → hành động xem không ghi vào audit log cho admin nhìn.

> **Phản biện:** (1) Vì sao fire-and-forget `POST /view`? Tránh chậm page load lúc user xem sản phẩm; lỗi mạng không làm user buồn. (2) Dedup PHP thay vì SQL `DISTINCT ON`? **Portable** — code chạy giống trên sqlite test lẫn Postgres prod, không phụ thuộc feature riêng của DB. (3) Vì sao chỉ trả active products? Dedup xảy ra trên tất cả events (kể cả sản phẩm bị archive sau); load products active thực → archived tự rơi ra, giá/ảnh luôn current. (4) Tách `BEHAVIORAL_ACTIONS`? Chặn hành động "duyệt thường" (bè sĩ tracking) pollute audit log quản trị (dành cho thao tác CRUD + thanh toán thực).

---

## 10c. Trợ lý SEO AI (sinh mô tả + meta, tới sinh hàng loạt) — CHI TIẾT TỪNG OPERATION

**Actor:** Admin (perm `manage_products`). Core service: `ProductDescriptionGenerator`. LLM: Vertex/Gemini `gemini-2.5-flash`, **tắt thinking** (`thinkingBudget=0`) + `maxOutputTokens=4096`.

### 10c.1 Sinh theo yêu cầu (1 SP) — ASEO1
`POST /admin/products/ai/description` (throttle:ai 15/phút) → `ProductAiController::generate`:
- `field ∈ {all, description, meta_title, meta_description}`. Nếu single-field, truyền description hiện tại làm context.
- `tone ∈ {sang_trong, than_thien, toi_gian}` → 1 dòng systemInstruction.
- `count > 1` → `generateVariations()` trả nhiều phương án (`responseSchema` ARRAY).
- `image_urls` (≤4) → fetch ảnh Cloudinary làm `inlineData` cho vision context. **SSRF guard:** chỉ fetch `https://res.cloudinary.com`, `allow_redirects=false`.
- **JSON response:** parse `candidates[0].content.parts[0].text` → decode JSON → validate fields.
- **Response:** `{data: {description, meta_title, meta_description, focus_keyword}}`.
- **Error:** Vertex fail → `AiServiceUnavailableException` → 503. Malformed JSON → log + 503.

### 10c.2 Sinh hàng loạt (Bulk) — ASEO2
`POST /admin/products/seo/bulk {scope: missing|selected, product_ids?}` → `BulkSeoController::bulk`:
1. `scope=missing`: `Product::active()->whereNull('meta_title')->orWhereNull('meta_description')`. `scope=selected`: `Product::whereIn(id, product_ids)`.
2. Loại SP đã có draft pending (`whereDoesntHave('seoDraft', status=pending)`).
3. `Bus::batch($ids->map(fn => new GenerateSeoDraftJob($id)))->allowFailures()->dispatch()`.
4. **Queue:** `GenerateSeoDraftJob` (tries=3, backoff [30,60,120], middleware `RateLimited('ai-seo')` 10/phút global).
5. **Job logic:** build input từ Product (name/category/attributes/keyword/desc/media_urls) → `ProductDescriptionGenerator::generate(input, 'all')` → validate 4 field bắt buộc (thiếu → `InvalidArgumentException` → `$this->fail($e)` → permanent fail). Thành công → `ProductSeoDraft::updateOrCreate` (status=pending).
6. **Failed:** sau 3 retry → `failed()` callback → `ProductSeoDraft::updateOrCreate` (status=failed, error message).
**Response:** `{batch_id, queued}`.

### 10c.3 Danh sách drafts — ASEO3
`GET /admin/products/seo/drafts?status=pending|failed` → `BulkSeoController::drafts`:
- `ProductSeoDraft::where('status', $status)->with('product')->latest('generated_at')->paginate(20)`.
- Map qua: id, product_id, product_name, thumbnail, status, description, meta_title, meta_description, focus_keyword, error, generated_at.

### 10c.4 Tiến độ batch — ASEO4
`GET /admin/products/seo/bulk/{batchId}` → `BulkSeoController::batch`:
- `Bus::findBatch($batchId)` → trả `{id, total, pending, processed, failed, finished}`.
- FE poll mỗi 3s để hiện tiến độ.

### 10c.5 Sửa draft — ASEO5
`PATCH /admin/products/{product}/seo/draft` → `BulkSeoController::updateDraft`:
- Chỉ cho phép nếu draft tồn tại và `status === 'pending'`.
- Update fields → recalculate `pending_draft_score` bằng `SeoScoreCalculator::compute`.

### 10c.6 Áp dụng draft — ASEO6
`POST /admin/products/{product}/seo/draft/apply` → `BulkSeoController::apply`:
- Chỉ chấp nhận draft `status === 'pending'`; trạng thái khác hoặc không tồn tại trả 404.
- Copy **non-empty fields** từ draft sang product: `description`, `meta_title`, `meta_description`, `focus_keyword`.
- `$product->fill($fields)->save()` + `$draft->update(['status' => 'applied'])`.

### 10c.7 Bỏ draft — ASEO7
`POST /admin/products/{product}/seo/draft/dismiss` → `BulkSeoController::dismiss`:
- Draft phải tồn tại (404 nếu không).
- `$draft->update(['status' => 'dismissed'])`.

### 10c.8 Rate limiting & retry
- Single generation: `throttle:ai` (15/phút per user).
- Bulk generation: `RateLimited('ai-seo')` **global** (10/phút toàn hệ thống).
- Job backoff: [30, 60, 120] giây. `InvalidArgumentException` → permanent fail (không retry).
- `allowFailures()` → 1 SP lỗi không dừng batch.

### 10c.9 Code evidence
| Op | File |
|---|---|
| ASEO1 | `ProductAiController.php:18-28`, `ProductDescriptionGenerator.php:40-80` |
| ASEO2 | `BulkSeoController.php:29-51`, `GenerateSeoDraftJob.php:70-136` |
| ASEO3 | `BulkSeoController.php:57-82` |
| ASEO4 | `BulkSeoController.php:150-165` |
| ASEO5 | `BulkSeoController.php:85-110` |
| ASEO6 | `BulkSeoController.php:116-134` |
| ASEO7 | `BulkSeoController.php:137-147` |

---

## 10d. Media Library (thư viện ảnh dùng chung) — ĐÃ BUILD 2026-07-08

**Actor:** Admin (perm `manage_products`). **Entry:** `admin/media` (thư viện), `admin/products/{id}/media*` (gắn ảnh vào SP), `admin/categories` (ảnh danh mục).

**Vì sao đổi:** trước đây `product_media` **vừa là** ảnh vừa là lượt gắn — mỗi row giữ `cloudinary_id` riêng, xoá 1 row = xoá luôn file Cloudinary. Muốn **tái dùng** 1 ảnh cho nhiều SP/danh mục thì phải tách **asset** (file thật) khỏi **lượt gắn** (attachment). `product_media` được **tái cấu trúc thành bảng junction**; asset thật chuyển sang bảng mới `media_assets`.

- **Upload vào thư viện:** `MediaLibraryController::store` → `UploadLibraryMediaRequest` (validate `type in:image,video`, `file` mimes/size theo type, `alt_text` optional) → `MediaService::uploadToLibrary(UploadedFile, MediaType, ?alt)` → Cloudinary `uploadApi()->upload(...)` (transformation ảnh/video như cũ) → `MediaAsset::create([...])` (lưu `cloudinary_id/url/type/alt_text/width/height/bytes/original_filename` lấy từ response Cloudinary) → trả `MediaAssetResource`. Cloudinary lỗi → `MediaUploadException` → controller bắt, trả `503 MEDIA_UPLOAD_FAILED` (không phải 500 — lỗi phụ thuộc ngoài, client nên thử lại).
- **Danh sách thư viện:** `MediaLibraryController::index` — `withCount(['attachments','categories'])`, filter `type`/`search` (tách từ khóa theo khoảng trắng, không phân biệt hoa/thường; mỗi từ phải khớp `original_filename` hoặc `alt_text`)/`unused` (`whereDoesntHave` cả 2 quan hệ — **không** dùng `having()` trên cột đếm vì SQLite từ chối HAVING không gắn GROUP BY khi phân trang, `whereDoesntHave` portable cả 3 driver), offset pagination 24/trang, `usage_count = attachments_count + categories_count` gán tay vào từng item.
- **Gắn vào sản phẩm (attach):** `ProductMediaController::attach` → `AttachMediaRequest` (`media_asset_ids.*` phải `exists:media_assets,id`; `variant_id` nếu có phải `exists:product_variants,id` **scope theo `product_id` của route**) → `MediaService::attachToProduct(Product, assetIds, ?variantId)` (trong `DB::transaction`, tạo hàng loạt `ProductMedia` nối tiếp `sort_order` sau giá trị max hiện tại) → controller trả `product->media()->orderBy('sort_order')->get()` (danh sách đầy đủ, đã eager-load `asset` qua Resource) dạng `[ProductMediaResource]`.
- **Gỡ (detach) khỏi sản phẩm:** `ProductMediaController::destroy` — kiểm `media->product_id === product->id` (403 nếu không khớp, tự làm rõ ràng hơn route-model-binding ngầm) → `MediaService::detach(ProductMedia)` = **chỉ xoá row junction**, **không gọi Cloudinary**, asset vẫn sống (có thể đang gắn ở SP/variant/danh mục khác) → `204`.
- **Upload trực tiếp cho SP (giữ nguyên endpoint cũ):** `POST .../products/{product}/media` (`ProductMediaController::store`) giờ **upload vào thư viện rồi tự attach luôn** (`MediaService::upload` gọi `uploadToLibrary` + tạo `ProductMedia`) — vẫn trả `ProductMediaResource` y hệt hợp đồng cũ, nhưng asset đó giờ cũng xuất hiện trong thư viện chung.
- **Xoá cứng khỏi thư viện (có chặn):** `MediaLibraryController::destroy` → `MediaService::deleteAsset(MediaAsset)` → gọi `usageCount()` (= đếm `attachments()->count() + categories()->count()`, định nghĩa 1 chỗ trên `MediaAsset` model) → **>0** ném `MediaInUseException` (mang theo `usageCount`) → controller bắt, trả `409 MEDIA_IN_USE` kèm `error.details.usage_count`; **=0** → Cloudinary `destroy` + xoá row → `204`. DB `restrictOnDelete` trên FK `product_media.media_asset_id` là lớp chặn cuối (không cho xoá khi còn tham chiếu, kể cả nếu code check bị bỏ sót).
- **Ảnh danh mục qua thư viện:** admin `CategoryController::store/update` nhận thêm `media_asset_id` (nullable, `exists:media_assets,id`) bên cạnh `image_url`/`image_public_id` cũ (giữ để **backward-compat**) → `AdminCategoryResource.image_url = asset?->url ?? image_url` và giữ các identifier phục vụ form admin. Public `CategoryResource` chỉ trả dữ liệu storefront, không serialize `image_public_id`/`media_asset_id`.

**Data model:**
- **`media_assets` (bảng mới):** asset thật — `cloudinary_id` (unique, **không bao giờ** lộ ra API), `url`, `type` (enum `MediaType`), `alt_text`, `width`/`height`/`bytes` (nullable, lấy từ Cloudinary response), `original_filename`.
- **`product_media` (tái cấu trúc thành junction):** giữ `id, product_id (cascadeOnDelete), variant_id (nullable), sort_order`; **thêm** `media_asset_id` FK → `media_assets` **`restrictOnDelete`**; **bỏ** `cloudinary_id/url/type/alt_text` (chuyển hết sang asset).
- **`categories`:** thêm `media_asset_id` FK → `media_assets`, nullable, `nullOnDelete`. `image_url`/`image_public_id` giữ lại (đọc/ghi backward-compat), không bị xoá.
- **3 migration theo thứ tự** (chạy tuần tự, migration sau phụ thuộc migration trước):
  1. `2026_07_09_000000_create_media_assets_table` — tạo bảng mới, không đụng bảng cũ.
  2. `2026_07_09_000001_add_media_asset_id_to_product_media_and_categories` — thêm cột FK **nullable** vào cả 2 bảng (chưa ràng buộc, để backfill chạy được).
  3. `2026_07_09_000002_backfill_media_assets` — **idempotent** (mọi thao tác đều `WHERE media_asset_id IS NULL`, chạy lại không tạo trùng): với mỗi `product_media` chưa có asset → tạo 1 `media_assets` row từ 4 cột cũ + gán `media_asset_id`; tương tự cho `categories` có ảnh (`image_public_id` không null); sau đó **drop 4 cột cũ khỏi `product_media`** (`cloudinary_id/url/type/alt_text`) + cố **tighten `media_asset_id` NOT NULL** — nhưng **SQLite không ALTER COLUMN NOT NULL tại chỗ được**, nên bước tighten bị `if (DB::getDriverName() !== 'sqlite')` bỏ qua khi test (SQLite); MySQL/Postgres (prod) vẫn siết non-null bình thường.

> **Phản biện:** (1) Vì sao repurpose `product_media` thành junction thay vì bảng mới song song? Giữ nguyên `product.media()`, `ProductMediaResource`, và toàn bộ route media hiện có — chỉ đổi **nguồn** của `url`/`type`/`alt_text` sang asset, tránh viết lại logic đã test kỹ. (2) Vì sao detach ≠ delete? Reuse là mục tiêu chính — gỡ khỏi 1 SP không được phép xoá ảnh nếu SP/danh mục khác còn dùng; xoá cứng chỉ cho phép khi `usage_count=0`, có `restrictOnDelete` ở DB làm lớp chặn cuối. (3) Vì sao `whereDoesntHave` thay vì `having()` cho filter `unused`? SQLite (môi trường test) từ chối HAVING không gắn GROUP BY trên query con của pagination — `whereDoesntHave` chạy đúng trên cả SQLite/MySQL/Postgres. (4) Vì sao SQLite bỏ qua bước tighten NOT NULL? Giới hạn kỹ thuật của SQLite (không ALTER COLUMN tại chỗ) — chấp nhận nullable ở môi trường test, prod (MySQL/Postgres) vẫn siết đúng.

### 10d.1 Asset, attachment và external side effect — CHI TIẾT TỪNG OPERATION

#### Upload media kèm attach vào SP (AM1)
`POST /admin/products/{product}/media` → `UploadMediaRequest` (validate file type/size) → `ProductMediaController::store` → `MediaService::upload(MediaUploadDTO)`:
1. `uploadToLibrary(file, type, null)` → Cloudinary upload API → tạo `MediaAsset` row (`cloudinary_id`, `url`, `type`, `alt_text`, `width`, `height`, `bytes`, `original_filename`)
2. **Transaction:** tạo `ProductMedia` row (`product_id`, `media_asset_id`, `variant_id`, `sort_order = max+1`)
**Response:** 201 `ProductMediaResource`. **Error:** Cloudinary fail → `MediaUploadException` → 503 `MEDIA_UPLOAD_FAILED`.
**Side effect:** Cloudinary upload ngoài transaction → nếu DB insert fail sau khi Cloudinary OK → orphan asset trên Cloudinary. Không có distributed transaction.

#### Attach asset từ thư viện vào SP (AM2)
`POST /admin/products/{product}/media/attach` → `AttachMediaRequest` (`media_asset_ids[]` phải `exists:media_assets,id`) → `ProductMediaController::attach` → `MediaService::attachToProduct(product, ids, ?variantId)`:
**Transaction:** `DB::transaction` → tìm max `sort_order` → tạo batch `ProductMedia` rows nối tiếp.
**Validation:** `variant_id` nếu có phải `exists:product_variants,id` scope theo `product_id`.
**Response:** 200 `ProductMediaResource[]` (full list sau attach).

#### Reorder media (AM3)
`PATCH /admin/products/{product}/media/reorder` → `ProductMediaController::reorder` → validate `ids[]` array → `MediaService::reorder(product, ids)`:
1. Pluck tất cả `product.media.id` → check `array_diff` → nếu có ID lạ → 422.
2. **Transaction:** loop `ids` → update `sort_order` từng row.
**Response:** 200 `ProductMediaResource[]` (list đã sắp xếp).

#### Cập nhật tag variant cho media (AM4)
`PATCH /admin/products/{product}/media/{media}` → `ProductMediaController::update`:
1. **Ownership check:** `$media->product_id !== $product->id` → 403.
2. Validate `variant_id` (nullable, phải `exists:product_variants,id` WHERE `product_id`).
3. `$media->update(['variant_id' => $data['variant_id']])`.
**Response:** 200 `ProductMediaResource`.

#### Detach media khỏi SP (AM5)
`DELETE /admin/products/{product}/media/{media}` → `ProductMediaController::destroy`:
1. **Ownership:** `$media->product_id !== $product->id` → 403.
2. `MediaService::detach($media)` → **chỉ xoá row junction** (`$attachment->delete()`). Asset + Cloudinary file sống.
**Response:** 204.

#### Library — List (ML1)
`GET /admin/media?type=&search=&unused=1` → `MediaLibraryController::index`:
- `MediaAsset::withCount(['attachments','categories'])->latest()`
- Filter `type` (image/video), `search` (mọi từ khóa khớp không phân biệt hoa/thường trên `original_filename`/`alt_text`), `unused` (`whereDoesntHave` cả 2 quan hệ — portable SQLite/MySQL/Postgres)
- Paginate 24/trang. `usage_count = attachments_count + categories_count` gán tay.
**Response:** `{data: MediaAssetResource[], meta: {pagination}}`.

#### Library — Upload (ML2)
`POST /admin/media` → `UploadLibraryMediaRequest` (validate `type in:image,video`, file mimes/size) → `MediaLibraryController::store` → `MediaService::uploadToLibrary(file, type, alt)` → Cloudinary upload → `MediaAsset::create(...)`.
**Response:** 201 `MediaAssetResource`. **Error:** 503 `MEDIA_UPLOAD_FAILED`.

#### Library — Update alt_text (ML3)
`PATCH /admin/media/{asset}` → validate `alt_text` (nullable, max:255) → `$asset->update(...)` → 200.

#### Library — Delete asset (ML4)
`DELETE /admin/media/{asset}` → `MediaLibraryController::destroy` → `MediaService::deleteAsset($asset)`:
1. `$asset->usageCount()` (attachments + categories) > 0 → `MediaInUseException` → 409 `MEDIA_IN_USE` + `usage_count`.
2. Cloudinary `destroy` (best-effort: `try/catch` → `Log::warning`).
3. `$asset->delete()` (hard delete).
**DB guard:** FK `product_media.media_asset_id` → `media_assets` `restrictOnDelete` — chặn xoá asset khi còn attachment.
**Rủi ro:** Cloudinary delete fail → DB row vẫn bị xoá → orphan item trên Cloudinary. Ngược lại, DB delete fail → Cloudinary object đã bị xoá → broken URL.

#### Code evidence
| Op | File |
|---|---|
| AM1 | `ProductMediaController.php:43-63`, `MediaService.php:47-61` |
| AM2 | `ProductMediaController.php:105-120`, `MediaService.php:227-240` |
| AM3 | `ProductMediaController.php:170-194`, `MediaService.php:161-185` |
| AM4 | `ProductMediaController.php:132-161` |
| AM5 | `ProductMediaController.php:77-95`, `MediaService.php:245-248` |
| ML1 | `MediaLibraryController.php:20-57` |
| ML2 | `MediaLibraryController.php:59-73`, `MediaService.php:196-222` |
| ML3 | `MediaLibraryController.php:76-81` |
| ML4 | `MediaLibraryController.php:83-95`, `MediaService.php:262-278` |

Reorder kiểm tất cả ID thuộc đúng product rồi cập nhật sort order; route literal `/media/reorder` đứng trước wildcard `{media}` để không bị route-model binding hiểu `reorder` là ID. Variant attachment phải thuộc product tương ứng. **Needs human confirmation:** Cloudinary lifecycle, backup, CDN invalidation và production upload preset/CORS không suy ra được từ repository.

### 10e. Tính toàn vẹn tổ hợp variant

`products.variant_options` định nghĩa tập option/giá trị hợp lệ. Server canonical hoá attributes theo option order thành `variantSignature`, yêu cầu không thiếu/thừa option và mọi value phải nằm trong danh sách; tên variant được derive từ các label theo cùng order. Create/bulk/update đều chạy lại invariant và unique combination, nên frontend Cartesian generator chỉ là UX preview—không thể bypass server bằng direct API. Bulk chạy transaction: một row sai/duplicate làm rollback cả batch. JSON object key order không phải identity; signature canonical mới là identity.

Option hiển thị có ba loại: `text`, màu trơn `color` bắt buộc hex, và vân vật liệu `surface` bắt buộc ảnh swatch cùng `material_kind`. Vân gỗ/đá/vải/da không được giả lập bằng một màu phẳng; storefront hiển thị ảnh kèm label.

### 10f. Address CRUD & địa chỉ mặc định

**Actor:** Customer (auth:sanctum + verified). **Entry:** `GET/POST /addresses`, `PATCH/DELETE /addresses/{id}`, `PATCH /addresses/{id}/default`.

#### List ← `AddressService::list`
`$user->addresses()->orderByDesc('is_default')->get()` — collection, không paginate.

#### Create ← `AddressService::store`
```php
if (! $user->addresses()->exists()) { $data['is_default'] = true; }
$user->addresses()->create($data);
```
Client KHÔNG gửi `is_default`. Địa chỉ đầu tự động default. Race: 2 request đồng thời tạo "đầu tiên" → check-then-create không lock → 1 request vướng unique conflict partial index `WHERE is_default=true`. DB index là backstop.

#### Update ← `AddressService::update`
`$address->update($data)` — đơn giản, không transaction. Ownership qua route model binding scope `$user->addresses()`.

#### Delete ← `AddressService::delete`
`$address->delete()` — xoá cứng. Nếu xoá default, user không còn default tới khi tạo/set mới.

#### Set default ← `AddressService::setDefault` (có transaction)
```php
DB::transaction(function () use ($user, $address) {
    $user->addresses()->update(['is_default' => false]);
    $address->update(['is_default' => true]);
});
```
Ownership: `$user->addresses()->findOrFail($addressId)`. Invariant: partial unique index. 2 request race → 1 thua rollback.

**Code evidence:** `AddressService.php:15-62`, `AddressController.php`, route `routes/api.php:80-82`, middleware `auth:sanctum`+`verified`.

---

## 11. Khu vực Admin

> **Liên kết bảo vệ `J6`, `J12`:** [Kịch bản Chương 2–3](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §10–§10c](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#10-khu-vực-admin-back-office) · Tài/BE2 phụ trách Admin–audit; Bảo/BE1 phụ trách RBAC ↔ FE4.

**Actor:** Admin (mỗi nhóm 1 permission). **Entry:** prefix `/admin/*`.

### 11.1 Admin Category CRUD
| Op | Route | Method | Permission | Controller | Service | DB | Dependency rule | FE |
|---|---|---|---|---|---|---|---|---|
| List | `/admin/categories` | GET | manage_categories | AdminCategoryController::index | — | SELECT categories (tree) | — | useCategories → admin nav |
| Create | `/admin/categories` | POST | manage_categories | AdminCategoryController::store | CategoryService::create | INSERT categories | Max 2 cấp (parent_id nested); gắn media_asset_id nếu có | CategoryFormModal → invalidate |
| Update | `/admin/categories/{id}` | PATCH | manage_categories | AdminCategoryController::update | CategoryService::update | UPDATE categories | Cleanup Cloudinary old image (best-effort) | CategoryFormModal → invalidate |
| Delete | `/admin/categories/{id}` | DELETE | manage_categories | AdminCategoryController::destroy | CategoryService::delete | DELETE categories | Chặn nếu còn active products hoặc children | Confirm → invalidate |

### 11.2 Admin Voucher CRUD
| Op | Route | Method | Permission | Controller | Service | DB | Validation | FE |
|---|---|---|---|---|---|---|---|---|
| List | `/admin/vouchers` | GET | manage_vouchers | AdminVoucherController::index | VoucherService | SELECT vouchers (paginate) | — | useVouchers → table |
| Create | `/admin/vouchers` | POST | manage_vouchers | AdminVoucherController::store | VoucherService::create | INSERT vouchers | code unique; type in [percentage,fixed]; tiền `DECIMAL(12,2)`; percentage ≤ 100; max_usage_per_user ≥ 1 | VoucherFormModal → invalidate |
| Show | `/admin/vouchers/{id}` | GET | manage_vouchers | AdminVoucherController::show | — | SELECT voucher | — | Edit form prefill |
| Update | `/admin/vouchers/{id}` | PATCH | manage_vouchers | AdminVoucherController::update | VoucherService::update | UPDATE vouchers | Same rules as create | VoucherFormModal → invalidate |
| Delete | `/admin/vouchers/{id}` | DELETE | manage_vouchers | AdminVoucherController::destroy | VoucherService::delete | DELETE vouchers | — | Confirm → invalidate |

### 11.3 Admin Order Management
**List:** `GET /admin/orders` → `AdminOrderController::index` — 12 dòng/trang; `q` tìm không phân biệt hoa thường theo mã đơn, tên/email khách hoặc mã vận đơn, đồng thời kết hợp độc lập với filter order status/payment và nhóm `status_group=closed`. `has_return=1` + `return_status` cấp dữ liệu cho hàng đợi `/admin/returns`. FE giữ search/filter/page trên URL để drill-down rồi quay lại không mất ngữ cảnh. **Show:** `GET /admin/orders/{id}` → detail kèm items, latest payment, audit hủy, shipping address và timeline chuyển trạng thái đã allow-list (actor/time/carrier/tracking/reason); FE dùng payment/audit để hiện nghĩa vụ hoàn PayOS và bằng chứng fulfillment thay vì suy đoán từ status hiện tại.
PayOS pending được chia thành hàng đợi còn thao tác (`payment_queue=payos_pending_actionable`) và dữ liệu đã hủy cần đối soát (`payment_queue=legacy_cancelled_pending`). Scheduler hỏi trực tiếp PayOS cho cả dữ liệu legacy: provider failed mới đóng payment thành `failed/gateway_failed`; provider paid đi qua canonical payment-event path và tạo `PAID_AFTER_CANCELLATION`. Không suy đoán kết quả tiền từ `orders.status`.
**Transition:** `PATCH /admin/orders/{id}/status {status}` → `AdminOrderController::updateStatus` → `OrderService::transition`. Khi admin xác nhận một đơn PayOS `pending_confirmation` có payment `pending|failed`, controller gọi `PaymentService::reconcile` trước để hỏi trạng thái authoritative từ PayOS; `PAID` đi qua canonical payment-event path rồi request tiếp tục sang `processing`, còn `PENDING` vẫn bị `OrderService` chặn. Canonical state machine: `pending_confirmation→processing|cancelled`, `processing→shipped|cancelled`, `shipped→delivered|delivery_failed`, `delivery_failed→returned_to_store`, `returned_to_store→cancelled`; legacy readers may still encounter `pending_payment|paid`. `delivery_failed` requires a reason. Cancelled calls `reverseOrderHolds` (release/restock inventory + release voucher) and uses the immutable refund workflow when money was paid.
**Shipment evidence:** `PATCH /admin/orders/{id}/shipment {carrier_name, tracking_number}` → `OrderService::updateShipmentMetadata`. Endpoint chỉ nhận đơn đang `shipped`, khóa row rồi cập nhật metadata mà không đổi `status` hoặc `shipped_at`; retry cùng payload là no-op và không ghi audit trùng. Admin detail chỉ hiện “Bổ sung mã vận đơn” khi bằng chứng tracking còn thiếu.
**Refund:** `POST /admin/orders/{id}/refund {amount?, reason?}` (perm `refund`) → `PaymentService::refund` — partial chỉ ghi tiền; full restock + cancel order.

### 11.4 Admin User List
`GET /admin/users` → `UserController::index` → `UserService::list(search?, type?, role?, perPage=20)`. Filter: `type=staff` (has non-customer role), `type=customer` (only customer role), `role=<name>` (narrow to role). Pagination offset 20/trang. Response: `UserResource` kèm roles.

### 11.5 Admin Dashboard
`GET /admin/dashboard` (perm `view_dashboard`) → `DashboardController::index`, nhận khoảng ngày và interval `day|week|month` tại boundary `Asia/Ho_Chi_Minh`. Tiền đã thu dùng `payments.paid_at`, hoàn tiền dùng `refunds.completed_at`; COD pending chỉ vào khoản phải thu. `units_sold` và các xếp hạng bán hàng chỉ cộng order `delivered` theo `delivered_at`. `business_insights` tách số đơn mới/hủy trong kỳ, nghĩa vụ hoàn hiện tại, hiệu quả voucher, khách mua mới/quay lại; đồng thời xếp hạng sản phẩm bán nhiều/ít, bán đều theo số tuần có giao, voucher dùng nhiều/ít và khách theo giá trị đơn đã giao. Khối vận hành Flash Sale tách snapshot quota/allocated/released/remaining hiện tại khỏi delivered units/revenue theo kỳ, đồng thời trả tối đa mười biến thể để drill-down sang sản phẩm. Dashboard tổng hợp payment PayOS `refunded` chưa hoàn tay; hoàn tất qua endpoint có mã tham chiếu và audit lũy đẳng. Mỗi operations queue link tới danh sách đơn có status/payment filter tương ứng. Payload tồn kho cũ được giữ additive để tương thích/diagnostic nhưng Admin UI không quảng bá ledger hay workbench như một phân hệ kho độc lập.

### 11.6 Health Check (AD2)
**Actor:** Admin (perm `view_health`). **Trigger:** Monitoring system polling.
**Route:** `GET /admin/health/deep`, auth:sanctum, check.permission:view_health.
**Controller:** `HealthController::deep`.
**Checks:** (1) DB: `DB::select('SELECT 1')`, (2) Redis: `Cache::set('health', 1)` then `Cache::get`, (3) Queue connection check.
**Response:** JSON health status. Failure -> 500 (từng check riêng ném exception).
**Rủi ro:** Response có thể leak infrastructure details nếu không sanitize. Không chứng minh queue worker/scheduler đang chạy.
**Code evidence:** `HealthController.php`.

### 11.7 Review Moderation
| Op | Route | Method | Permission | Controller | Service | DB | Side effect | FE |
|---|---|---|---|---|---|---|---|---|
| List | `/admin/reviews` | GET | moderate_reviews | ReviewModerationController::index | ReviewService::listPending | SELECT reviews có risk flag (pending, cursor) + product/order context | — | Exception queue |
| Approve | `/admin/reviews/{id}/approve` | PATCH | moderate_reviews | ReviewModerationController::approve | ReviewService::approve | UPDATE reviews.status=approved | Notify user (ReviewApprovedNotification); Observer → Outbox (RAG index) | Toggle → invalidate |
| Reject | `/admin/reviews/{id}/reject` | PATCH | moderate_reviews | ReviewModerationController::reject | ReviewService::reject | UPDATE reviews.status=rejected | — | Toggle → invalidate |

### 11.8 Room Drafts (guest → customer bridge)
| Op | Route | Method | Auth | Controller | Service | DB |
|---|---|---|---|---|---|---|
| Store | `/room-drafts` | POST | public (throttle:30,1) | RoomDraftController::store | RoomDraftService | INSERT room_drafts (token-based, 30-day expiry) |
| Show | `/room-drafts/current` | GET | public (throttle:60,1) | RoomDraftController::show | RoomDraftService | SELECT by draft_token (header/cookie) |
| Update | `/room-drafts/current` | PUT | public (throttle:30,1) | RoomDraftController::update | RoomDraftService | UPDATE room_drafts |
| Claim | `/room-drafts/claim` | POST | auth:sanctum, verified (throttle:room-draft-claim) | RoomDraftController::claim | RoomDraftService | UPDATE room_drafts.user_id = auth()->id() (one-shot) |

### 11.9 Cloudinary Sign (CL1)
**Actor:** Customer (auth:sanctum+verified). **Trigger:** Rich-text editor cần upload ảnh qua Cloudinary trực tiếp.
**Route:** `POST /media/sign {timestamp, folder?}`, auth:sanctum+verified, không có throttle riêng.
**Controller:** `PaymentWebhookController::signMedia` -> validate timestamp (required, integer), folder (optional, string).
**Logic:** `ksort($params)` -> nối `key=value&...` -> `sha1(string . API_SECRET)`.
**Response:** `{data: {signature, api_key, cloud_name, timestamp}}`.
**Security:** `API_SECRET` chỉ ở server. Client dùng response để POST trực tiếp Cloudinary. Timestamp cũ -> Cloudinary từ chối.
**Code evidence:** `PaymentWebhookController.php:27-55`.

### 11.10 Generic Upload (AG1)
**Actor:** Admin (auth:sanctum). **Trigger:** Form upload trong admin panel.
**Route:** `POST /admin/uploads`, auth:sanctum (không verified middleware, không permission middleware - authorize trong Request).
**Validation:** `UploadAssetRequest` authorize `manage_products` hoặc `manage_categories`. Validate file MIME, size.
**Controller:** `UploadController::store` -> kind-driven routing.
**Logic:** Kind `image`/`video` -> MediaService (Cloudinary). Kind `model` -> VariantModelStorage (R2).
**Response:** URL của file đã upload. **Error:** Cloudinary/R2 fail -> 503. Validation fail -> 422.
**Security:** File size và MIME được validate server-side. Không cho phép upload script/executable.
**Code evidence:** `UploadController.php`, `UploadAssetRequest.php`.

### 11.11 Admin Product CRUD — CHI TIẾT

**Actor:** Admin (perm `manage_products`). **Entry:** `/admin/products` prefix.

#### List (AP1)
`GET /admin/products` → `AdminProductController::index` → `Product::with(['category', 'variants'])->latest()->paginate(20)`. Offset pagination. Response: `{data: AdminProductResource[], meta: {total, last_page, page}}`.

#### Create (AP2)
`POST /admin/products` → `AdminProductController::store` → `CreateProductRequest` validates (`name`,`slug`,`category_id` required; `slug` unique; `description`,`meta_title`,`meta_description`,`focus_keyword`,`attributes`,`variant_options`,`status` optional) → `ProductService::create($data)` → `DB::transaction` → `Product::create($data)` → load category → return 201.
- **Observer:** `ProductObserver::created` → ghi `outbox_events` (product index).
- **FE:** `AdminProductCreatePage` → 4 tabs (Thông tin · Biến thể · Mô tả & SEO · Hình ảnh). Tab Biến thể + Hình ảnh disabled đến khi product_id có. Slug tự động từ name (qua `slugify`) cho đến khi user chỉnh tay.

#### Show (AP3)
`GET /admin/products/{product}` → implicit binding → `AdminProductController::show` → load `category`, `variants`, `media`, `seoDraft`. Response: `AdminProductResource`. Dùng cho admin edit page (deep-link/refresh).

#### Update (AP4)
`PATCH /admin/products/{product}` → `AdminProductController::update` → `UpdateProductRequest` → `ProductService::update($id, $data)` → `Product::findOrFail($id)` → `$product->update($data)` → fresh + load category.
- **Observer:** `ProductObserver::updated` → ghi `outbox_events` nếu name/description/attributes thay đổi.
- **min_price ảnh hưởng:** Không trực tiếp — chỉ variant thay đổi mới trigger `refreshMinPrice`.
- **Validation:** `slug` unique (bỏ qua chính nó).

#### Archive (AP5)
`DELETE /admin/products/{id}` → `AdminProductController::destroy` → `ProductService::delete($id)` → `Product::findOrFail($id)` → `$product->delete()` (soft delete — Laravel `SoftDeletes` nếu có, hoặc hard delete tùy migration). Response: 204.
- **Không gọi Cloudinary** — media assets vẫn sống trong library.

### 11.12 Admin Variant — CHI TIẾT

#### Create variant (AV1)
`POST /admin/products/{id}/variants` → `AdminProductVariantController::store` → validate inline (`sku` optional unique, `price` required ≥0, `stock_quantity` required ≥0, `attributes` nullable array) → `ProductService::createVariant($id, $data)`.
**Service logic (ProductService.php:201-242):**
1. Nếu product có `variant_options`: bắt buộc `attributes` không rỗng → validate labels thuộc option values → validate đủ tất cả option → derive variant name từ labels → tạo `options_key` bằng `variantSignature` (nối label theo option order, sep `\x01`) → check trùng signature (422 nếu có).
2. Nếu product không có options: `options_key=null`, tên variant phải nhập tay.
3. SKU trống → auto-generate: `Str::upper(Str::slug(product.slug))` + sequence `-01,-02...` (loop đến khi unique).
4. `$product->variants()->create($data)`.
5. **Observer:** `ProductVariantObserver::saved` → `refreshMinPrice()`.
**Response:** 201 `AdminProductVariantResource`.
**Error:** 404 (product ko tồn tại), 422 (validation: trùng combination, thiếu option), UniqueConstraintViolationException (race → 422 "Tổ hợp thuộc tính này đã có biến thể").

#### Bulk create variants (AV2)
`POST /admin/products/{id}/variants/bulk` → `AdminProductVariantController::bulkStore` → validate `variants[]` array (mỗi item: attributes, price, stock_quantity) → pre-validate attributes match options → `ProductService::bulkCreateVariants($productId, $rows)`.
**Service logic (ProductService.php:317-344, trong transaction):**
1. Load existing variants → map to signatures.
2. Với mỗi row: tạo signature → skip nếu đã tồn tại (idempotent).
3. Gọi `createVariant` cho từng row mới.
4. Transaction: nếu 1 row sai/duplicate → rollback cả batch.
**Response:** 201 collection tất cả variants của product.

#### Update variant (AV3)
`PATCH /admin/variants/{id}` → `AdminProductVariantController::update` → validate inline (`name`,`price`,`stock_quantity`,`attributes`,`model_3d_url`,`is_active` — tất cả optional) → `ProductService::updateVariant($id, $data)`.
**Service logic (ProductService.php:351-382):**
1. Nếu `attributes` thay đổi và product có options: re-validate match + cover + derive name + signature + check trùng (loại trừ chính nó).
2. `$variant->update($data)`.
3. **Observer:** `ProductVariantObserver::saved` → `refreshMinPrice()`. `::updated` → nếu `wasChanged('stock_quantity')` và available chuyển ≤0→>0 → dispatch `VariantRestocked`.
**Response:** `AdminProductVariantResource`.

### 11.13 Code evidence

| Op | Controller | Service method | File |
|---|---|---|---|
| AP1 | AdminProductController::index | (inline query) | `Admin/ProductController.php:22-36` |
| AP2 | AdminProductController::store | ProductService::create | `Admin/ProductController.php:55-62`, `ProductService.php:158-168` |
| AP3 | AdminProductController::show | (implicit binding) | `Admin/ProductController.php:45-50` |
| AP4 | AdminProductController::update | ProductService::update | `Admin/ProductController.php:67-80`, `ProductService.php:175-183` |
| AP5 | AdminProductController::destroy | ProductService::delete | `Admin/ProductController.php:85-96`, `ProductService.php:190-196` |
| AV1 | AdminProductVariantController::store | ProductService::createVariant | `Admin/ProductVariantController.php:22-57`, `ProductService.php:201-242` |
| AV2 | AdminProductVariantController::bulkStore | ProductService::bulkCreateVariants | `Admin/ProductVariantController.php:62-84`, `ProductService.php:317-344` |
| AV3 | AdminProductVariantController::update | ProductService::updateVariant | `Admin/ProductVariantController.php:89-111`, `ProductService.php:351-382` |
| OB1 | (observer) | ProductVariantObserver::saved/deleted | `ProductVariantObserver.php:21-38` |

### 11.14 Scheduler — Prune failed jobs (S4)
`queue:prune-failed` (daily, no `withoutOverlapping`) → Laravel built-in `QueuePruneCommand`. Xoá bản ghi `failed_jobs` cũ hơn 24 giờ. Không có business logic tùy chỉnh, không side effect khác ngoài DELETE. Idempotent — chạy nhiều lần không thay đổi kết quả.

### 11.15 Observer operations (OB2-OB4)
- **OB2 (Restock notify):** `ProductVariantObserver::updated` → `wasChanged('stock_quantity')` + available ≤0→>0 → `VariantRestocked::dispatch` → `SendRestockNotifications` (queued mail). Chỉ trigger với Eloquent `save()`, không trigger với `DB::update` thô.
- **OB3 (Product Outbox):** `ProductObserver::created` (luôn) + `::updated` (khi `wasChanged(['name','description','attributes'])`). Ghi `outbox_events`.
- **OB4 (Review Outbox):** `ReviewObserver::updated` → khi status chuyển sang `approved`. Ghi `outbox_events`.

---

## 12. RBAC (phân quyền 3 lớp) — CHI TIẾT TỪNG OPERATION

> **Liên kết bảo vệ `J1`, `J12`:** [Kịch bản Chương 2–3](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §10a–§11](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#10a-i-quản-lý-role-động-rbac-sub-project-2) · Tài/BE2 phụ trách xác thực và quản trị tài khoản; Bảo/BE1 phụ trách RBAC ↔ FE4.

### 12.0 Permission middleware — cách hoạt động
`CheckPermission::handle` (alias `check.permission:<slug>`):
1. `$user = $request->user()` → null → 401.
2. `Gate::before`: nếu `$user->hasRole('super_admin')` → bypass mọi check.
3. `$user->can($permission)` → `$user->hasPermission($slug)` → kiểm `$roles->permissions->contains('slug', $slug)` (bất kỳ role nào có).
4. Từ chối → `logDenied(...)` → `AuditLog::create(action='access.denied', new_values={permission, method, path})` (try/catch → nuốt lỗi) → 403.
5. **Chỉ ghi denial cho user đã login** — 401 không ghi (tránh bot spam).

### 12.1 Role list (AR1)
`GET /admin/roles` → `RoleController::index` → load role, permission và số user. Riêng `customer.users_count` dùng định nghĩa nghiệp vụ tương thích ngược: đếm user không có role nào khác `customer`, nên gồm cả khách cũ `roles: []` và khách mới chỉ có role `customer`, nhưng loại mọi tài khoản có role staff. Response: `RoleResource[]` với `locked` (bool = `name ∈ {super_admin,customer}`), `permissions[]` (slug), `users_count`.

### 12.2 Role create (AR2)
`POST /admin/roles {display_name, permissions[]?}` → `StoreRoleRequest` → `name = Str::slug(display_name, '_')` → validate unique → `RoleService::create(name, displayName, permissions)`.
**Transaction:** `DB::transaction` → `Role::create` + `permissions()->sync(ids)` + `AuditLog(action='role.create')`.

### 12.3 Role update (AR3)
`PATCH /admin/roles/{role} {display_name, permissions[]}` → `UpdateRoleRequest` → `RoleService::update`:
- `assertMutable`: chặn `super_admin`, `customer` (403).
- **Transaction:** update `display_name` + `permissions()->sync` + `AuditLog(action='role.update')`. **Name bất biến.**

### 12.4 Role delete (AR4)
`DELETE /admin/roles/{role}` → `RoleService::delete`:
- `assertMutable` (403 nếu system role).
- `$role->users()->count()` > 0 → `RoleInUseException` → 409 `ROLE_IN_USE` + `users_count`.
- **Transaction:** `AuditLog(action='role.delete')` → `$role->delete()` (cascade pivot).

### 12.5 Permission catalogue (AR5)
`GET /admin/permissions` → `PermissionController::index` → `Permission::orderBy('slug')->get()` → `PermissionResource {slug, display_name}`. Read-only catalogue cho ma trận checkbox FE.

### 12.6 Audit log list (AA1)
`GET /admin/audit-logs?entity_type=&action=` → `AuditLogController::index` → `AuditLogService::list($entityType, $action, perPage=50)`.
- Filter `entity_type` AND `action`. Exclude `BEHAVIORAL_ACTIONS = ['product_viewed']` (lọc trước).
- Paginate 50/trang. Response: `{data: AuditLogResource[], meta: {pagination}}`.

### 12.7 Audit write failure
- `CheckPermission::logDenied`: bọc `try/catch` → nếu DB fail, `Log::warning` → **vẫn trả 403**.
- Các AuditLog khác (order cancel, role update, payment refund...): **không** bọc try/catch → lỗi sẽ propagate.

### 12.8 Code evidence
| Op | File |
|---|---|
| AR1 | `RoleController::index` |
| AR2 | `RoleController::store`, `RoleService.php:18-29` |
| AR3 | `RoleController::update`, `RoleService.php:32-48` |
| AR4 | `RoleController::destroy`, `RoleService.php:50-63` |
| AR5 | `PermissionController::index` |
| AA1 | `AuditLogController::index`, `AuditLogService::list` |
| Permission gate | `CheckPermission.php`, `User.php:44-65`, `AppServiceProvider.php` (Gate::before) |

---

## 12b. Quản lý role động (RBAC Sub-project 2)

**Actor:** Admin (perm `manage_users` — tái dùng, KHÔNG thêm permission mới). **Entry:** `/api/admin/roles`,
`/api/admin/permissions`. Nối tiếp §12 (SP1 mới có `GET /admin/roles` + gán role cho user); SP2 cho phép
admin **tạo/sửa/xoá role và tinh chỉnh tập permission ngay trên UI**, không cần sửa `RolePermissionSeeder`
+ deploy lại. **Không có migration** — dùng nguyên bảng `roles`/`role_permission`/`user_role` sẵn có.

- **`GET /admin/permissions`** → `PermissionController::index` → `Permission::orderBy('slug')->get()` →
  `PermissionResource` (mới, `$wrap = null`): chỉ `{slug, display_name}` — toàn bộ catalogue permission
  cho ma trận tick ở FE.
- **`RoleResource` mở rộng** (dùng chung cho index/store/update): thêm `locked` (bool = `in_array($this->name,
  ['super_admin','customer'], true)` — suy từ tên, **không thêm cột**), `permissions` (mảng slug qua
  `whenLoaded('permissions', fn() => $this->permissions->pluck('slug'))`), `users_count` (qua
  `whenCounted('users')`). `RoleController::index` đổi sang `Role::withCount('users')->with('permissions')->orderBy('id')->get()`
  để nạp đủ 2 quan hệ này trong 1 lượt.
- **`RoleController::store/update/destroy`** (mới) — logic tách sang **`RoleService`** (mới, pattern giống
  `UserService`), mỗi thao tác bọc `DB::transaction` + ghi `AuditLog` (`role.create`/`role.update`/`role.delete`,
  `entity_type='role'`):
  - **`POST /admin/roles`** (`StoreRoleRequest`): `display_name` bắt buộc; `name` **tự sinh** trong
    `prepareForValidation()` = `Str::slug($display_name, '_')` rồi validate `unique:roles,name` qua `rules()`
    bình thường (tránh antipattern `withValidator`/`addRules` — xem [[be-upload-validation-bug]]); trùng tên
    → `422 VALIDATION_FAILED`. `permissions` (mảng slug, mỗi phần tử `exists:permissions,slug`, optional).
    `RoleService::create` → `Role::create` + `permissions()->sync(id theo slug)` + audit → trả
    `RoleResource` (201) đã `loadCount('users')`.
  - **`PATCH /admin/roles/{role}`** (`UpdateRoleRequest`): chỉ `display_name` + `permissions` — **`name` bất
    biến** sau khi tạo (không có trong rules, code phụ thuộc tên role để key `locked`/`super_admin` bypass).
    `RoleService::update` → `assertMutable($role)` trước (xem dưới), rồi update + re-sync permission + audit
    → trả `RoleResource`.
  - **`DELETE /admin/roles/{role}`**: `RoleService::delete` → `assertMutable($role)` trước; sau đó
    `$role->users()->count()` — nếu > 0 → ném **`RoleInUseException(usageCount)`** (mới, mirror
    `MediaInUseException`/`VoucherExhaustedException`) → render toàn cục ở `bootstrap/app.php` thành
    **409** `{error:{code:'ROLE_IN_USE', message, details:{users_count}}}`; nếu = 0 → xoá + audit `role.delete`
    (pivot `role_permission` tự dọn qua cascade) → `204 No Content`.
  - **`assertMutable`** (private, dùng chung cho update + delete): nếu `$role->name ∈ {super_admin, customer}`
    → `ForbiddenException` (403) `"Không thể sửa hoặc xoá vai trò hệ thống."`. `super_admin` bypass mọi
    `check.permission` qua `Gate::before` nên không cần guard xoá riêng như "last super_admin" ở §13b.
- **Route:** cả 4 endpoint (`GET permissions`, `POST/PATCH/DELETE roles`) nằm trong nhóm
  `Route::middleware('check.permission:manage_users')` sẵn có ở `routes/api.php`, cạnh `GET roles` cũ.
- **Hoà giải seeder:** `RolePermissionSeeder` — vòng lặp 5 role nghề đổi từ `firstOrCreate(...) + sync(...)`
  **mỗi lần chạy** sang **chỉ `sync()` khi `$role->wasRecentlyCreated`**. Kết quả: chạy lại seeder trên prod
  (sau khi thêm role/permission mới ở code) **không ghi đè** permission-set mà admin đã tinh chỉnh qua UI —
  UI trở thành nguồn chân lý cho role nghề sau lần seed đầu tiên.

> **Phản biện:** (1) Vì sao `locked` suy từ `name` thay vì thêm cột `is_locked`? Hai role này đã là "đặc biệt"
> theo tên trong code (`Gate::before` so `name==='super_admin'`, `isStaff` so `!== 'customer'`) — thêm cột là
> state trùng lặp không cần thiết (YAGNI), đơn giản hơn khi migration = 0. (2) Vì sao xoá role đang gán trả
> 409 thay vì cascade âm thầm gỡ role khỏi user? Tránh mất quyền truy cập ngoài ý muốn của nhân viên đang
> giữ role đó — bắt admin chủ động gỡ trước (đối xứng với 409 `MEDIA_IN_USE`/`ROLE_IN_USE` pattern chung của
> hệ thống). (3) Vì sao seeder đổi sang "chỉ sync khi vừa tạo"? Trước SP2 seeder là nguồn chân lý duy nhất;
> giờ UI ghi trực tiếp bảng — nếu seeder tiếp tục `sync()` mỗi lần thì mọi lần deploy sẽ xoá sạch tinh chỉnh
> của admin. *Đã làm thêm:* ma trận Role×Permission trực quan (SP3, **thuần FE**, không đổi BE contract — xem
> FE `FE-TEAM-WORKFLOW.md` §10a-ii); ghi log truy cập bị chặn + lọc audit theo hành động (SP4, §12c dưới đây).
> *Chưa làm (SP5):* "xem với vai trò" (role preview).

---

## 12c. Ghi log truy cập bị chặn + lọc audit theo hành động (RBAC Sub-project 4)

**Actor:** hệ thống (ghi tự động, không actor người dùng chủ động gọi). **Entry:** bất kỳ route nào bọc
`check.permission:<slug>` — khi user **đã đăng nhập nhưng thiếu quyền**. Nối tiếp §12 (middleware
`CheckPermission`) + §14 (audit log): trước SP4, middleware chỉ trả 403 rồi thôi — không để lại dấu vết ai
đã thử làm gì mà bị chặn. **Không migration, không endpoint mới** — tái dùng nguyên bảng `audit_logs` +
`AuditLogService::list` + `AuditLogController::index`, chỉ **mở rộng filter**.

- **`CheckPermission::handle`** (`app/Http/Middleware/CheckPermission.php`) — ở nhánh từ chối
  (`$user` tồn tại nhưng `!$user->can($permission)`), gọi `logDenied($request, $user, $permission)`
  **trước khi** trả JSON 403. `logDenied` (private) tạo `AuditLog::create([...])`:
  - `user_id` = user đang đăng nhập; `action = 'access.denied'`; `entity_type = null`, `entity_id = null`
    (không gắn thực thể cụ thể); `old_values = null`; `new_values = { permission, method: $request->method(),
    path: $request->path() }`; `ip_address`, `user_agent` từ request.
  - **Bọc `try/catch`**: nếu `AuditLog::create` ném lỗi (DB down, v.v.) → `Log::warning(...)`, **nuốt lỗi**,
    method vẫn tiếp tục trả response 403 như cũ. Audit là phụ trợ — ghi log lỗi **không bao giờ** được đổi
    hành vi bảo mật (403 vẫn phải ra, dù ghi audit thất bại).
  - Nhánh **chưa đăng nhập (401, `!$user`)** giữ nguyên, **KHÔNG** gọi `logDenied` — tránh spam audit log
    từ request vô danh/bot dò route.
  - `super_admin` bypass qua `Gate::before` → `$user->can($permission)` luôn `true` → **không bao giờ** vào
    nhánh từ chối → không có bản ghi `access.denied` cho super_admin (đúng kỳ vọng).
- **Filter `action` trên trang Nhật ký** — `AuditLogService::list(?string $entityType, ?string $action = null,
  int $perPage = 50)` thêm `->when($action, fn ($q) => $q->where('action', $action))`, ghép **AND** với
  `->when($entityType, ...)` sẵn có; vẫn giữ `whereNotIn('action', self::BEHAVIORAL_ACTIONS)` (loại
  `product_viewed` — xem §10b) trước khi áp 2 filter trên. `access.denied` **không** nằm trong
  `BEHAVIORAL_ACTIONS` → hiển thị bình thường như mọi audit action khác.
  `AuditLogController::index` đọc thêm `$request->query('action')`, truyền theo đúng thứ tự
  `list($request->query('entity_type'), $request->query('action'))`. Response giữ nguyên hình dạng
  `{ data, meta.pagination }` — không đổi `AuditLogResource`.

> **Phản biện:** (1) Vì sao chỉ `CheckPermission` ghi denial, không ghi ở tầng Policy/Action (§12 lớp 2/3)?
> SP4 nhắm đúng "bị chặn do thiếu quyền thô" (lớp 1) — lớp Policy/ownership và lớp business-rule có ngữ nghĩa
> lỗi khác (404 ẩn danh, 422 nghiệp vụ), gộp chung sẽ làm audit log nhiễu và khó đọc; mở rộng lớp nào cần
> ghi thêm để lại cho SP sau. (2) Vì sao không ghi 401 vô danh? Request chưa đăng nhập có thể đến từ bot dò
> route hàng loạt — ghi sẽ làm `audit_logs` phình vô ích và không quy trách nhiệm được cho ai. (3) Vì sao
> `try/catch` quanh riêng lệnh ghi audit thay vì để lỗi tự nổi? Audit là accountability phụ trợ; bảo mật
> (trả đúng 403 đúng lúc) là hợp đồng chính — lỗi hạ tầng ghi log không được phép hạ luôn hợp đồng chính.
> (4) Vì sao không thêm endpoint/resource mới cho denial log? Nó vẫn là 1 audit action như mọi action khác
> (`role.create`, `order.cancel`…) — chỉ cần filter theo `action` là đủ phân biệt, tái dùng hạ tầng có sẵn
> đúng tinh thần YAGNI. (5) Volume: denial chỉ ghi ở nhánh ngoại lệ (thực sự bị chặn), không phải hot-path
> — chi phí ghi thấp.

---

## 13. Tồn kho & chống oversell (xuyên suốt) — CHI TIẾT

> **Liên kết bảo vệ `J8–J10`:** [Kịch bản Chương 5–6](KICH_BAN_THUYET_TRINH_NESTIFY_THEO_SLIDE_MOI.md) · [FE §4, §6–§7](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#4-giỏ-hàng--voucher) · Bảo/BE1 ↔ FE2.

Đây là mục phản biện nặng ký nhất. Trình bày đủ 3 tầng: **mô hình dữ liệu → 4 Action nguyên tử → mọi điểm chạm kho trong hệ thống → vòng đời huỷ/hoàn**.

### 13.1. Mô hình 2 cột (mỗi variant giữ 2 con số)

| Cột | Ý nghĩa | Ai đổi |
|---|---|---|
| `stock_quantity` | Tồn kho **vật lý thật** đang có | admin nhập kho; `CommitInventory` trừ; `RestockInventory` cộng |
| `reserved_quantity` | Số đang **giữ chỗ** cho đơn chưa thanh toán xong | `ReserveInventory` cộng; `Commit`/`Release` trừ |

- **available = `stock_quantity − reserved_quantity`** — con số duy nhất quyết định "còn mua được không".
- Định nghĩa 1 chỗ: accessor `ProductVariant::getAvailableStockAttribute()` (`app/Models/ProductVariant.php`) và scope `scopeInStock` (`WHERE stock_quantity - reserved_quantity > 0`).
- **Khách hết mua khi available = 0** (không phải khi `stock_quantity = 0`): 10 cái trong kho mà 10 cái đang giữ chỗ ⇒ available 0 ⇒ chặn mua. Đây là câu hay bị hỏi.
- API phơi ra: `ProductVariantResource.available_stock` (KHÔNG lộ `reserved_quantity` — nội bộ).

Số lượng được duy trì theo SKU/biến thể trong quản lý sản phẩm. Các endpoint điều chỉnh/ledger cũ vẫn khóa
variant, không cho tồn vật lý thấp hơn lượng đang giữ, lưu actor/lý do/số dư và chống ghi lặp bằng idempotency key.
Chúng được giữ làm công cụ nội bộ cho bảo trì và đối soát sự cố, không xuất hiện trong menu/dashboard và không
đại diện cho một phân hệ kho. Nestify không mô hình hóa supplier, purchase order, vị trí kho, kiểm kê vật lý hay
kế toán kho.

### 13.2. Bốn Action nguyên tử (đều 1 câu `UPDATE`, an toàn concurrency)

Toàn bộ ở `app/Actions/`. **Không đọc-rồi-ghi** — mỗi thao tác là **một** câu UPDATE có điều kiện, nên 2 request đồng thời không thể cùng thắng.

1. **`ReserveInventory`** (giữ chỗ lúc đặt):
   ```sql
   UPDATE product_variants SET reserved_quantity = reserved_quantity + ?
   WHERE id = ? AND stock_quantity - reserved_quantity >= ?   -- guard oversell nằm NGAY trong WHERE
   ```
   `affected = 0` ⇒ không đủ hàng ⇒ ném `InsufficientStockException(variantId, wanted, available)`. **Chống oversell tuyệt đối**: điều kiện `available >= qty` được DB kiểm atomically, 2 người tranh món cuối chỉ 1 người khiến `affected=1`.

2. **`CommitInventory`** (đã trả tiền: bán đứt): trừ **cả hai** cột, kẹp không cho âm.
   ```sql
   SET stock_quantity    = CASE WHEN stock_quantity    < ? THEN 0 ELSE stock_quantity    - ? END,
       reserved_quantity = CASE WHEN reserved_quantity < ? THEN 0 ELSE reserved_quantity - ? END
   ```
   Không commit thì `reserved` phình mãi cho đơn đã trả → available tụt về 0 sai.

3. **`ReleaseInventory`** (huỷ/hết hạn đơn **CHƯA** trả tiền): chỉ nhả giữ chỗ, **không** đụng stock thật (hàng chưa từng rời kho).
   ```sql
   SET reserved_quantity = CASE WHEN reserved_quantity < ? THEN 0 ELSE reserved_quantity - ? END
   ```

4. **`RestockInventory`** (huỷ/hoàn đơn **ĐÃ** commit): cộng lại stock thật (hàng đã bán quay về kho).
   ```sql
   SET stock_quantity = stock_quantity + ?
   ```

> **Ranh giới Release vs Restock** (rất hay bị hỏi): đơn **chưa** thanh toán chỉ đang *reserve* → huỷ thì **Release** (nhả reserved). Đơn **đã** thanh toán/đã COD đã *commit* (stock đã trừ) → huỷ thì **Restock** (cộng stock). Chọn nhầm ⇒ lệch kho. Việc chọn dựa trên **status TRƯỚC khi huỷ** (xem 13.4).

### 13.3. Mọi điểm CHẠM kho trong hệ thống (bản đồ đầy đủ)

| # | Nơi | Thao tác | Action | Điều kiện |
|---|---|---|---|---|
| 1 | `CartService::addItem` / `updateItem` | **đọc** `available_stock`, chặn nếu `< qty` | — (chỉ validate) | thêm/sửa giỏ |
| 2 | `OrderService::create` (mọi item) | **giữ chỗ** | `ReserveInventory` | luôn khi tạo đơn |
| 3 | `OrderService::create` (COD) | **bán đứt ngay** | `CommitInventory` | `payment_method=cod` (đơn vào thẳng `processing`) |
| 4 | `PaymentService::recordTransaction` (webhook/reconcile success) | **bán đứt** | `CommitInventory` | chỉ khi `$updated>0` (đơn vừa từ PendingPayment→Paid) |
| 5 | `OrderService::cancel` (owner) | nhả/cộng | `Release` **hoặc** `Restock` | owner; `PendingPayment` release, `Paid/Processing` restock; chặn từ `Shipped` |
| 6 | `OrderService::transition` (admin huỷ) | nhả/cộng | `Release` **hoặc** `Restock` | khi chuyển sang `cancelled` |
| 7 | `ReleaseExpiredReservations` (cron 5') | nhả giữ chỗ | `ReleaseInventory` | đơn `PendingPayment` quá **30'** |
| 8 | `PaymentService::refund` (full) | cộng lại | `RestockInventory` | hoàn **toàn phần** đơn đang `Paid` |
| 9 | `ProductVariantObserver` | **đọc** available (available≤0 → >0) | — (bắn `VariantRestocked`) | admin nhập kho lại → mail báo hàng |

- Điểm **5, 6** dùng chung hàm `OrderService::reverseOrderHolds($order)` — 1 nguồn sự thật cho việc "huỷ đơn thì hoàn kho + nhả voucher".
- **Chỉ 2 điểm trừ stock thật** (3, 4 = Commit) và **2 điểm cộng lại** (8 + nhánh Restock của 5/6). Reserve/Release chỉ chơi với cột `reserved`.

### 13.4. Vòng đời & khi HUỶ ĐƠN hệ thống làm gì (câu hỏi trọng tâm)

```
Đặt đơn ──ReserveInventory──► reserved += qty
   ├─ PayOS: status=pending_payment (chỉ đang GIỮ CHỖ)
   │     ├─ trả tiền OK ─Commit─► stock -= qty, reserved -= qty   (BÁN ĐỨT)
   │     ├─ user huỷ / quá 30' ─Release─► reserved -= qty         (NHẢ CHỖ, stock nguyên)
   │     └─ (cấm mua tiếp khi available=0)
   └─ COD: status=processing + Commit ngay (BÁN ĐỨT tại chỗ)
Sau khi ĐÃ commit (paid/processing/shipped):
   ├─ admin huỷ (transition→cancelled) ─Restock─► stock += qty
   └─ admin refund toàn phần ─Restock + set cancelled─► stock += qty
```

**`reverseOrderHolds($order)` quyết định nhánh dựa trên status TRƯỚC khi huỷ:**
```php
$committed = in_array($order->status, [Paid, Processing, Shipped]);  // đã commit?
foreach ($order->items as $item) {
    $committed ? RestockInventory(item)   // đã trừ stock → cộng lại
               : ReleaseInventory(item);  // mới reserve → nhả chỗ
}
if ($order->voucher_id) ReleaseVoucher(...);  // luôn hoàn lượt dùng voucher
```
- **Owner huỷ** (`cancel`): kiểm owner trước (403 nếu sai); cho `PendingPayment`, `Paid`, `Processing`, nhưng chặn `Shipped/Delivered/Cancelled` bằng 422. Pending chỉ release reservation; Paid/Processing đã commit nên restock. Nếu có captured PayOS payment, service ghi full refund nội bộ và báo admin hoàn tiền tay; COD không có Payment row để refund.
- **Admin huỷ** (`transition`): theo bảng chuyển trạng thái hợp lệ; đơn `Paid/Processing` → Restock. Ghi `audit_logs` (`order.status_transition`).
- **Hết hạn 30'** (`ReleaseExpiredReservations`, cron mỗi 5'): `chunkById(100)` chỉ quét ID ứng viên `Order::expired()`. Trong transaction, action đọc lại đơn bằng `lockForUpdate`, rồi kiểm tra lại trạng thái vẫn đúng `pending_payment` và tuổi vẫn quá 30 phút **sau khi có khóa**; chỉ tiến trình thắng khóa mới Release từng item + nhả voucher + set `cancelled`. Tiến trình thứ hai hoặc reconciliation đã đổi sang `paid` sẽ bỏ qua trước mọi side effect. `withoutOverlapping()` chặn chồng lịch cùng scheduler; row lock + re-check mới là bảo vệ giữa nhiều host.
- **Refund toàn phần**: là **điểm restock của luồng thanh toán** — full refund vừa cộng stock vừa set `cancelled` (nên KHÔNG restock 2 lần); partial refund chỉ ghi tiền, không đụng kho.

### 13.5. Vì sao an toàn (chốt phản biện)

- **Chống oversell:** guard `available >= qty` nằm trong `WHERE` của Reserve → DB đảm bảo atomic, không cần khoá bi quan (pessimistic lock) toàn bảng.
- **Idempotency commit:** `firstOrCreate` biến unique conflict `gateway_transaction_id` thành existing model (`wasRecentlyCreated=false` → no-op); `Commit` chỉ chạy khi `$updated>0` ở đúng lần chuyển PendingPayment→Paid. Hai guard độc lập bảo vệ payment row và tồn kho.
- **Không âm cột:** mọi trừ đều bọc `CASE WHEN < ? THEN 0` → state hỏng cỡ nào cũng không xuống âm.
- **Khớp vòng đời:** kho đi đúng theo đơn — `reserve→commit` (bán) / `reserve→release` (bỏ) / `commit→restock` (trả). Không có đường nào để kho "rò rỉ".
- **Transaction bao trọn:** create/cancel/transition/refund đều trong `DB::transaction` → lỗi giữa chừng rollback sạch, không để kho nửa vời.

---

## 13b. Khóa / Mở khóa tài khoản người dùng

**Actor:** Admin (perm `manage_users`). **Entry:** `PATCH /api/admin/users/{id}/status`.

- **Request body:** `{ "status": "active" | "archived" }` — bắt buộc, chỉ 2 giá trị này (validate bằng `Rule::enum(UserStatus::class)`).
- **Luồng:** `UserController::setStatus` → `UserService::setStatus` (trong `DB::transaction`):
  1. Guard tự-đổi: `auth()->id() === $user->id` → `ForbiddenException` (403 `FORBIDDEN`).
  2. Guard super_admin cuối: nếu target là super_admin active duy nhất và status → `archived` → `ForbiddenException`.
  3. Cập nhật `users.status`.
  4. Nếu khóa (`archived`): `$user->tokens()->delete()` — thu hồi toàn bộ Sanctum token → phiên đăng nhập hiện tại chết ngay.
  5. Ghi `audit_logs`: action `user.lock` (khóa) hoặc `user.unlock` (mở), `entity_type='user'`.
- **Response 200:** `{ "data": UserResource }` với `status` = giá trị mới.
- **Lỗi:** 401 (guest) · 403 thiếu `manage_users` · 403 `FORBIDDEN` (tự-đổi hoặc super_admin cuối) · 422 `VALIDATION_FAILED` (status sai/thiếu) · 404 (user không tồn tại).
- **Login đã chặn `archived`:** `AuthService::login` trả 403 `ACCOUNT_INACTIVE` — không cần sửa thêm.
- **Audit không behavioral:** `user.lock`/`user.unlock` KHÔNG nằm trong `AuditLogService::BEHAVIORAL_ACTIONS` → hiển thị bình thường trong admin audit log.

> **Phản biện:** Vì sao thu hồi token ngay khi khóa? Để phiên đang đăng nhập bị đăng xuất tức thì thay vì chờ token hết hạn. Vì sao guard super_admin cuối? Tránh khóa toàn bộ super_admin → mất quyền truy cập admin panel vĩnh viễn.

---

## 14. Audit log (xuyên suốt)

- Ghi thao tác quan trọng: ai (`user_id` nullable cho system job/webhook), làm gì, lúc nào, IP nào. Không log PII (email/phone/token).
- **`GET /admin/audit-logs`** (`AuditLogController::index`, quyền `view_audit`) lọc được theo **`entity_type`**
  (sẵn có) **và `action`** (SP4 — xem §12c để biết chữ ký `AuditLogService::list` và nguồn ghi
  `action='access.denied'` khi middleware chặn 403 thiếu quyền). Hai filter ghép **AND**, không truyền thì
  giữ hành vi cũ (loại `BEHAVIORAL_ACTIONS`, phân trang 50/trang).

> **Phản biện:** `user_id` nullable để cover hành động hệ thống (cron release reservation, webhook) không có user context.

---

## 15. Phân công nhóm Backend (2 người — lệch tải có chủ đích)

Chia **không đều có chủ đích**: phần khó/chí mạng (transaction, webhook idempotency, tồn kho, AI) dồn cho **BE1 (chủ lực)**;
**BE2** giữ phần **nhẹ (CRUD/đọc)** + **đúng 1 mảng phức tạp vừa** để vẫn hiểu được luồng nghiệp vụ mà không gánh nhiều.
Điền tên vào cột "Người phụ trách".

| Vai | Người phụ trách | Chức năng phụ trách (mục §) | Vì sao chia thế |
|---|---|---|---|
| **BE1 — Chủ lực (phần khó)** | _(tên)_ | §4 Đặt hàng · §5 Thanh toán PayOS + webhook · §6 Hoàn tiền · §13 Tồn kho & chống oversell · §12 RBAC · §10 AI Chatbot RAG (index + query) · §9 3D Room → order | Toàn bộ phần **transaction nhiều bước, idempotency webhook, atomic inventory, RBAC, pipeline AI/Outbox** — cần người mạnh, dễ sai nhất, là điểm phản biện nặng ký nhất. |
| **BE2 — Nhẹ + 1 mảng phức tạp vừa** | _(tên)_ | §1 Auth & tài khoản · §2 Catalog (product/category/variant/options) · §7 Wishlist · §8 Review & moderation · §10b Personalization (recently viewed) · §11 Admin CRUD (voucher, dashboard, users, audit) · §13b Khóa/mở khóa tài khoản · §14 Audit log · **+ §3 Giỏ hàng & Voucher** (mảng phức tạp vừa) | Chủ yếu **CRUD + đọc + validate**, khối lượng vừa phải. Personalization + khóa/mở khóa tái dùng audit_logs + users (đúng miền BE2). Nhận đúng **1 mảng có logic** là Giỏ/Voucher (snapshot giá + atomic consume) để vẫn nắm 1 luồng nghiệp vụ có chiều sâu. |

> **Ranh giới chung cần thống nhất:** BE1 sở hữu thiết kế **transaction + Action tồn kho + Outbox/scheduler**; khi BE2 chạm
> luồng đặt hàng/voucher phải theo đúng các Action sẵn có (không tự viết lại reserve/commit). Mỗi người phải **phản biện được
> phần mình**; BE1 thêm trách nhiệm review các PR đụng tồn kho/thanh toán.

---

## Phụ lục — Bản đồ "chức năng → file" (để đào sâu khi phản biện)

| Chức năng | Service/Action chính | Test thật |
|---|---|---|
| Đăng ký/đăng nhập | `AuthService`, `*Controller` Auth | `RegisterTest`, `LoginTest`, `UpdateProfileTest` |
| Đặt hàng | `OrderService::create`, `ReserveInventory` | `CreateOrderTest`, `OrderServiceTest` |
| Thanh toán/webhook/reconcile | `PaymentService::handleCallback`/`reconcile`/`recordTransaction`, `ReconcileStalePaymentsCommand` | `PayosWebhookTest`, `PaymentReconcileTest`, `PaymentTransactionInsertRaceTest`, `ReconcileStalePaymentsCommandTest` |
| Hoàn tiền | `PaymentService::refund` | `AdminOrderTest` |
| Wishlist/restock | `ProductVariantObserver`, `SendRestockNotifications` | `TransactionalEmailTest`, Wishlist tests |
| Review | `ReviewService::create` (verified-purchase INLINE, cần order Delivered), `ReviewObserver` | review tests, `ReviewModerationTest` |
| Verify email / reset pass | `EmailVerificationController` + `VerifyEmailNotification::signature` (HMAC+TTL 60') · mobile-safe fallback link 44px · `PasswordResetController` (Laravel broker, TTL 60') | `EmailVerificationTest` (HMAC/expiry/idempotency + mobile mail regression) |
| RAG index | `ProcessOutboxEvents`, `GenerateEmbedding` | `ProcessOutboxEventsTest` |
| RAG chat | `ChatbotService`, `RetrieveContext` | `ChatTest`, `RetrieveContextTest` (pgsql) |
| SEO AI (1 SP) | `ProductDescriptionGenerator`, `ProductAiController` | `ProductSeoTest` |
| SEO sinh hàng loạt | `GenerateSeoDraftJob`, `BulkSeoController`, `ProductSeoDraft` | `ProductSeoBulkTest` |
| Tồn kho (4 Action) | `ReserveInventory`/`CommitInventory`/`ReleaseInventory`/`RestockInventory`, `ReleaseExpiredReservations` | `OrderServiceTest`, `CreateOrderTest`, `PayosWebhookTest`, `ReleaseExpiredReservationsConcurrencyTest` |
| Media Library | `MediaService` (`uploadToLibrary`/`attachToProduct`/`detach`/`deleteAsset`/`usageCount`), `MediaLibraryController`, `ProductMediaController::attach` | `MediaLibraryTest`, `AdminMediaAttachTest`, `AdminCategoryMediaTest`, `MediaServiceLibraryTest`, `BackfillMediaAssetsTest` |
| Admin dashboard | `DashboardController` | `AdminDashboardTest` |

## Cập nhật commerce core — 2026-08-21

- `orders.status` chỉ biểu diễn fulfillment: `pending_confirmation -> processing -> shipped -> delivered`; giao thất bại đi qua `delivery_failed -> returned_to_store -> cancelled`. Không cho hủy trực tiếp sau `shipped`.
- Xác nhận `returned_to_store` là điểm hàng thực tế quay về nên hệ thống restock và ghi stock movement ngay tại đây. Lần chuyển tiếp sang `cancelled` dùng cùng idempotency key nên không thể cộng kho lần hai; voucher chỉ được nhả một lần khi đơn kết thúc.
- Khi hủy, COD còn `pending` chuyển `failed` với `terminal_reason=order_cancelled` và không tạo refund. PayOS đã thu tiền chuyển `refunded`, ghi đủ `refunded_amount/refunded_at`, audit `order.cancel` có `refund_recorded=true` và vào hàng đợi chuyển trả thủ công.
- Mọi đơn đều có payment record độc lập: COD bắt đầu `pending` kể cả khi tổng là 0 đồng và chỉ chuyển `paid` cùng transaction xác nhận `delivered` khi số tiền thu khớp tuyệt đối; PayOS tổng 0 đồng được ghi `paid` ngay mà không mở cổng. Trạng thái `waived` chỉ còn để tương thích dữ liệu lịch sử.
- PayOS webhook, reconcile và expiry đều khóa theo thứ tự order rồi payment. Webhook phải qua HMAC; scheduler reconcile stale chạy trước release quá hạn 30 phút.
- Bốn action tồn kho cùng ghi `stock_movements` trong transaction, chống lặp bằng unique `(variant_id,idempotency_key)`. Phiếu thủ công phân biệt nhập/xuất/chênh lệch kiểm kê, bắt buộc actor + reason và có `reference` chứng từ tùy chọn.
- Dashboard không suy tiền từ order status. Chỉ số vận hành gồm order value, cash collected theo `paid_at`, refund obligation đang chờ, refund đã chuyển theo từng `refunds.completed_at`, **net collected cash** (không gọi là revenue), COD receivable và units sold theo `delivered_at`.

Test hồi quy chính: `CommerceCoreOrderFlowTest`, `InventoryManagementTest`, `ReconcileStalePaymentsCommandTest`, `PayosWebhookTest`, `AdminDashboardTest`.

## Manual collections — 2026-08-22

Nhân viên có `manage_products` quản trị collection, thứ tự collection và thứ tự membership. Public chỉ đọc collection active và tự loại sản phẩm inactive; collection có `show_on_home` mới xuất hiện ở Home.
## Corrected sales workflows — 2026-08-24

### Full pre-shipment refund

Lock order, then payment, then refund capacity. A fully paid, unshipped order is cancelled, committed/reserved stock is reversed once, commercial allocations are released once, and an immutable refund obligation is recorded. Direct refunds are rejected while shipped, delivery-failed with the parcel away, or before physical return receipt.

### Whole-order return refund

Refund creation requires a physically received return. Inspection remains the only authority for restock; the refund path never applies cancellation restock again.

### Manual payout destination and transfer

Nestify does not treat creating a refund obligation as proof that money reached the customer. For a supported manual refund, the customer submits the destination with `PUT /api/refunds/{refund}/payout-details`. The account holder and account number are encrypted at rest; audit logs retain only the bank label and last four digits.

Staff with `refund` permission verifies the submitted destination or requests a correction. Both `requested -> processing` and completion require a verified destination while holding the existing `Order -> Payment -> Refund` lock order. Once processing starts, the customer cannot replace the destination. Staff then transfers money outside Nestify and records the real external reference to mark the individual refund `succeeded`; `failed` and `needs_review` remain explicit, auditable outcomes. PayOS automated refund is not assumed.

### Late PayOS success

Persist the verified event and an open payment exception atomically. Do not reopen fulfillment. Operations resolve the exception through an audited refund obligation and later record manual transfer proof.

### Voucher and inventory guards

Per-user voucher quota is serialized by a DB-backed counter independently of checkout idempotency. Inventory commit/release raises an invariant error when the locked variant lacks the required reservation; it no longer silently clamps corrupted state.

## Commerce hardening — 2026-08-26

- Checkout khóa cart row tới khi snapshot và clear commit; reserve khóa variant rồi kiểm lại `is_active`.
- VND là số nguyên; voucher phần trăm làm tròn half-up một lần trước Order. Data migration chuẩn hóa lịch sử, ghi audit và thêm PostgreSQL CHECK.
- Reconcile `failed` dùng khóa Order → Payment và chỉ đổi `pending -> failed`; `paid_at` ưu tiên thời điểm giao dịch PayOS đã ký.
- Chỉ Refund `succeeded` mới tăng `payments.refunded_amount`; mọi nghĩa vụ mở vẫn hiện trong dashboard.
- Dashboard tách PayOS đang chờ, đơn sẵn sàng xác nhận, COD xác nhận/đến hạn thu; `net_collected_cash` là tiền thực thu.
