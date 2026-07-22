# 14 — Workflow các chức năng (tài liệu học & phản biện)

> **Mục đích:** 1 tài liệu duy nhất mô tả **luồng end-to-end** của từng chức năng để
> teammate đọc, hiểu hệ thống, và **phản biện** (trả lời câu hỏi hội đồng).
> **Cách đọc mỗi mục:** *Actor → Entry point → Luồng qua các tầng → Side-effect/Event →
> Lỗi → **Điểm phản biện*** (vì sao thiết kế thế, câu hỏi hay bị hỏi).
> **Last updated:** 2026-07-17 · **See also:** [`03-architecture.md`](03-architecture.md), [`06-api.md`](06-api.md), [`04-database.md`](04-database.md), [`12-payment.md`](12-payment.md), [`11-ai-rag.md`](11-ai-rag.md).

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
2. **Cấp Sanctum token ngay** (TTL 30 ngày) → đăng ký xong **đăng nhập được liền**, nhưng bị chặn ở các route cần verify (xem 1.3).
3. Gửi mail verify **best-effort**: bọc `try/catch` NGOÀI transaction — user đã commit rồi; SMTP lỗi thì chỉ `Log::warning`, **không** rollback đăng ký. Notification `implements ShouldQueue` → đẩy vào queue, mail chậm không block response.

### 1.2. Verify email — **bằng gì & như thế nào** (câu hỏi trọng tâm) — ĐÃ VÁ 2026-07-04
- **Token = HMAC ký + có hạn** (đã thay cho `sha1(email)` cũ). Cơ chế:
  - `signature = hash_hmac('sha256', "{id}|{email}|{expires}", APP_KEY)` + mốc `expires` (TTL **60'**, hằng `VerifyEmailNotification::EXPIRY_MINUTES`). Công thức đặt 1 chỗ: **`VerifyEmailNotification::signature()`** — cả bên gửi mail lẫn bên verify dùng chung.
  - Link trỏ **trang FE** `FRONTEND_URL/verify-email?id=&expires=&signature=`. FE forward nguyên params (`Object.fromEntries` → generic) POST lên `POST /api/auth/verify-email` (**route public**, `throttle:auth`).
  - `EmailVerificationController::verify`: `findOrFail(id)` → **hết hạn?** (`expires < now`) → 403 `LINK_EXPIRED`; → tính lại HMAC kỳ vọng từ email thật của user, **`hash_equals`** (timing-safe) → sai → 403 `INVALID_LINK`; đúng & chưa verify → `markEmailAsVerified()` + `event(Verified)`. **Idempotent** (đã verify → no-op, vẫn 200).
- **Vì sao an toàn hơn bản cũ:** signature phụ thuộc **APP_KEY** (bí mật) ⇒ biết email vẫn **không tự dựng link** được; link **hết hạn 60'**. Test phủ: forge signature (sai key) → 403, expires quá khứ → 403.
- **Gửi lại:** `POST /auth/email/verification-notification` — `auth:sanctum` nhưng **KHÔNG** sau `verified` (chưa verify mới cần gửi lại), `throttle:6,1`. No-op nếu đã verify. (Link cũ theo `sha1` — nếu còn user nào giữ link cũ — sẽ 403, phải bấm gửi lại.)

### 1.3. Chốt chặn verify (`EnsureEmailVerified`, alias `verified` trong `bootstrap/app.php`)
- Middleware kiểm `request()->user()->email_verified_at`; null → **403 `FORBIDDEN` "Vui lòng xác thực email trước."**
- Gắn cho **cả nhóm route nhạy cảm** (`auth:sanctum` + `verified`): giỏ hàng, đặt hàng, review, wishlist, AI chat… → user chưa verify **xem được catalog** nhưng **không mua/không tương tác** được.

### 1.4. Đăng nhập (`AuthService::login`)
- Sai email/mật khẩu → 401. Tài khoản `Archived` (khoá) → **403 `ACCOUNT_INACTIVE`** (xem §13b).
- **Chưa verify VẪN đăng nhập được** (trả token) — để gọi resend & verify; chặn nằm ở route `verified`, không ở login.
- Xoá token cũ cùng tên trước khi cấp token mới (1 phiên/thiết-bị-loại). Rate-limit `auth` = 5/phút theo `email+ip` + 20/phút theo `ip`.

### 1.5. Quên / đặt lại mật khẩu (KHÁC verify email — cái này CÓ token ký + TTL)
- `POST /auth/forgot-password` → `Password::sendResetLink` (**Laravel Password broker** chuẩn) gửi mail chứa token đặt lại. Không lộ email tồn tại hay không (trả 200 chung).
- `POST /auth/reset-password` `{email, token, password}` → `Password::reset` kiểm token trong bảng `password_reset_tokens`. **Token hết hạn sau 60'** (`config/auth.php` `passwords.users.expire=60`) + throttle 60s. Đặt lại xong → **xoá toàn bộ Sanctum token** của user (`$user->tokens()->delete()`) để đá mọi phiên cũ.
- Cả hai luồng đều có TTL 60 phút nhưng **khác cơ chế và kho lưu**: verify email dùng HMAC stateless trên `id|email|expires` với `APP_KEY`; reset password dùng token do Laravel broker phát và đối chiếu qua `password_reset_tokens`. Không dùng token/cách verify của luồng này thay cho luồng kia.

### 1.6. Profile / mật khẩu
- `PATCH /auth/profile`: đổi tên; đổi mật khẩu **bắt `current_password`** (chống chiếm phiên); mật khẩu mới chỉ đổi khi có nhập.

> **Phản biện (nói thật khi bị hỏi):** (1) **Verify email dùng HMAC ký + TTL 60'** (`hash_hmac(sha256, id|email|expires, APP_KEY)`): không biết APP_KEY thì không forge được link, và link hết hạn sau 60'. *(Bản đầu dùng `sha1(email)` không ký/không hạn — đã vá 2026-07-04 vì email không bí mật thì ai cũng tự dựng được link.)* Cùng ý tưởng Laravel signed URL nhưng tự implement để hợp mô hình SPA (link về FE, FE forward params). (2) Vì sao cấp token ngay lúc đăng ký thay vì bắt verify trước? UX mượt; rủi ro chặn ở tầng route `verified` (không mua được khi chưa verify) nên vẫn an toàn nghiệp vụ. (3) Vì sao mail best-effort + queued? Đăng ký đã commit; mail hỏng không được làm hỏng việc tạo tài khoản. (4) `hash_equals` thay vì `==`? Timing-safe. (5) Token lưu **hash** phía server (Sanctum), không plaintext.

---

## 2. Catalog (duyệt sản phẩm)

**Actor:** Guest+. **Entry:** `GET /products`, `GET /products/{slug}`, `GET /categories`.

- **Entry:** `GET /products` → `ProductService::list(ProductFilterDTO)` → **cursor pagination** (`cursorPaginate` — hợp infinite-scroll storefront). Chi tiết bộ lọc (mỗi cái độc lập, cộng dồn):
  | Filter | Cài đặt |
  |---|---|
  | `category` | `whereHas('category', slug=?)` |
  | `brand` | JSONB containment `attributes @> '{"brand":..}'` (dùng GIN index) |
  | `wood_type` | `attributes->>'wood_type' = ?` |
  | `price_min`/`price_max` | `whereHas('variants', active & price >=/<= ?)` — lọc theo **giá variant thật** |
  | `search` | **`search_vector @@ websearch_to_tsquery('simple', ?)`** — dùng `websearch_to_tsquery` (KHÔNG `to_tsquery`) để nhận chuỗi người dùng tự do mà không crash cú pháp |
- **Sort:** cú pháp `-field`=desc / `field`=asc; chỉ nhận **whitelist** cột (`name`,`created_at`,`price`). `price`/`base_price` map sang cột **denormalized `products.min_price`** (không sort trên bảng variant) → keyset cursor ổn định. Ngoài whitelist → mặc định `created_at desc`.
- **`min_price` đồng bộ thế nào:** `ProductVariantObserver::saved/deleted` gọi `Product::refreshMinPrice()` (= `min(price)` các variant `is_active`, update **không bắn event** tránh đệ quy). Nên sort/hiển thị giá luôn khớp variant active rẻ nhất.
- **Best-sellers:** `ProductService::bestSellers` xếp theo **số lượng bán thật** (tổng qty trên order `paid/processing/shipped/delivered`), inner join loại item có variant đã xoá, chỉ product active.
- **Cấu trúc dữ liệu:** **Category** (2 cấp) → **Product** → **Variant** (đơn vị bán: SKU, giá, tồn kho, model 3D). `attributes` JSONB ở cả product (style/brand/wood_type) và variant (color/size) cho **faceted filter**. Biến thể Shopify-style: `products.variant_options` định nghĩa option, `product_variants.attributes` map `{option: label}` (xem `use-cases-and-erd.md`).

> **Phản biện:** (1) Vì sao JSONB + GIN thay vì bảng EAV? Linh hoạt thêm thuộc tính không migrate, GIN đủ nhanh cho faceted ở quy mô đồ án. (2) Vì sao sort giá qua `min_price` denormalized thay vì join min(variant.price)? Để cursor keyset trên **1 cột index được** (join-aggregate không keyset ổn định) — sync bằng observer. (3) Vì sao `websearch_to_tsquery`? Nhận input thô của người dùng (dấu cách, "or", cụm) không ném lỗi cú pháp như `to_tsquery`. Giá hiển thị = `min(price)` các variant active.

> **⚠️ Bẫy test jsonb (Postgres):** cột `jsonb` của Postgres **KHÔNG bảo toàn thứ tự key** trong object — nó chuẩn hoá lại (key ngắn trước, vd `hex` trước `label`). Khi test so sánh dữ liệu đọc lại từ cột jsonb **phải dùng `assertEquals` (`==`, bỏ qua thứ tự key), KHÔNG `assertSame` (`===`)**. SQLite (runbook test local) giữ nguyên thứ tự chèn nên bug **chỉ lộ trên CI/Postgres** → dễ "xanh local, đỏ CI". Thứ tự **phần tử mảng** (list) thì jsonb vẫn giữ.

---

## 3. Giỏ hàng & Voucher

**Actor:** Customer. **Entry:** `POST /cart/items`, `PATCH/DELETE /cart/items/{id}`, `POST /cart/apply-voucher`.

- Thêm variant vào cart → lưu **`unit_price_snapshot`** (giá lúc thêm). Nếu giá variant đổi sau đó → FE hiện badge "Giá thay đổi"; checkout hiện tính tiền theo snapshot này, không tự đổi sang giá live.
- **Voucher** (`ApplyVoucher` action): 2 loại percentage (có max cap) / fixed; có ngưỡng min order; giới hạn tổng lượt dùng toàn hệ thống + lượt/user.

> **Phản biện:** Vì sao snapshot giá ở cart? Để minh bạch với khách khi giá biến động, nhưng không "khóa" giá (tránh lạm dụng). Chống race khi nhiều người dùng cùng voucher → atomic UPDATE lúc consume (xem §5).

### 3.1 Cơ chế thật, chốt chặn và khoảng hở

- `CartService::getOrCreate` dùng một cart bền vững cho mỗi user. `addItem` chỉ nhận variant active, tính `available_stock = stock_quantity - reserved_quantity`, từ chối số lượng sau khi gộp nếu vượt phần còn bán được, rồi `updateOrCreate` theo `(cart_id, variant_id)`. Nếu item đến từ Room Planner, `room_scene_id` chỉ là provenance; cùng variant vẫn gộp thành một dòng nên provenance cuối cùng có thể bị ghi đè. `updateItem` lặp lại kiểm tra tồn; `removeItem`/`updateItem` đều scope qua cart của user nên không sửa được dòng của người khác.
- `unit_price_snapshot` vừa là mốc để UI báo giá variant đã thay đổi, vừa là giá đầu vào mà `OrderService::create` dùng tính subtotal/order snapshot. Checkout **không đọc lại giá variant hiện hành**; vì vậy thay đổi giá sau khi item đã vào cart không tự đổi số tiền của dòng đó. Đây chỉ là price snapshot, không phải stock lock: **không có reservation khi thêm cart**, nhiều khách vẫn có thể cùng thấy đủ hàng; chốt chống oversell thật nằm ở `ReserveInventory` trong transaction tạo order.
- `ApplyVoucher` chuẩn hoá code, chỉ chấp nhận voucher active, đúng cửa sổ `starts_at/expires_at`, đạt `min_order_amount`, chưa vượt global `usage_limit` và per-user limit. Percentage tính trên subtotal và bị chặn bởi `max_discount_amount`; fixed bị chặn không cho discount lớn hơn subtotal. `applyVoucher` chỉ trả phép tính, **không consume lượt**; `ConsumeVoucher` mới lock/cập nhật trong order transaction, nên voucher có thể hợp lệ khi xem cart nhưng thất bại lúc checkout nếu người khác dùng hết trước.
- `clearAfterCheckout` xoá item sau khi order, nhưng rollback cùng transaction nếu reserve/snapshot/consume voucher thất bại. Client có `stockShortfall` để disable/giải thích sớm; đó là UX, không thay thế server validation.

**Edge cases:** cart rỗng bị chặn ở order service, variant bị archive hoặc hết hàng bị chặn lại khi add/update và lúc reserve; voucher hết hạn giữa lúc hiển thị và lúc đặt bị từ chối tại server. Cart không khoá giá, không khoá voucher và không giữ hàng.

---

## 4. Đặt hàng (Order)

**Actor:** Customer. **Entry:** `POST /orders` → `OrderService::create` (1 transaction).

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
- **Được hủy khi** status ∈ `pending_payment` | `paid` | `processing` (**chưa `shipped`**) — yêu cầu giảng viên: chưa giao thì khách vẫn hủy + hoàn tiền được. `shipped`/`delivered`/`cancelled` → **422** (message theo trạng thái). Không phải chủ → **403**.
- **Trong 1 transaction:**
  1. `reverseOrderHolds($order)` — inventory theo status hiện tại (pending→**release**; paid/processing→**restock**) + nhả voucher (§13.4).
  2. `PaymentService::recordCancellationRefund($order, $reason)` — nếu đơn **có Payment success** (PayOS đã trả) → set `payment=refunded, refunded_amount=amount` + audit `payment.refund (source=customer_cancellation)`. **Chỉ ghi tiền**, KHÔNG restock/cancel (bước 1+3 lo → tránh double-restock). COD (không có Payment) → bỏ qua. Idempotent.
  3. `order → cancelled` + audit `order.cancel` (kèm `reason`, `refund_recorded`).
  4. `OrderCancelledByCustomer::dispatch($order, $refundOwed)` → `NotifyAdminOrderCancelled` mail nhân viên có quyền `refund` (đơn đã trả cần **chuyển tiền tay** qua PayOS dashboard — PayOS không hoàn tự động).
- **FE:** `OrderDetailPage` hiện nút "Hủy đơn" cho pending/paid/processing → Modal xác nhận + **ô lý do** (optional) + ghi chú hoàn tiền nếu đơn đã trả online (`paid`, hoặc `processing`+`payos`).
- **Ngoài phạm vi (chưa làm):** hủy khi `shipped` (đang giao) — hướng tương lai: đổi-trả sau giao.

> **Phản biện:** (1) Vì sao snapshot variant + địa chỉ? Bất biến: khách xóa địa chỉ / shop đổi giá sau này không làm sai đơn cũ. (2) Vì sao reserve ngay lúc đặt (chưa trả tiền)? Chống oversell trong 30' chờ thanh toán (§13). (3) Toàn bộ trong 1 transaction → lỗi bước nào rollback sạch. (4) Vì sao tách `recordCancellationRefund` khỏi `PaymentService::refund` (admin)? `refund()` full tự restock+cancel → tái dùng trong hủy sẽ **double-restock**; nên tách phần "chỉ ghi tiền" dùng chung. (5) Vì sao hủy đơn đã trả chỉ **ghi nhận** refund mà admin chuyển tiền tay? PayOS không có API hoàn tự động — giữ đúng luồng recorded-refund (§6), có audit + báo admin.

---

## 5. Thanh toán (PayOS) & callback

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

- **Tạo phiên:** `PaymentSessionController` → gateway PayOS thật (`Http::post`), throttle 10/phút. Order row được lock; URL + expiry được lưu trước response. Retry khi URL còn hạn trả cache, không gọi PayOS lần hai. `returnUrl` và `cancelUrl` cùng giữ nguyên URL có `order_id`; PayOS tự append trạng thái return.
- **Reconcile:** `POST /orders/{id}/payment/reconcile` hỏi PayOS đồng bộ và trả `meta.payment_status=success|pending|failed`. Gateway không liên lạc được → `503 GATEWAY_UNAVAILABLE` (không giả thành pending). `CANCELLED`/`EXPIRED` → `failed`, xóa cache link cũ nhưng không tự đổi order state.
- **Reconcile nền:** `ReconcileStalePaymentsCommand` (`payments:reconcile-stale`) chạy mỗi 5 phút, chọn order còn `pending_payment` với `created_at <= now-10'` và `> now-30'`, cũ nhất trước. `--limit` mặc định 50, clamp 1–200 để chặn số call PayOS mỗi batch. Từng order gọi lại chính `PaymentService::reconcile` (không có nhánh chuyển trạng thái riêng): `PAID` đi qua `recordTransaction` + conditional paid transition + commit kho; `PENDING` không ghi; `CANCELLED/EXPIRED` xóa link/session cache nhưng để order cho expiry sweep. Lỗi một order được log + `report()` rồi tiếp tục, và làm command trả exit code failure; retry là tick 5 phút sau, không có exponential backoff.
- **Quan hệ với expiry:** trong `routes/console.php`, reconcile được đăng ký trước `release:expired-reservations`; cả hai chạy mỗi 5 phút và có mutex `withoutOverlapping` riêng. Trên một scheduler, reconciliation vì vậy chạy trước sweep cùng tick. Cửa sổ cũng không chồng (`reconcile > now-30'`, expiry `< now-30'`; đúng mốc bằng chưa thuộc tập nào cho tới tick sau). Mutex không dùng chung giữa command/host: nếu deployment nhiều scheduler cho hai flow chạy đồng thời đúng ranh giới, bên thắng state transition trước quyết định—paid trước thì expiry re-check bỏ qua; cancelled trước thì paid transition affected=0. **Needs human confirmation:** cardinality scheduler production ngoài repository; Compose hiện có một scheduler service.
- **Webhook:** `PaymentWebhookController@payos` → **verify HMAC** (sai → 400 `PAYMENT_SIGNATURE_INVALID`) → `PaymentService::handleCallback` trong transaction:
  - **Success:** cập nhật `Payment` + Order → **Paid** (chỉ khi đang PendingPayment, `$updated>0`), rồi **commit tồn kho** từng item (`CommitInventory`: trừ stock thật, nhả reserved). Dispatch `OrderPaid` **sau commit**.
  - **Failed:** dispatch `PaymentFailed` nếu đơn còn PendingPayment.
- **Idempotency payment row:** `recordTransaction` dùng `Payment::firstOrCreate` theo unique `gateway_transaction_id`. Nhánh `createOrFirst` của Laravel đang cài bọc insert bằng savepoint; PostgreSQL `23505` được bắt riêng rồi row thắng được đọc lại qua write connection. Chỉ model mới có `wasRecentlyCreated=true`; request thua nhận `false`, log duplicate, trả `null`, không dispatch event/không 500. Lỗi DB khác vẫn rollback/nổi lên.
- **Idempotency order/tồn kho:** guard `$updated>0` của nguyên conditional `pending_payment -> paid` giữ nguyên và chỉ winner mới gọi `CommitInventory`; xử lý race Payment không thay thế guard này. Vì vậy callback/reconcile trùng hoặc đến trễ **không** trừ kho hai lần.
- `OrderPaid` → `SendOrderPaidNotification` (mail xác nhận); `PaymentFailed` → `SendPaymentFailedNotification` (mail + link retry). 1 đơn **retry thanh toán nhiều lần** được.

> **Phản biện:** (1) Vì sao dispatch event **sau** commit? Tránh gửi mail "đã thanh toán" rồi transaction rollback. (2) Có hai lớp idempotency khác nhau: order key chống browser retry tạo đơn; `gateway_transaction_id` chống webhook/reconcile commit hai lần. (3) Vì sao tách `reserved` và `commit`? Reserve giữ chỗ lúc đặt; commit trừ kho thật khi đã trả tiền → không double-count.

---

## 6. Hoàn tiền (Refund — admin, ghi nhận thủ công)

**Actor:** Admin (perm `refund`). **Entry:** `POST /admin/orders/{id}/refund` → `PaymentService::refund`.

- **KHÔNG gọi gateway** (PayOS hoàn tay qua dashboard). Hệ thống chỉ **ghi nhận**:
  - **Partial:** cập nhật `Payment.refunded_amount`/status — chỉ ghi tiền.
  - **Full** (status→Refunded & order đang Paid): **restock** từng item + **nhả voucher** + set Order **Cancelled** (1 điểm restock duy nhất do flow huỷ sở hữu).

> **Phản biện:** Vì sao không gọi API hoàn tiền tự động? PayOS không có sandbox hoàn tiền tiện trong scope đồ án → chọn **recorded refund** (an toàn, kiểm toán được) thay vì giả lập gateway luôn-thành-công (anti-pattern A3). Full refund huỷ đơn để tránh restock 2 lần.

---

## 7. Wishlist

**Actor:** Customer. **Entry:** `POST /wishlist/items`, `POST /wishlist/items/{id}/move-to-cart`, `PATCH .../{id}` (`notify_on_restock`).

- **Thêm:** `WishlistService::addItem` dùng atomic database `upsert` theo `(wishlist_id, product_id)`; add lại cùng product cập nhật `variant_id` hiện hành, không nhân đôi kể cả khi request đồng thời. `notify_on_restock` mặc định **true**. Thêm được **cả khi hết hàng** (khác cart) — wishlist là "để dành".
- **Move-to-cart:** `moveToCart` trong `DB::transaction` → gọi `cartService->addItem` (**validate `available_stock`**, thiếu hàng ném `InsufficientStockException`) → xoá wishlist item. Lỗi thì rollback (không mất item).
- **Báo hàng về:** `notify_on_restock=true` → khi variant chuyển **available ≤0 → >0** thì `ProductVariantObserver::updated` dispatch **`VariantRestocked`** → `SendRestockNotifications` mail mọi user có wishlist item đó bật cờ.
  - ⚠️ **Chỉ bắn khi `stock_quantity` đổi qua Eloquent save** (`wasChanged('stock_quantity')`) — tức **admin nhập kho tay** (sửa variant). 4 Action tồn kho ở luồng đơn dùng `DB::update` thô (§13) nên **KHÔNG** trigger observer → không spam mail khi chỉ reserve/commit/release trong lúc mua-bán. Điều kiện tính trên **available** (`stock−reserved`), không chỉ `stock`.

> **Phản biện:** (1) Vì sao Observer + Event? Tách side-effect khỏi luồng cập nhật kho, retry/queue được. (2) Vì sao restock notify chỉ theo Eloquent save mà không theo atomic action? Cố ý: "hàng về" nghĩa là **admin bổ sung stock**, không phải reserved dao động khi khách đặt/huỷ — tránh mail sai. (3) Vì sao move-to-cart trong transaction? Xoá-khỏi-wishlist và thêm-vào-cart phải cùng thành/bại.

---

## 8. Review & moderation

**Actor:** Customer (đã mua) + Admin. **Entry:** `POST /products/{id}/reviews`, `POST /reviews/{id}/comments`, admin `PATCH /admin/reviews/{id}/approve|reject`.

- **Verified Purchase (logic INLINE trong `ReviewService::create`, không phải Rule riêng):** request **bắt buộc gửi `order_id`**; review chỉ qua khi tồn tại order thoả **cả 3**: `id = order_id` **AND** `user_id = người gửi` **AND** `status = Delivered` **AND** order có item mà variant thuộc `product_id`. Sai bất kỳ điều nào → `NotVerifiedPurchaseException`. Nghĩa là **phải mua VÀ đã nhận hàng (Delivered)** mới review được — chưa giao thì chưa review.
- **1 review/user/sản phẩm:** kiểm `Review::where(product_id,user_id)->exists()` → `DuplicateReviewException`, backup bằng **unique DB** `(product_id, user_id)`.
- Vòng đời: `pending` → `approved`/`rejected` (admin, `ReviewModerationService`/controller). Review `approved` mới hiện public **và** mới được index cho RAG (xem §10).
- Comment trả lời review **1 cấp** (không nested).
- Khi review submit → `event(ReviewSubmitted)` → `NotifyAdminNewReview`. `ReviewObserver` **chưa** ghi outbox lúc pending; nó chỉ ghi `OutboxEvent` khi một update thật sự đổi status sang `approved`, vì nội dung chưa duyệt không được vào RAG.

> **Phản biện:** (1) Vì sao chặn review nếu chưa **Delivered**? Chống review giả/spam + chỉ người thực sự nhận hàng mới đánh giá được. (2) Vì sao vẫn giữ unique DB dù đã check `exists()`? Chống race 2 request cùng lúc lọt qua check ở tầng app. (3) Vì sao moderation? Lọc nội dung xấu trước khi public **và** trước khi đưa vào nguồn trả lời của chatbot RAG.

---

## 9. 3D Room Planner (BE persistence/order bridge; FE hiện đã có planner)

**Actor:** Customer. **Entry:** `room-scenes` CRUD, `POST /room-scenes/{id}/share`, `POST /room-scenes/{id}/convert-to-order`, public `GET /room-scenes/share/{token}`.

- Tạo phòng (kích thước) + đặt variant với transform (position/rotation/scale). `create` trong transaction, mặc định `is_public=false`, `share_token=null`.
- **Truy cập:** `findForUser` cho owner; người khác chỉ xem được nếu `is_public` (không thì **403**). `findByToken` phục vụ link công khai.
- **Share:** `share()` set `is_public=true` + `share_token = share_token ?? Str::random(32)` (**idempotent** — share lại giữ nguyên token). Revoke = `is_public=false` (token **không tự hết hạn**).
- **Save/update:** dimension phòng `0.01–999999.99`; variant phải tồn tại. Khi request update có `items`, service delete/recreate toàn bộ items trong transaction; bỏ field `items` thì giữ nguyên. Mỗi scale component nếu gửi phải nằm trong `1 ± 0.000001`.
- **Convert → order** (`convertToOrder`, trong `DB::transaction`):
  1. `cartService->clearAfterCheckout($cart)` — dọn giỏ hiện tại.
  2. Với mỗi item trong scene: `cartService->addItem(variant_id, 1)` (**validate tồn kho** như luồng cart thường).
  3. `orderService->create(dto{source:'scene', sceneId})` — **tái dùng NGUYÊN luồng đặt hàng** (reserve/snapshot/voucher/commit).
  - `OrderService::create` mở transaction lồng (savepoint) → nếu bước 3 lỗi (vd hết hàng) **rollback cả việc dọn+nạp giỏ** → giỏ cũ của khách không bị xoá oan.

> **Phản biện:** (1) Vì sao convert đi qua cart thay vì tạo order thẳng? Tái dùng toàn bộ guard đã kiểm thử (reserve chống oversell, snapshot giá/địa chỉ, voucher) — không viết lại. (2) Vì sao bọc transaction quanh clear+repopulate? Convert hỏng không được để mất giỏ hàng hiện có. (3) Token share `Str::random(32)` idempotent — chia sẻ lại không đổi link đã gửi.

> **Reconciliation 2026-07-17:** câu “FE UI đang hoãn” đã lỗi thời. Frontend hiện có scene editor.
> Backend chỉ persist transform: scale phải identity, nhưng bounds/Y/rotation/collision không được server
> kiểm tra. Wall clamp và overlap warning là client-only; direct API có thể lưu position ngoài phòng.

### 9.1 Xác nhận kích thước thật của GLB (admin)

1. `presign` tạo staging token/key có hết hạn; nếu không tạo được presigned URL thì token bị xóa.
2. `measure` copy object R2 về temp, kiểm GLB và chạy Node processor (timeout 120 s); bounds X/Y/Z phải dương, hữu hạn. Temp luôn xóa.
3. `confirm` preview tính `factor=(reference_cm/100)/source_axis`, map X/Y/Z sang width/height/depth và trả warning theo category; preview không ghi DB. Warning range chỉ tư vấn, không chặn commit.
4. Commit khóa row variant rồi đọc lại token, bake uniform factor, mở output đo lại và reject nếu mỗi trục lệch quá `max(0.1%, 1 mm)`. SHA-256 tạo immutable key; transaction lưu key/URL, source bounds, axis map, reference, factor, cm dimensions, timestamp và consume token. Row lock là lớp chặn double-confirm.
5. Sau commit, staging/managed model cũ được xóa best-effort. Nếu DB rollback sau khi PUT, service cố xóa object mới; R2 và DB không có distributed transaction nên crash đúng khoảng hở vẫn có thể để orphan.

Model xác nhận sau `2026-07-16T00:00:00+07:00` phải thuộc leaf category; legacy được miễn rollout guard. Range theo category nằm trong `config/furniture_dimensions.php`; fallback chung width 20–500, height 10–300, depth 20–300 cm. **Needs human confirmation:** số model legacy chưa confirm, CORS/lifecycle R2 và tính đúng thị giác của model production không thể suy ra từ static code.

#### Presign → measure → confirm, chi tiết theo failure boundary

- `presign` tạo token cache gắn với `variant_id`, staging key và expiry, rồi mới xin temporary PUT URL từ R2. Nếu presign lỗi token bị quên ngay; browser PUT trực tiếp vào R2 bằng đúng URL/headers, nên CORS, clock skew, URL hết hạn hoặc mạng lỗi xảy ra ngoài Laravel và không tạo model DB.
- `measure` xác nhận token còn hạn/đúng variant, copy object về file tạm, kiểm magic/header GLB rồi chạy Node tối đa 120 giây. Processor yêu cầu có mesh, scene và bounding box X/Y/Z dương, hữu hạn; mọi đường ra đều xoá file tạm. Bounds được ghi lại vào token; confirm thật bắt `mustBeMeasured`, nên không thể bỏ qua bước này bằng gọi API trực tiếp.
- `confirm(false)` chỉ tính preview: admin map semantic width/height/depth sang trục X/Y/Z, chọn một reference dimension và nhập cm; factor là `(reference_cm/100)/source_axis`. Category range sinh warning chứ không chặn. Khi commit, rollout guard yêu cầu product thuộc **leaf category**; category cha không đủ cụ thể để chọn range đáng tin cậy.
- `confirm(true)` mở transaction, đọc lại variant bằng `lockForUpdate`, rồi mới đọc lại token. Hai request cùng token sẽ xếp hàng: request đầu bake/update/consume token trước khi thả lock; request sau thức dậy và thấy token mất nên 422, không ghi đè model. Output được mở lại từ bytes trên disk và đo; mỗi trục phải khớp `source × factor` trong `max(0.1%, 1 mm)`, nếu không toàn bộ DB commit bị huỷ.
- Key managed dùng SHA-256 của output (`models/variants/{id}/{hash}-scaled.glb`) và `putImmutable`, tránh overwrite một URL đang cache. Sau commit mới best-effort xoá staging và managed object cũ. Nếu PUT thành công nhưng DB rollback, catch cố xoá object mới; crash process đúng giữa PUT và cleanup vẫn có thể để orphan. DB và R2 không có distributed transaction.

#### Bake không remesh

`GlbScaleProcessor` gọi `scripts/model-pipeline/model-scale.mjs`. Script dùng glTF-Transform đọc document, lấy toàn bộ root child của từng scene, đặt chúng dưới một node mới `NestifyRealWorldScale` có uniform scale `[factor,factor,factor]`, rồi ghi GLB. Nó **không** sửa vertex, không remesh, không unwrap/rebake UV và không đổi material/texture; nhờ vậy topology và ánh xạ texture gốc được giữ. Đổi lại, transform wrapper trở thành một phần asset và pipeline chỉ kiểm hình học qua bounds—không phát hiện texture sai màu, missing external resource hay lỗi thẩm mỹ. Node.js và package glTF-Transform trong PHP image là runtime dependency bắt buộc.

---

## 10. AI Chatbot RAG (tính năng phân biệt #2)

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

**(b) Truy vấn (online):** `POST /ai/chat` (auth+verified, throttle 10/phút·50/ngày) → `ChatbotService::chat`:
1. `checkBudget` (đếm Cache theo phút/ngày) — vượt → 429 `AI_TOKEN_BUDGET_EXCEEDED`.
2. `GenerateEmbedding` câu hỏi.
3. `RetrieveContext`: cosine distance `<0.4`, top 5 (chỉ chạy pgsql/pgvector).
4. Rỗng → trả `"Tôi không có thông tin này."` (**không gọi LLM** → chống bịa).
5. Có context → `gemini-2.0-flash` tổng hợp; trả `reply` + `sources` (gồm `product_slug` để FE link `/p/:slug`).
- Vertex lỗi → **hoàn budget** (decrement) để không phạt oan, trả 503.

**FE:** floating bubble (component `ChatWidget`/`ChatPanel`), **chỉ hiện cho user verified**, lịch sử giữ trong phiên (không persist).

> **Phản biện:** (1) Vì sao Outbox thay vì gọi embed trực tiếp khi save? Tách side-effect, retry an toàn (`attempts<3`), `SKIP LOCKED` cho nhiều worker. (2) Vì sao fallback khi thiếu context? Chặn LLM bịa khi catalog không có dữ liệu — điểm tin cậy. (3) Budget = **đếm request** (không phải token), Redis atomic. (4) BE **stateless** (không nhớ hội thoại) — mỗi câu độc lập; nhớ ngữ cảnh là enhancement tương lai.

---

## 10b. Personalization / Recently Viewed (tính năng cá nhân hoá)

**Actor:** Customer. **Entry:** ProductPage load → fire `POST /products/{slug}/view` (fire-and-forget); `GET /me/recently-viewed` khi render Recently Viewed strip / suggestions.

- **Ghi lại xem:** khi customer xem chi tiết sản phẩm (`ProductPage` mounted), FE gọi `POST /products/{slug}/view` (không chờ response, không xử lý lỗi). BE ghi `audit_logs` row: `user_id, action='product_viewed', entity_type='product', entity_id=product.id`.
- **Đọc gần đây:** `GET /me/recently-viewed?limit=10` → truy vết `product_viewed` events gần nhất của user, **dedup PHP-side** (scan events, giữ lần xem mới nhất per product) → load `products` active thực → trả đều theo `ProductResource` (id/name/slug/thumbnail/base_price/category). List **không chứa sản phẩm archived** (drop out tự động khi load). Sắp xếp **mới nhất trước**.
- **Gợi ý theo danh mục:** dùng lại `GET /products?filter[category]=<topCategory>` → không endpoint riêng. FE logic `topCategorySlug()` (từ recently-viewed) rồi gọi product listing với filter.
- **Không nhập audit admin:** `AuditLogService::list` (dùng ở admin audit page) exclude **`BEHAVIORAL_ACTIONS`** constant chứa `['product_viewed']` → hành động xem không ghi vào audit log cho admin nhìn.

> **Phản biện:** (1) Vì sao fire-and-forget `POST /view`? Tránh chậm page load lúc user xem sản phẩm; lỗi mạng không làm user buồn. (2) Dedup PHP thay vì SQL `DISTINCT ON`? **Portable** — code chạy giống trên sqlite test lẫn Postgres prod, không phụ thuộc feature riêng của DB. (3) Vì sao chỉ trả active products? Dedup xảy ra trên tất cả events (kể cả sản phẩm bị archive sau); load products active thực → archived tự rơi ra, giá/ảnh luôn current. (4) Tách `BEHAVIORAL_ACTIONS`? Chặn hành động "duyệt thường" (bè sĩ tracking) pollute audit log quản trị (dành cho thao tác CRUD + thanh toán thực).

---

## 10c. Trợ lý SEO AI (sinh mô tả + meta, tới sinh hàng loạt)

### 10c.1 Công thức điểm và vòng đời draft

`SeoScoreCalculator` cho tối đa 100 điểm từ sáu check: title length 20 (pass 50–60, warn 30–70), meta description 20 (pass 140–160, warn 100–180), keyword trong title/meta/đoạn `<p>` đầu tiên mỗi mục 15, và structure 15 (`<h2>` + `<ul>` pass, có một warn). Pass nhân 1, warn 0.5, fail 0; thiếu focus keyword làm ba check keyword ở mức warn chứ không fail, tổng được `round` rồi clamp 0–100. PHP dùng `mb_strlen`/`mb_stripos`; live editor JavaScript đếm UTF-16 code units, vì vậy emoji/surrogate pair có thể làm score biên khác nhau.

Live score ở form chỉ phản ánh field chưa save trong browser. Bulk job đọc product đã persist, gọi Vertex, rồi server tự tính `pending_draft_score`; nó không sửa product. `GenerateSeoDraftJob` bỏ qua batch cancelled/draft đã pending, dùng limiter `ai-seo`, tối đa ba attempt với backoff phân loại; lỗi vĩnh viễn ghi draft `failed`, lỗi retryable được ném lại cho queue.

`updateDraft` chỉ sửa nội dung draft và tính lại score server. `apply` copy các field draft sang product và đổi status applied; `dismiss` giữ product nguyên vẹn và đổi status dismissed. UI review/poll batch chỉ là orchestration; quyền `manage_products` và validation nằm server. **Khoảng hở:** action apply hiện không khóa cứng mọi status về pending trước khi apply, nên caller trực tiếp có thể thử apply một draft non-pending nếu record vẫn tồn tại; đây không phải bảo đảm workflow ở UI.
**Actor:** Admin (perm `manage_products`). Chạy trên Vertex/Gemini `gemini-2.5-flash`, **tắt thinking** (`thinkingBudget=0`) + `maxOutputTokens=4096` — nếu bật, thinking tokens ăn hết ngân sách output làm JSON cụt (từng gây 503). Core service: `ProductDescriptionGenerator`.

**(a) Sinh theo yêu cầu (1 sản phẩm)** — `POST /admin/products/ai/description` (`throttle:ai` 15/phút):
- `field ∈ {all, description, meta_title, meta_description}` — sinh full hoặc **từng ô** (single-field lấy mô tả hiện tại làm ngữ cảnh để title/meta bám nội dung thật).
- `tone ∈ {sang_trong, than_thien, toi_gian}` — 1 dòng vào `systemInstruction`.
- `count>1` → `generateVariations()` trả **nhiều phương án** (`responseSchema` ARRAY) để admin chọn.
- `image_urls` (≤4) → **đa phương thức**: tải ảnh sản phẩm làm `inlineData` để model tả đúng chất liệu/màu. **SSRF guard:** chỉ fetch `https` trên allowlist host `res.cloudinary.com` (qua `parse_url`) + `allow_redirects=false`; host lạ bị bỏ.
- **Chấm điểm SEO client-side:** `lib/seoScore.js` (`computeSeoScore`) — 6 check có trọng số (độ dài title/meta, từ khóa trong title/meta/đoạn mở đầu, cấu trúc H2+UL), 0-100, không gọi AI.

**(b) Sinh HÀNG LOẠT (Phase 4)** — nền qua queue, đáp vào **bảng staging**, admin duyệt từng SP:
```
Admin bấm "Sinh cho SP thiếu SEO" (hoặc tick chọn tay ở list)
  → POST /admin/products/seo/bulk {scope: missing|selected, product_ids?}
     • missing = active + (meta_title OR meta_description null); cả 2 scope BỎ SP đã có draft pending (không sinh trùng)
     • Bus::batch( GenerateSeoDraftJob mỗi SP )->allowFailures()  → trả {batch_id, queued}
  → mỗi GenerateSeoDraftJob (queue, RateLimited 'ai-seo' 10/phút, tries=3 backoff [30,60,120]):
     • build input TỪ Product (name/category/attributes/keyword/description/ảnh media Cloudinary)
     • generate($input,'all') → upsert product_seo_drafts(status=pending)
     • lỗi sau 3 lần → draft status=failed + error (không kéo cả batch nhờ allowFailures)
  → Màn "Duyệt SEO" (/admin/products/seo): tab Chờ duyệt / Lỗi
     • GET /admin/products/seo/drafts?status=... (kèm điểm SEO tính ở FE)
     • Áp dụng → POST .../seo/draft/apply (ghi các field CÓ GIÁ TRỊ lên product, draft=applied)
     • Bỏ → .../seo/draft/dismiss ; Lỗi → "Sinh lại" (bulk scope=selected 1 id)
     • poll GET /admin/products/seo/bulk/{batchId} mỗi 3s để hiện tiến độ
```
- **Bảng `product_seo_drafts`:** `unique(product_id)` (1 draft sống/SP, upsert khi sinh lại), `status pending|applied|failed|dismissed`, `batch_id`. **Không chạm SP thật** cho tới khi admin Áp dụng.
- **Điều kiện vận hành:** cần queue worker (`queue:work`) chạy — prod đã có trong `docker-compose.prod.yml`. RateLimiter `ai-seo` là **global** (không per-user) để cả đợt lớn rút đều dưới rate quota LLM.

> **Phản biện:** (1) Vì sao staging + duyệt thay vì ghi thẳng? An toàn — AI có thể sai, không đè nội dung biên tập tay cho tới khi người duyệt. (2) Vì sao queue + RateLimited + backoff? Gemini có **rate quota** (429 theo request/phút, độc lập với credit $300); sinh hàng trăm SP mà bắn thẳng sẽ 429 hàng loạt → xếp hàng, giới hạn 10/phút, lỗi thì lùi `[30,60,120]` rồi thử lại. (3) Vì sao `Bus::batch` + `allowFailures`? Có bộ đếm tiến độ sẵn (bảng `job_batches`) cho màn duyệt, và 1 SP lỗi không dừng cả đợt. (4) Vì sao tắt thinking? gemini-2.5-flash mặc định bật thinking, tokens đó tính vào `maxOutputTokens` → JSON bị cắt cụt (đây là copywriting, không cần reasoning).

---

## 10d. Media Library (thư viện ảnh dùng chung) — ĐÃ BUILD 2026-07-08

**Actor:** Admin (perm `manage_products`). **Entry:** `admin/media` (thư viện), `admin/products/{id}/media*` (gắn ảnh vào SP), `admin/categories` (ảnh danh mục).

**Vì sao đổi:** trước đây `product_media` **vừa là** ảnh vừa là lượt gắn — mỗi row giữ `cloudinary_id` riêng, xoá 1 row = xoá luôn file Cloudinary. Muốn **tái dùng** 1 ảnh cho nhiều SP/danh mục thì phải tách **asset** (file thật) khỏi **lượt gắn** (attachment). `product_media` được **tái cấu trúc thành bảng junction**; asset thật chuyển sang bảng mới `media_assets`.

- **Upload vào thư viện:** `MediaLibraryController::store` → `UploadLibraryMediaRequest` (validate `type in:image,video`, `file` mimes/size theo type, `alt_text` optional) → `MediaService::uploadToLibrary(UploadedFile, MediaType, ?alt)` → Cloudinary `uploadApi()->upload(...)` (transformation ảnh/video như cũ) → `MediaAsset::create([...])` (lưu `cloudinary_id/url/type/alt_text/width/height/bytes/original_filename` lấy từ response Cloudinary) → trả `MediaAssetResource`. Cloudinary lỗi → `MediaUploadException` → controller bắt, trả `503 MEDIA_UPLOAD_FAILED` (không phải 500 — lỗi phụ thuộc ngoài, client nên thử lại).
- **Danh sách thư viện:** `MediaLibraryController::index` — `withCount(['attachments','categories'])`, filter `type`/`search` (LIKE `original_filename`/`alt_text`)/`unused` (`whereDoesntHave` cả 2 quan hệ — **không** dùng `having()` trên cột đếm vì SQLite từ chối HAVING không gắn GROUP BY khi phân trang, `whereDoesntHave` portable cả 3 driver), offset pagination 24/trang, `usage_count = attachments_count + categories_count` gán tay vào từng item.
- **Gắn vào sản phẩm (attach):** `ProductMediaController::attach` → `AttachMediaRequest` (`media_asset_ids.*` phải `exists:media_assets,id`; `variant_id` nếu có phải `exists:product_variants,id` **scope theo `product_id` của route**) → `MediaService::attachToProduct(Product, assetIds, ?variantId)` (trong `DB::transaction`, tạo hàng loạt `ProductMedia` nối tiếp `sort_order` sau giá trị max hiện tại) → controller trả `product->media()->orderBy('sort_order')->get()` (danh sách đầy đủ, đã eager-load `asset` qua Resource) dạng `[ProductMediaResource]`.
- **Gỡ (detach) khỏi sản phẩm:** `ProductMediaController::destroy` — kiểm `media->product_id === product->id` (403 nếu không khớp, tự làm rõ ràng hơn route-model-binding ngầm) → `MediaService::detach(ProductMedia)` = **chỉ xoá row junction**, **không gọi Cloudinary**, asset vẫn sống (có thể đang gắn ở SP/variant/danh mục khác) → `204`.
- **Upload trực tiếp cho SP (giữ nguyên endpoint cũ):** `POST .../products/{product}/media` (`ProductMediaController::store`) giờ **upload vào thư viện rồi tự attach luôn** (`MediaService::upload` gọi `uploadToLibrary` + tạo `ProductMedia`) — vẫn trả `ProductMediaResource` y hệt hợp đồng cũ, nhưng asset đó giờ cũng xuất hiện trong thư viện chung.
- **Xoá cứng khỏi thư viện (có chặn):** `MediaLibraryController::destroy` → `MediaService::deleteAsset(MediaAsset)` → gọi `usageCount()` (= đếm `attachments()->count() + categories()->count()`, định nghĩa 1 chỗ trên `MediaAsset` model) → **>0** ném `MediaInUseException` (mang theo `usageCount`) → controller bắt, trả `409 MEDIA_IN_USE` kèm `error.details.usage_count`; **=0** → Cloudinary `destroy` + xoá row → `204`. DB `restrictOnDelete` trên FK `product_media.media_asset_id` là lớp chặn cuối (không cho xoá khi còn tham chiếu, kể cả nếu code check bị bỏ sót).
- **Ảnh danh mục qua thư viện:** `CategoryController::store/update` nhận thêm `media_asset_id` (nullable, `exists:media_assets,id`) bên cạnh `image_url`/`image_public_id` cũ (giữ để **backward-compat** — đường upload trực tiếp qua `uploadRaw` KHÔNG bị gỡ, vì có `UploadController` khác đang dùng chung) → `CategoryResource.image_url = asset?->url ?? image_url` (ưu tiên asset, fallback cột cũ) → `CategoryResource` có thêm field `media_asset_id`.

**Data model:**
- **`media_assets` (bảng mới):** asset thật — `cloudinary_id` (unique, **không bao giờ** lộ ra API), `url`, `type` (enum `MediaType`), `alt_text`, `width`/`height`/`bytes` (nullable, lấy từ Cloudinary response), `original_filename`.
- **`product_media` (tái cấu trúc thành junction):** giữ `id, product_id (cascadeOnDelete), variant_id (nullable), sort_order`; **thêm** `media_asset_id` FK → `media_assets` **`restrictOnDelete`**; **bỏ** `cloudinary_id/url/type/alt_text` (chuyển hết sang asset).
- **`categories`:** thêm `media_asset_id` FK → `media_assets`, nullable, `nullOnDelete`. `image_url`/`image_public_id` giữ lại (đọc/ghi backward-compat), không bị xoá.
- **3 migration theo thứ tự** (chạy tuần tự, migration sau phụ thuộc migration trước):
  1. `2026_07_09_000000_create_media_assets_table` — tạo bảng mới, không đụng bảng cũ.
  2. `2026_07_09_000001_add_media_asset_id_to_product_media_and_categories` — thêm cột FK **nullable** vào cả 2 bảng (chưa ràng buộc, để backfill chạy được).
  3. `2026_07_09_000002_backfill_media_assets` — **idempotent** (mọi thao tác đều `WHERE media_asset_id IS NULL`, chạy lại không tạo trùng): với mỗi `product_media` chưa có asset → tạo 1 `media_assets` row từ 4 cột cũ + gán `media_asset_id`; tương tự cho `categories` có ảnh (`image_public_id` không null); sau đó **drop 4 cột cũ khỏi `product_media`** (`cloudinary_id/url/type/alt_text`) + cố **tighten `media_asset_id` NOT NULL** — nhưng **SQLite không ALTER COLUMN NOT NULL tại chỗ được**, nên bước tighten bị `if (DB::getDriverName() !== 'sqlite')` bỏ qua khi test (SQLite); MySQL/Postgres (prod) vẫn siết non-null bình thường.

> **Phản biện:** (1) Vì sao repurpose `product_media` thành junction thay vì bảng mới song song? Giữ nguyên `product.media()`, `ProductMediaResource`, và toàn bộ route media hiện có — chỉ đổi **nguồn** của `url`/`type`/`alt_text` sang asset, tránh viết lại logic đã test kỹ. (2) Vì sao detach ≠ delete? Reuse là mục tiêu chính — gỡ khỏi 1 SP không được phép xoá ảnh nếu SP/danh mục khác còn dùng; xoá cứng chỉ cho phép khi `usage_count=0`, có `restrictOnDelete` ở DB làm lớp chặn cuối. (3) Vì sao `whereDoesntHave` thay vì `having()` cho filter `unused`? SQLite (môi trường test) từ chối HAVING không gắn GROUP BY trên query con của pagination — `whereDoesntHave` chạy đúng trên cả SQLite/MySQL/Postgres. (4) Vì sao SQLite bỏ qua bước tighten NOT NULL? Giới hạn kỹ thuật của SQLite (không ALTER COLUMN tại chỗ) — chấp nhận nullable ở môi trường test, prod (MySQL/Postgres) vẫn siết đúng.

### 10d.1 Asset, attachment và external side effect

`media_assets` là object tái sử dụng; `product_media` chỉ là attachment có sort order/variant scope. Upload library tạo Cloudinary object rồi DB asset; attach tạo nhiều attachment nhưng không upload lại. Detach chỉ xoá attachment. Delete asset trước hết tính usage và từ chối khi còn product/category dùng; khi được phép, DB delete và Cloudinary delete là hai hệ thống riêng nên failure/timeout ngoài transaction có thể tạo DB row trỏ object lỗi hoặc object mồ côi tuỳ thời điểm. `cloudinary_id` chỉ dùng server để destroy và **không serialize** qua API.

Reorder kiểm tất cả ID thuộc đúng product rồi cập nhật sort order; route literal `/media/reorder` đứng trước wildcard `{media}` để không bị route-model binding hiểu `reorder` là ID. Variant attachment phải thuộc product tương ứng. **Needs human confirmation:** Cloudinary lifecycle, backup, CDN invalidation và production upload preset/CORS không suy ra được từ repository.

### 10e. Tính toàn vẹn tổ hợp variant

`products.variant_options` định nghĩa tập option/giá trị hợp lệ. Server canonical hoá attributes theo option order thành `variantSignature`, yêu cầu không thiếu/thừa option và mọi value phải nằm trong danh sách; tên variant được derive từ các label theo cùng order. Create/bulk/update đều chạy lại invariant và unique combination, nên frontend Cartesian generator chỉ là UX preview—không thể bypass server bằng direct API. Bulk chạy transaction: một row sai/duplicate làm rollback cả batch. JSON object key order không phải identity; signature canonical mới là identity.

### 10f. Địa chỉ mặc định (cơ chế ngắn)

`AddressService::setDefault` xác nhận address thuộc user rồi chạy transaction: bỏ cờ default của các address khác và bật row đích. PostgreSQL partial unique index trên `user_id WHERE is_default=true` là invariant cuối cùng nếu hai request race; một transaction thua sẽ nhận conflict thay vì để hai default. `store` không nhận `is_default` từ client và tự gắn address đầu tiên làm default, nhưng check-then-create này không lock user: hai request tạo “địa chỉ đầu tiên” đồng thời có thể khiến một request vướng unique conflict. **Server + DB cùng enforce**, frontend không phải nguồn chân lý.

---

## 11. Khu vực Admin

**Actor:** Admin (mỗi nhóm 1 permission). **Entry:** prefix `/admin/*`.

- **Catalog:** `apiResource products` (CRUD + `show` cho trang edit), `categories` (CRUD, không `show`), `variants`, media upload (`POST /admin/products/{id}/media`) + **Media Library dùng chung** (§10d).
- **Order:** list + detail (`GET /admin/orders/{id}`) + `PATCH /admin/orders/{id}/status` (state machine: Paid→Processing→Shipped→Delivered…).
- **Voucher:** `apiResource vouchers`.
- **Review moderation:** approve/reject (§8).
- **SEO AI:** sinh mô tả/meta 1 SP + **sinh hàng loạt qua queue + màn duyệt** (§10c).
- **Người dùng:** gán role (§12), **khóa/mở khóa tài khoản** (§13b).
- **Dashboard:** `GET /admin/dashboard` (perm `view_dashboard`) — đếm đơn theo trạng thái, doanh thu, catalog, khách, review chờ duyệt.
- **Users/roles:** gán role cho user; **quản lý role động** (tạo/sửa/xoá role + tập permission — §12b);
  **Audit log:** `GET /admin/audit-logs`.

> **Phản biện:** Order status là **state machine** (`OrderService::transition` chỉ cho phép chuyển hợp lệ) → chống đổi trạng thái lung tung. Chuyển trạng thái admin sang `cancelled` hoàn kho/nhả voucher nhưng **không** tự chuyển hay ghi nhận tiền hoàn; đơn PayOS cần hoàn tiền dùng endpoint `/refund` riêng. Media upload hiện đi **server-side** qua Laravel (endpoint ký Cloudinary direct-upload có sẵn nhưng FE chưa dùng — divergence đã ghi nhận).

---

## 12. RBAC (phân quyền 3 lớp)

Mỗi lớp đều có thể từ chối:
1. **Middleware** `check.permission:<slug>` — có quyền hay không (thô).
2. **Policy/ownership** — sở hữu tài nguyên + đúng trạng thái (mịn).
3. **Action** — luật nghiệp vụ (verified purchase, còn hàng).

- **Cơ chế:** permission = **slug** (vd `manage_products`, `manage_orders`, `moderate_reviews`, `view_dashboard`, `manage_users`, `refund`, `view_audit`…); role gom slug; user có nhiều role. `Gate::before` cho `super_admin` **bypass mọi check**; ngược lại grant nếu **bất kỳ role nào của user** mang slug đang hỏi (`$user->hasPermission($ability)`). Middleware `check.permission:<slug>` chặn ở tầng route.
- **7 role seed sẵn** (`RolePermissionSeeder`, `firstOrCreate`+sync → idempotent, chạy lại prod an toàn): `super_admin` (toàn quyền qua Gate::before), `customer` (khách), và **5 role nhân viên**: `admin`, `store_manager`, `order_staff` (`manage_orders`,`view_dashboard`), `catalog_staff` (`manage_categories`,`manage_products`,`view_dashboard`), `moderator` (`moderate_reviews`,`view_dashboard`). Admin gán role qua `PATCH /admin/users/{id}/roles` + `GET /admin/roles`. [[staff-role-assignment]]
- **isStaff = role ≠ customer** → gate khu admin; và **chỉ `customer` mới mua được hàng** (chặn `StaffCannotPurchaseException` tại `OrderService::create`).

> **Phản biện:** Vì sao tự implement RBAC (không `spatie/laravel-permission`)? Phụ thuộc ít, đủ cho scope. Vì sao `Gate::before` cho super_admin? Tránh trường hợp seed thiếu 1 slug làm khoá cả admin. *Nợ đã biết:* các Policy class tồn tại nhưng ownership hiện check ad-hoc bằng query-scoping (`$user->roomScenes()->find()`), chưa gọi `$this->authorize()` — xem `internal/AI_CONTEXT.md`.

> ⚠️ **Vận hành:** sau khi thêm/sửa role-permission phải **seed lại** trên prod: `docker exec nestify_app php artisan db:seed --class=RolePermissionSeeder` (idempotent).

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
| **BE1 — Chủ lực (phần khó)** | _(tên)_ | §4 Đặt hàng · §5 Thanh toán PayOS + webhook · §6 Hoàn tiền · §13 Tồn kho & chống oversell · §10 AI Chatbot RAG (index + query) · §9 3D Room → order | Toàn bộ phần **transaction nhiều bước, idempotency webhook, atomic inventory, pipeline AI/Outbox** — cần người mạnh, dễ sai nhất, là điểm phản biện nặng ký nhất. |
| **BE2 — Nhẹ + 1 mảng phức tạp vừa** | _(tên)_ | §1 Auth & tài khoản · §2 Catalog (product/category/variant/options) · §7 Wishlist · §8 Review & moderation · §10b Personalization (recently viewed) · §11 Admin CRUD (voucher, dashboard, users/roles, audit) · §12 RBAC config · §13b Khóa/mở khóa tài khoản · §14 Audit log · **+ §3 Giỏ hàng & Voucher** (mảng phức tạp vừa) | Chủ yếu **CRUD + đọc + validate**, khối lượng vừa phải. Personalization + khóa/mở khóa tái dùng audit_logs + users/roles (đúng miền BE2). Nhận đúng **1 mảng có logic** là Giỏ/Voucher (snapshot giá + atomic consume) để vẫn nắm 1 luồng nghiệp vụ có chiều sâu. |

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
| Verify email / reset pass | `EmailVerificationController` + `VerifyEmailNotification::signature` (HMAC+TTL 60') · `PasswordResetController` (Laravel broker, TTL 60') | `EmailVerificationTest` |
| RAG index | `ProcessOutboxEvents`, `GenerateEmbedding` | `ProcessOutboxEventsTest` |
| RAG chat | `ChatbotService`, `RetrieveContext` | `ChatTest`, `RetrieveContextTest` (pgsql) |
| SEO AI (1 SP) | `ProductDescriptionGenerator`, `ProductAiController` | `ProductSeoTest` |
| SEO sinh hàng loạt | `GenerateSeoDraftJob`, `BulkSeoController`, `ProductSeoDraft` | `ProductSeoBulkTest` |
| Tồn kho (4 Action) | `ReserveInventory`/`CommitInventory`/`ReleaseInventory`/`RestockInventory`, `ReleaseExpiredReservations` | `OrderServiceTest`, `CreateOrderTest`, `PayosWebhookTest`, `ReleaseExpiredReservationsConcurrencyTest` |
| Media Library | `MediaService` (`uploadToLibrary`/`attachToProduct`/`detach`/`deleteAsset`/`usageCount`), `MediaLibraryController`, `ProductMediaController::attach` | `MediaLibraryTest`, `AdminMediaAttachTest`, `AdminCategoryMediaTest`, `MediaServiceLibraryTest`, `BackfillMediaAssetsTest` |
| Admin dashboard | `DashboardController` | `AdminDashboardTest` |
