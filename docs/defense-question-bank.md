# Ngân hàng câu hỏi phản biện theo domain — Nestify

> **Mục đích:** Chuẩn bị cho buổi bảo vệ đồ án tốt nghiệp.
> Mỗi câu hỏi kiểm tra hiểu biết về code thực tế, không phải lý thuyết chung.
> **Last updated:** 2026-07-25
>
> **Phản biện vận hành production:** setup VM/Docker, CI/CD, migration, HTTPS,
> Vertex AI, backup và recovery được tách thành
> [`15-production-operations-defense.md`](15-production-operations-defense.md).

---

## Authentication & Account Lifecycle

### Đăng ký (Register)

#### Q-A1-01 — Khi người dùng click "Đăng ký", request đi qua những tầng nào?
**Operation:** A1
**Trả lời ngắn:** `RegisterRequest` (validation) → `RegisterController::store` → `AuthService::register` → `User::create` + `createToken` trong `DB::transaction` → gửi mail verify best-effort ngoài transaction.
**Giải thích sâu:**
1. `RegisterRequest` kiểm tra `email` unique, `password` min:10 + confirmed
2. `RegisterController::store` gọi `AuthService::register`
3. `AuthService::register` mở transaction: tạo `User` (password hash qua cast `'password'=>'hashed'`, `email_verified_at=null`) + cấp Sanctum token (TTL 30 ngày, name='api')
4. **Ngoài transaction**: `sendEmailVerificationNotification()` bọc `try/catch` — nếu SMTP lỗi chỉ `Log::warning`, không rollback đăng ký
5. Response 201: `{token, user}` — đăng nhập được ngay nhưng bị chặn ở route `verified`
**Bằng chứng:**
- Route: `POST /auth/register` (middleware `throttle:auth`)
- Controller: `RegisterController.php:15-27`
- Service: `AuthService.php:21-52`
- Model: `User.php:15-17` (casts `password'=>'hashed`, `email_verified_at'=>'datetime`)
**Câu hỏi xoáy:** Vì sao cấp token ngay khi đăng ký? Tại sao mail gửi ngoài transaction? Sanctum lưu token dạng gì?

---

### Verify Email

#### Q-A3-01 — Cơ chế verify email hoạt động thế nào?
**Operation:** A3
**Trả lời ngắn:** Link chứa `id`, `expires`, `signature`. Signature = `hash_hmac('sha256', "id|email|expires", APP_KEY)`, TTL 60 phút. FE forward params → BE verify bằng `hash_equals` + kiểm hết hạn.
**Giải thích sâu:**
1. `VerifyEmailNotification` tạo signature từ `id|email|expires` + `APP_KEY`
2. Link trỏ `FRONTEND_URL/verify-email?id=&expires=&signature=`
3. FE POST params lên `POST /auth/verify-email` (route public, `throttle:auth`)
4. `EmailVerificationController::verify`: `findOrFail(id)` → check `expires < now()` (403 `LINK_EXPIRED`) → tính lại HMAC, `hash_equals` với signature (403 `INVALID_LINK` nếu sai) → `markEmailAsVerified()` + `event(Verified)`
5. Idempotent: đã verify → no-op, vẫn 200
**Bằng chứng:**
- Route: `POST /auth/verify-email` (public, `throttle:auth`)
- Controller: `EmailVerificationController.php:15-55`
- Notification: `VerifyEmailNotification::signature()`
**Câu hỏi xoáy:** Vì sao dùng `hash_equals` thay vì `==`? Vì sao không lưu token trong DB như reset password? Làm sao biết APP_KEY nếu code open-source?

#### Q-A4-01 — Link verify hết hạn thì sao?
**Operation:** A4
**Trả lời ngắn:** BE trả 403 `LINK_EXPIRED`, user bấm "Gửi lại" → `POST /auth/email/verification-notification` (auth, throttled 6/min) → gửi link mới.
**Bằng chứng:**
- Route: `POST /auth/email/verification-notification` (`auth:sanctum`, `throttle:6,1`)
- Controller: `EmailVerificationController.php:61-72`

### Đăng nhập (Login)

#### Q-A2-01 — Khi nhập sai mật khẩu và khi tài khoản bị khóa, response khác nhau thế nào?
**Operation:** A2
**Trả lời ngắn:** Sai email/mật khẩu → 401 `UNAUTHENTICATED`. Tài khoản `Archived` → 403 `ACCOUNT_INACTIVE`.
**Giải thích sâu:**
1. `AuthService::login`: query user by email, `Hash::check` password
2. Nếu sai thông tin (user null hoặc password sai) → `InvalidCredentialsException` → controller trả 401
3. Nếu đúng thông tin nhưng `$user->status === UserStatus::Archived` → `AccountArchivedException` → controller trả 403
4. Login thành công: xóa token cũ cùng name='api', cấp token mới TTL 30 ngày
5. Chưa verify VẪN đăng nhập được — chặn ở route `verified`, không ở login
**Bằng chứng:**
- Route: `POST /auth/login` (`throttle:auth`)
- Controller: `LoginController.php:18-42`
- Service: `AuthService.php:54-80`
- Enum: `UserStatus.php` (Active | Archived)
**Câu hỏi xoáy:** Vì sao xóa token cũ trước khi cấp token mới? Vì sao không kiểm `email_verified_at` ở login?

### Đặt lại mật khẩu (Forgot/Reset Password)

#### Q-A5-01 — Forgot password và verify email đều dùng link + TTL 60 phút. Khác nhau thế nào?
**Operation:** A5
**Trả lời ngắn:** Verify email dùng **HMAC stateless** (không lưu DB). Reset password dùng **Laravel Password broker** (lưu token vào bảng `password_reset_tokens`).
**Giải thích sâu:**
1. Verify: signature = `hash_hmac(sha256, "id|email|expires", APP_KEY)` — không cần bảng riêng
2. Reset: `POST /auth/forgot-password` → `Password::sendResetLink` (Laravel chuẩn) → lưu token vào `password_reset_tokens` → gửi mail
3. `POST /auth/reset-password {email, token, password}` → `Password::reset` đối chiếu token trong DB
4. Đặt lại xong → `$user->tokens()->delete()` (đá mọi phiên cũ)
5. Không lộ email tồn tại hay không (trả 200 chung cho forgot)
**Bằng chứng:**
- Controller: `PasswordResetController.php`
- Config: `config/auth.php` `passwords.users.expire=60`
- Route: `POST /auth/forgot-password`, `POST /auth/reset-password`

### Khóa tài khoản (Account Locking)

#### Q-AU3-01 — Khi admin khóa tài khoản, chuyện gì xảy ra với phiên đăng nhập hiện tại?
**Operation:** AU3
**Trả lời ngắn:** `$user->tokens()->delete()` — thu hồi toàn bộ Sanctum token → phiên hiện tại chết ngay ở request tiếp theo (401).
**Giải thích sâu:**
1. Admin gọi `PATCH /admin/users/{id}/status {status: "archived"}` (perm `manage_users`)
2. `UserService::setStatus`: guard tự-đổi (403), guard super_admin cuối (403), update `users.status`, nếu `Archived` → `$user->tokens()->delete()`, ghi `AuditLog` action `user.lock`
3. `AuthService::login` kiểm `$user->status === Archived` → 403 `ACCOUNT_INACTIVE` — không đăng nhập lại được
**Bằng chứng:**
- Service: `UserService.php:76-108`
- Route: `PATCH /admin/users/{id}/status`
- Login gate: `AuthService.php:67-68`
**Câu hỏi xoáy:** Vì sao không dùng `currentAccessToken()->delete()`? Có cần logout tất cả thiết bị không?

---

## Address Management

### Tạo địa chỉ đầu tiên

#### Q-D2-01 — Địa chỉ đầu tiên của user tự động thành default như thế nào?
**Operation:** D2
**Trả lời ngắn:** `AddressService::store` kiểm `$user->addresses()->exists()` → nếu chưa có address nào, set `is_default=true`. Client không được gửi `is_default`.
**Giải thích sâu:**
1. `POST /addresses {recipient_name, phone, address_line1, city, province, ...}`
2. `AddressService::store`: nếu user chưa có address → `$data['is_default'] = true`
3. Nếu 2 request tạo "địa chỉ đầu tiên" đồng thời: check-then-create không lock user → một request có thể vướng unique conflict trên partial index `WHERE is_default=true`
4. Partial unique index là invariant cuối cùng
**Bằng chứng:**
- Service: `AddressService.php:20-32`
- DB: Partial unique index `user_id WHERE is_default=true`
**Câu hỏi xoáy:** Điều gì xảy ra nếu 2 request tạo địa chỉ đầu tiên đồng thời?

### Đặt địa chỉ mặc định

#### Q-D5-01 — Làm sao đảm bảo chỉ 1 địa chỉ default mỗi user?
**Operation:** D5
**Trả lời ngắn:** `AddressService::setDefault` chạy transaction: clear tất cả default → set row đích. Partial unique index PostgreSQL `WHERE is_default=true` là invariant cuối.
**Bằng chứng:**
- Service: `AddressService.php:50-62`
- Route: `PATCH /addresses/{id}/default`
- DB: Partial unique index

---

## Catalog & Search

### Product listing

#### Q-L1-01 — Tại sao sort giá dùng min_price `min_price` denormalized thay vì join?
**Operation:** L1
**Trả lời ngắn:** Cursor pagination cần keyset trên **1 cột index được**. Join-aggregate `MIN(variant.price)` không ổn định cho keyset cursor. `min_price` sync qua `ProductVariantObserver::saved/deleted`.
**Giải thích sâu:**
1. `ProductService::list` dùng `cursorPaginate` (không offset) cho infinite scroll
2. Các cột sort được whitelist: `created_at`, `name`, `slug`, `price` (map → `min_price`), `base_price` (map → `min_price`)
3. Sort không hợp lệ → fallback `created_at desc`
4. `min_price` được `ProductVariantObserver` cập nhật mỗi khi variant thay đổi: `Product::refreshMinPrice()` = `min(price)` các variant active
**Bằng chứng:**
- Service: `ProductService.php:23-89`
- Observer: `ProductVariantObserver.php` (saved/deleted → `refreshMinPrice()`)

#### Q-L1-02 — Full-text search dùng websearch `websearch_to_tsquery` thay vì `to_tsquery` — vì sao?
**Operation:** L1
**Trả lời ngắn:** `to_tsquery` ném lỗi syntax nếu input có ký tự đặc biệt (`!`, `:`, `&`, `|`, `(`, `)`). `websearch_to_tsquery` chấp nhận input thô của người dùng, không crash.
**Bằng chứng:**
- Query: `ProductService.php:61-66` — `"search_vector @@ websearch_to_tsquery('simple', ?)"`

### Product detail

#### Q-L3-01 — available_stock được tính như thế nào và có phải live data không?
**Operation:** L3
**Trả lời ngắn:** `available_stock = stock_quantity - reserved_quantity` qua Eloquent accessor `ProductVariant::getAvailableStockAttribute()`. Là live data tại thời điểm query — không cache, nhưng **có thể stale ngay sau response** vì không lock.
**Bằng chứng:**
- Model: `ProductVariant.php` — accessor `available_stock`
- Resource: `ProductVariantResource.php` — chỉ expose `available_stock`, KHÔNG expose `reserved_quantity`

---

## Cart

#### Q-C2-01 — Thêm vào giỏ hàng có giữ chỗ tồn kho không?
**Operation:** C2
**Trả lời ngắn:** **Không.** Cart chỉ kiểm tra `available_stock >= quantity` tại thời điểm add. Không gọi `ReserveInventory`. Chốt chống oversell thật nằm ở `ReserveInventory` trong transaction tạo order.
**Giải thích sâu:**
1. `CartService::addItem`: `$variant = ProductVariant::active()->findOrFail($variantId)` → tính `totalQuantity` nếu item đã tồn tại → `$variant->available_stock < $totalQuantity` → `InsufficientStockException`
2. Không có `ReserveInventory`, không có row lock, không có atomic update
3. Giữa lúc add cart và lúc checkout, người khác có thể mua hết → checkout sẽ thất bại
4. Unit price snapshot = `$variant->price` tại thời điểm add
**Bằng chứng:**
- Service: `CartService.php:33-70`
- Route: `POST /cart/items` (`auth:sanctum` + `verified`)
**Câu hỏi xoáy:** Tại sao không reserve khi add cart? Điều gì xảy ra nếu 2 người cùng add sản phẩm cuối cùng?

#### Q-O2-01 — Khi checkout, giá thanh toán lấy từ đâu?
**Operation:** O2
**Trả lời ngắn:** Từ `unit_price_snapshot` trong cart items. `OrderService::create` dòng 108: `$subtotal = $cart->items->sum(fn ($i) => $i->unit_price_snapshot * $i->quantity)`. **Không** đọc lại giá variant hiện hành.
**Bằng chứng:**
- Service: `OrderService.php:107-108`
**Câu hỏi xoáy:** Nếu shop tăng giá sau khi khách đã add cart thì sao? Client có thể gửi giá tự chọn không?

---

## Order & Checkout

#### Q-O2-02 — Order creation transaction — những gì rollback và những gì không?
**Operation:** O2
**Trả lời ngắn:** **Rollback:** reserve inventory, consume voucher, tạo order, snapshot, clear cart. **Không rollback:** PayOS session (chưa tạo ở bước này), email (dispatch sau commit).
**Giải thích sâu:**
1. `OrderService::create` mở `DB::transaction`
2. Bên trong: lock user row (nếu có idempotency key) → validate cart không rỗng → validate address ownership → `ReserveInventory` từng item (atomic UPDATE) → tính subtotal từ snapshot → `ApplyVoucher` (validate) → tạo Order → nếu COD: `CommitInventory` ngay → `ConsumeVoucher` (atomic UPDATE) → `SnapshotOrderData` → clear cart
3. Bất kỳ exception nào → rollback toàn bộ
4. Events dispatch **sau** commit (không có event nào trong transaction này)
**Bằng chứng:**
- Service: `OrderService.php:57-163`
- Route: `POST /orders` (`auth:sanctum` + `verified`)

#### Q-O2-03 — Chống double-submit khi user bấm "Đặt hàng" 2 lần?
**Operation:** O2
**Trả lời ngắn:** `Idempotency-Key` header. BE lock user row → tìm order có cùng key → nếu tồn tại, kiểm fingerprint → khớp: replay order cũ; khác: 409 `DUPLICATE_IDEMPOTENCY_KEY`. Unique DB index trên `(user_id, idempotency_key)` là invariant cuối.
**Giải thích sâu:**
1. FE tạo UUID qua `crypto.randomUUID()`, lưu trong `sessionStorage` + Zustand
2. FE gửi header `Idempotency-Key` khi POST /orders
3. BE: `OrderService::create` lock user row (`lockForUpdate`) → query `Order::where(user_id, idempotency_key)` → nếu có, `hash_equals` fingerprint → replay hoặc 409
4. Fingerprint = `hash('sha256', json_encode([address_id, voucher_code, source, ...]))` — chuẩn hóa payload
**Bằng chứng:**
- FE: `lib/idempotency.js:31-48`
- BE: `OrderService.php:68-92`
- BE: `OrderCreateDTO.php:38-48`

#### Q-O2-04 — COD và PayOS khác nhau thế nào trong order creation?
**Operation:** O2
**Trả lời ngắn:** COD: `status=Processing` + `CommitInventory` ngay (bán đứt). PayOS: `status=PendingPayment` + chỉ `ReserveInventory` (giữ chỗ).
**Bằng chứng:**
- Service: `OrderService.php:119-147`

---

## Inventory

#### Q-XDOMAIN-INV — 4 Action tồn kho — mỗi cái làm gì?
**Trả lời ngắn:**
| Action | SQL | stock | reserved | available |
|---|---|---|---|---|
| ReserveInventory | `SET reserved += q WHERE stock-reserved >= q` | - | +q | -q |
| CommitInventory | `SET stock -= q, reserved -= q` (CASE clamp) | -q | -q | không đổi |
| ReleaseInventory | `SET reserved = CASE WHEN reserved<q THEN 0 ELSE reserved-q END` | - | -q | +q |
| RestockInventory | `SET stock += q` | +q | - | +q |
**Bằng chứng:**
- `ReserveInventory.php:8-20`
- `CommitInventory.php:19-31`
- `ReleaseInventory.php:9-15`
- `RestockInventory.php:18-25`

#### Q-O2-05 — ReserveInventory chống oversell?
**Operation:** O2
**Trả lời ngắn:** Điều kiện `WHERE stock_quantity - reserved_quantity >= q` nằm **trong cùng câu UPDATE**. DB đảm bảo atomic — 2 request đồng thời tranh món cuối, chỉ 1 request có `affected=1`.
**Bằng chứng:**
- SQL: `ReserveInventory.php:11-12` — `UPDATE ... SET reserved_quantity = reserved_quantity + ? WHERE id = ? AND stock_quantity - reserved_quantity >= ?`
- Check: dòng 15-18 — `if ($affected === 0)` → `InsufficientStockException`

#### Q-O4-01 — Release vs Restock — khi nào dùng cái nào?
**Operation:** O4
**Trả lời ngắn:** **Release:** đơn chưa thanh toán (PendingPayment) — chỉ nhả giữ chỗ, không đụng stock thật. **Restock:** đơn đã thanh toán/xác nhận (Paid/Processing) — cộng lại stock thật. Quyết định dựa trên **status trước khi hủy**.
**Bằng chứng:**
- `OrderService::reverseOrderHolds:231-256` — `$committed = in_array($status, [Paid, Processing, Shipped])`

---

## Payment

#### Q-P3-01 — Webhook và reconcile — cái nào là nguồn sự thật?
**Operation:** P3
**Trả lời ngắn:** Webhook là nguồn chính (PayOS chủ động gọi). Reconcile là fallback (FE/BE chủ động hỏi PayOS). Cả 2 dùng chung `recordTransaction` idempotent → không double-count.
**Giải thích sâu:**
1. Webhook: `POST /webhooks/payment/payos` (public) → `PaymentWebhookController::payos` → `PaymentService::handleCallback` → verify HMAC → `recordTransaction`
2. Reconcile FE: `POST /orders/{id}/payment/reconcile` (auth) → `PaymentSessionController::reconcile` → `PaymentService::reconcile` → gọi PayOS `fetchTransactionStatus` → nếu success → `recordTransaction`
3. Reconcile scheduler: `payments:reconcile-stale` mỗi 5 phút → chọn order `pending_payment`, `created_at 10-30 phút trước` → gọi `PaymentService::reconcile`
4. `recordTransaction`: `Payment::firstOrCreate(['gateway_transaction_id'])` → `wasRecentlyCreated` check → chỉ winner mới dispatch event + commit inventory
**Bằng chứng:**
- Webhook controller: `PaymentWebhookController.php:21-25`
- Reconcile controller: `PaymentSessionController.php:45-54`
- Service: `PaymentService.php:83-103` (handleCallback), `117-170` (reconcile), `181-236` (recordTransaction)
- Command: `ReconcileStalePaymentsCommand.php`
- Scheduler: `routes/console.php:8`

#### Q-P3-02 — Webhook sau khi order hết hạn đã hết hạn thì sao?
**Operation:** P3
**Trả lời ngắn:** `recordTransaction` kiểm `Order::where(status, PendingPayment)->update(status, Paid)` → `$updated > 0` mới commit inventory. Nếu order đã `cancelled` (bị expiry sweep hủy) → `$updated=0` → không commit → idempotent.
**Bằng chứng:**
- `PaymentService.php:209-229` — `$updated = Order::where(id)->where(status, PendingPayment)->update(status, Paid)`

---

## Cancellation & Refund

#### Q-O4-02 — Khách hủy đơn — những trạng thái nào được phép?
**Operation:** O4
**Trả lời ngắn:** `pending_payment`, `paid`, `processing`. Chặn từ `shipped` (422 với message cụ thể).
**Giải thích sâu:**
1. `OrderService::cancel`: ownership check (403) → status check: `in_array($order->status, [PendingPayment, Paid, Processing])` → nếu không, trả 422 với message theo trạng thái
2. Trong transaction: `reverseOrderHolds` (release/restock inventory + release voucher) → `recordCancellationRefund` (nếu có Payment success, ghi refund, báo admin chuyển tiền tay) → set `Cancelled` → audit → dispatch `OrderCancelledByCustomer`
**Bằng chứng:**
- Service: `OrderService.php:175-221`
- Route: `POST /orders/{id}/cancel`
**Câu hỏi xoáy:** Vì sao `shipped` không được hủy? Nếu đơn đã thanh toán, tiền về đâu?

#### Q-P4-01 — Admin full refund — vì sao không dùng chung hàm với customer cancel?
**Operation:** P4
**Trả lời ngắn:** `PaymentService::refund` (admin) tự restock + cancel order. Nếu reuse trong `OrderService::cancel` (customer) sẽ **double-restock** vì `cancel` đã gọi `reverseOrderHolds` riêng. Nên tách `recordCancellationRefund` (chỉ ghi tiền) dùng chung.
**Bằng chứng:**
- `PaymentService.php:259-331` (refund — có restock)
- `PaymentService.php:343-382` (recordCancellationRefund — không restock)
- `OrderService.php:203` (cancel gọi recordCancellationRefund)

---

## AI/RAG

#### Q-S1-01 — Outbox Pattern thế nào?
**Operation:** S1
**Trả lời ngắn:** Observer ghi `outbox_events` (pending) **trong cùng transaction** với thao tác gốc → Scheduler mỗi phút chạy `process:outbox` → claim batch (FOR UPDATE SKIP LOCKED, ≤50, attempts<3) → chunk text → Vertex embedding → upsert `embeddings` → mark processed/failed.
**Bằng chứng:**
- Observer: `ProductObserver.php`, `ReviewObserver.php`
- Command: `ProcessOutboxCommand.php`
- Action: `ProcessOutboxEvents.php`
- Scheduler: `routes/console.php:5`

#### Q-AI1-01 — Thiếu context không gọi LLM?
**Operation:** AI1
**Trả lời ngắn:** Chặn hallucination. Nếu không có đoạn nào có cosine distance < 0.4, trả về `"Tôi không có thông tin này."` — không gọi Gemini.
**Bằng chứng:**
- `ChatbotService.php:45-49` — `if ($contexts->isEmpty()) { return ['reply' => self::NO_CONTEXT_REPLY, ...] }`

---

## RBAC

---

## Room Planner

#### Q-RP8-01 — Convert scene → order đi qua những bước nào?
**Operation:** RP8
**Trả lời ngắn:** `RoomSceneService::convertToOrder`: clear cart → add từng item từ scene → `OrderService::create`. Transaction lồng (savepoint) — nếu order creation fail, rollback cả việc clear cart.
**Bằng chứng:**
- Service: `RoomSceneService.php` (convertToOrder method)
- Route: `POST /room-scenes/{id}/convert-to-order`

size/size của model trong phòng không?
**Trả lời ngắn:** Không. Backend chỉ validate position/rotation là số, scale ≈ 1 (±0.000001). Wall clamp, overlap, bounds check là **client-only**. Direct API có thể lưu đồ ngoài phòng.
**Bằng chứng:**
- Service: `RoomSceneService.php` (update method — chỉ validate numeric, scale trong tolerance)

---

## Scheduler & Queue

#### Q-S1-03 — Scheduler không chạy 1 giờ 1 giờ?
**Operation:** S1
**Trả lời ngắn:** Outbox events tích lũy (status=pending, không mất). Email bị trễ. Release expired reservations: đơn `pending_payment` quá 30 phút sẽ không bị hủy tự động → tồn kho bị giữ chỗ vô thời hạn. Reconciliation: đơn đã thanh toán nhưng mất webhook sẽ stuck ở `pending_payment`.
**Bằng chứng:**
- Scheduler: `routes/console.php` (mỗi 1 phút cho outbox, mỗi 5 phút cho reconcile/release)
- Command: `ReleaseExpiredReservationsCommand.php` — `Order::expired()` = `pending_payment WHERE created_at < now()-30min`

#### Q-S3-01 — Deploy 2 scheduler instance thì sao?
**Operation:** S3
**Trả lời ngắn:** `withoutOverlapping()` dùng Redis lock — cùng host không chạy chồng. Khác host: row lock (`lockForUpdate`) + re-check status là bảo vệ. `ReleaseExpiredReservations` đọc lại order dưới lock → re-check status → chỉ 1 instance thắng.
**Bằng chứng:**
- `ReleaseExpiredReservations.php:32-47` — lockForUpdate + re-check status + age
- Scheduler: `routes/console.php:8-9` — `withoutOverlapping()`

---

## Media Library

#### Q-AM5-01 — Detach không xóa Cloudinary?
**Operation:** AM5
**Trả lời ngắn:** Asset có thể đang được dùng ở sản phẩm/variant/danh mục khác. Chỉ xóa asset khi `usageCount() = 0`. `restrictOnDelete` trên FK là backstop.
**Bằng chứng:**
- Service: `MediaService.php` (detach method — chỉ xóa junction row)
- Model: `MediaAsset.php` (usageCount method)
- DB: FK `product_media.media_asset_id` → `media_assets` RESTRICT

#### Q-AM1-01 — Upload media transaction scope `upload()` (AM1) — transaction bọc những gì?
**Operation:** AM1
Operation: AM1
**Trả lời ngắn:** `uploadToLibrary` (Cloudinary API + `MediaAsset::create`) chạy NGOÀI transaction. Transaction chỉ bọc `ProductMedia::create` (attachment row). Nếu DB fail sau Cloudinary OK → orphan asset.
**Bằng chứng:** `MediaService.php:47-61` — gọi `uploadToLibrary` TRƯỚC `DB::transaction`
**Câu hỏi xoáy:** Làm sao phát hiện orphan asset?

#### Q-ML4-01 — Delete asset failure boundary Cloudinary vs DB?
**Operation:** ML4
Operation: ML4
**Trả lời ngắn:** Cloudinary destroy (best-effort trong `try/catch`) chạy TRƯỚC `$asset->delete()`. Nếu Cloudinary fail → DB row vẫn bị xoá → broken URL. Nếu DB delete fail → Cloudinary object đã bị xoá → orphan. Không có distributed transaction.
**Bằng chứng:** `MediaService.php:262-278`
**Câu hỏi xoáy:** Cái nào nghiêm trọng hơn — broken URL hay orphan asset?

---

## Room Planner

#### Q-RP4-01 — Update scene delete+recreate items thay vì diff?
**Operation:** RP4
Operation: RP4
**Trả lời ngắn:** State editor FE là nguồn sự thật. Gửi toàn bộ items mới, server delete all + recreate → idempotent, không cần diff từng item, không phải track ID client-side.
**Bằng chứng:** `RoomSceneService.php:117-123` — `$scene->items()->delete()` → `$scene->items()->create($item)` loop
**Câu hỏi xoáy:** Có vấn đề gì về performance với nhiều items không?

#### Q-RP7-01 — Share token idempotent — tại sao?
**Operation:** RP7
Operation: RP7
**Trả lời ngắn:** `$scene->share_token = $scene->share_token ?? Str::random(32)` — nếu đã có token (đã share trước đó), giữ nguyên. Chia sẻ lại không đổi link đã gửi cho người khác.
**Bằng chứng:** `RoomSceneService.php:163-171` — `'share_token' => $scene->share_token ?? Str::random(32)`
**Câu hỏi xoáy:** Làm sao revoke share?

#### Q-RP8-02 — Convert to order savepoint?
**Operation:** RP8
Operation: RP8
**Trả lời ngắn:** `DB::transaction` outer bọc clear cart + repopulate + `OrderService::create`. `OrderService::create` mở transaction lồng (savepoint). Nếu order creation fail (hết hàng, voucher hết) → rollback toàn bộ → cart cũ của khách không bị xoá.
**Bằng chứng:** `RoomSceneService.php:186-202` — `DB::transaction(function() { clearAfterCheckout; addItem loop; orderService->create })`
**Câu hỏi xoáy:** Nếu user đang có cart đầy thì convert sẽ xoá cart đó — có nên cảnh báo không?

#### Q-RP4-02 — Backend không kiểm tra vị trí model?
**Operation:** RP4
Operation: RP2, RP4
**Trả lời ngắn:** Không. Server chỉ validate position/rotation là số, scale ≈ 1. Wall clamp, Y=0, overlap check là **client-only** (three.js projection). Direct API có thể gửi position ngoài phòng.
**Bằng chứng:** `RoomSceneService.php` — không có bounds check. FE: `editorStore.js` — `projectTransform` clamp.
**Câu hỏi xoáy:** Đây là bug hay design decision?

---

## AI SEO

#### Q-ASEO2-02 — SeoDraftJob retry classify failure thế nào?
**Operation:** ASEO2
Operation: ASEO2
**Trả lời ngắn:** `InvalidArgumentException` = input validation fail → `$this->fail($e)` (không retry). Các exception khác (timeout, network, rate-limit) → bubble up, Laravel retry theo `$tries=3` + `backoff=[30,60,120]`. Sau 3 retry → `failed()` callback → upsert draft status=failed.
**Bằng chứng:** `GenerateSeoDraftJob.php:59-68` (shouldRetry), `111-118` (InvalidArgumentException path), `125-136` (failed callback)
**Câu hỏi xoáy:** Nếu Vertex trả JSON không parse được, đó là lỗi gì?


#### Q-ASEO1-01 — SSRF guard image_urls — hoạt động thế nào?
**Operation:** ASEO1
Operation: ASEO1
**Trả lời ngắn:** `ProductDescriptionGenerator::ALLOWED_IMAGE_HOSTS = ['res.cloudinary.com']`. Khi fetch ảnh cho vision context, kiểm `parse_url($imageUrl, PHP_URL_HOST)` → nếu không nằm trong allowlist → bỏ qua. `allow_redirects=false` → chặn redirect SSRF.
**Bằng chứng:** `ProductDescriptionGenerator.php:28` (ALLOWED_IMAGE_HOSTS), method `imageParts`
**Câu hỏi xoáy:** Nếu Cloudinary URL redirect sang internal endpoint thì sao?

#### Q-ML1-01 — Unused filter whereDoesntHave — vì sao không dùng `having`?
**Operation:** ML1
Operation: ML1
**Trả lời ngắn:** SQLite từ chối `HAVING` không `GROUP BY` trong pagination count subquery. `whereDoesntHave` portable SQLite/MySQL/Postgres.
**Bằng chứng:** `MediaLibraryController.php:34-41`

---

## Address Management

#### Q-D4-01 — User xoá địa chỉ mặc định?
**Operation:** D4
**Trả lời ngắn:** Address bị xoá cứng. User không còn default. Không có logic tự chọn default mới. Lần tạo address tiếp theo sẽ tự động thành default.
**Bằng chứng:** `AddressService.php:43-48` (delete), `20-32` (store — auto default nếu chưa có)
**Câu hỏi xoáy:** Điều này có gây lỗi gì khi checkout không?

#### Q-D5-02 — Partial unique index `WHERE is_default=true` bảo vệ gì?
**Operation:** D5
**Trả lời ngắn:** Chống race condition khi 2 request set default đồng thời. Sau khi cả 2 clear tất cả default, 1 request COMMIT set row đích trước; request thứ 2 COMMIT sau → unique violation → rollback. Application code không tự handle lỗi này (sẽ 500), nhưng xác suất cực thấp vì 2 request set default cho cùng user đồng thời là tình huống hiếm.
**Bằng chứng:** DB migration partial unique index; `AddressService.php:56-59`

---

## Catalog & Search

#### Q-L1-03 — Cursor pagination thế nào trong product listing?
**Operation:** L1
**Trả lời ngắn:** `cursorPaginate($limit)` dùng con trỏ (không offset). Sort cột phải có index để keyset ổn định. `min_price` denormalized được dùng cho sort giá thay vì join aggregate.
**Bằng chứng:** `ProductService.php:88` — `$query->cursorPaginate($dto->limit)`
**Câu hỏi xoáy:** Tại sao không dùng offset pagination cho storefront?

#### Q-OB1-01 — min_price đồng bộ?
**Operation:** OB1
**Trả lời ngắn:** `ProductVariantObserver::saved/deleted` gọi `Product::refreshMinPrice()` = `min(price)` các variant `is_active`. Update bằng Eloquent `save()`, không bắn event (tránh đệ quy observer).
**Bằng chứng:** `ProductVariantObserver.php` (method saved/deleted)
**Câu hỏi xoáy:** Nếu observer fail thì data có inconsistent không?

#### Q-L2-01 — Best-sellers inner join — tại sao?
**Operation:** L2
Operation: L2
**Trả lời ngắn:** `ProductService::bestSellers` dùng `join('product_variants', ...)` (INNER JOIN) để loại `order_items` có variant đã bị xóa. Sản phẩm không còn variant khả dụng sẽ không xuất hiện trong ranking.
**Bằng chứng:** `ProductService.php:109-117` — `->join('product_variants', 'product_variants.id', '=', 'order_items.variant_id')`
**Câu hỏi xoáy:** Nếu muốn hiển thị cả sản phẩm ngừng bán trong ranking thì sửa thế nào?

#### Q-L3-02 — Product detail ẩn gì khỏi API response?
**Operation:** L3
Operation: L3
**Trả lời ngắn:** `ProductVariantResource` KHÔNG serialize `cloudinary_id`, `reserved_quantity`. Chỉ expose `available_stock` (= `stock_quantity - reserved_quantity`). `ProductResource` chỉ load active variants. Product archived → 404.
**Bằng chứng:** `ProductVariant.php:62-65` (accessor), `ProductService.php:145` (→active()), `ProductResource.php`
**Câu hỏi xoáy:** Vì sao không expose `reserved_quantity` ra API?

#### Q-L4-01 — Category tree 2 cấp chỉ 2 cấp?
**Operation:** L4
Operation: L4, AC2, AC3
**Trả lời ngắn:** Application-level check trong `CategoryService::create` và `::update`: nếu `parent_id` được set, kiểm `parent.parent_id === null` (cha phải là root). Nếu category đang có children, không cho chuyển thành con (sẽ tạo cấp 3). Không có DB constraint — hoàn toàn dựa vào application code.
**Bằng chứng:** `CategoryService.php:55-97`
**Câu hỏi xoáy:** Điều gì xảy ra nếu ai đó INSERT trực tiếp vào DB bỏ qua application code?

---

## Admin Product & Variant

#### Q-AV1-01 — Variant signature canonical thế nào?
**Operation:** AV1
Operation: AV1, AV2, AV3
**Trả lời ngắn:** `variantSignature` nối `label` của từng option theo **đúng thứ tự option** khai báo trong `variant_options`, dùng separator `\x01`. JSON key order không phải identity → signature mới là identity chính tắc.
**Luồng code:** `ProductService.php:245-252` — `foreach ($options as $option) { $parts[] = $attributes[$option['name']]; }` → `implode("\x01", $parts)`.
**Bằng chứng:** `ProductService.php:245-252`, unique index `(product_id, options_key)`
**Câu hỏi xoáy:** Vì sao dùng `\x01` làm separator thay vì dấu phẩy?

#### Q-AV2-01 — Bulk variant rollback
**Operation:** AV2
Operation: AV2
**Trả lời ngắn:** `bulkCreateVariants` chạy trong `DB::transaction`. Nếu bất kỳ `createVariant` nào fail (vd: signature trùng, validation sai, SKU collision) → toàn bộ transaction rollback → không row nào được tạo.
**Bằng chứng:** `ProductService.php:322` — `DB::transaction(function () use (...) { ... })`
**Câu hỏi xoáy:** Tại sao không dùng savepoint cho từng row để partial success?

#### Q-AP2-01 — ProductObserver Outbox trigger?
**Operation:** AP2
Operation: AP2, AP4
**Trả lời ngắn:** `ProductObserver::created` (luôn ghi). `ProductObserver::updated` — chỉ ghi khi `wasChanged(['name', 'description', 'attributes'])`. Thay đổi `status`, `min_price`, `meta_title`... không trigger outbox.
**Bằng chứng:** `ProductObserver.php`
**Câu hỏi xoáy:** Nếu product bị archive, outbox event cũ có được cleanup không?

---

## Wishlist

#### Q-W2-01 — Wishlist item key product_id `(wishlist_id, product_id)` mà không phải `variant_id`?
**Operation:** W2
**Trả lời ngắn:** Thiết kế cố ý: wishlist là "theo dõi sản phẩm", không phải "theo dõi biến thể". Khi add lại cùng product, variant_id được cập nhật (upsert). Migration `2026_07_22_000001` đã đổi key từ `variant_id` sang `product_id`.
**Bằng chứng:** `WishlistService.php:35-47` (upsert theo wishlist_id+product_id)
**Câu hỏi xoáy:** Nếu user muốn theo dõi 2 variant của cùng 1 product thì sao?

---

## Review & Moderation

#### Q-R1-01 — Verified Purchase check như thế nào?
**Operation:** R1
**Trả lời ngắn:** `ReviewService::create` query: `Order::where('id', order_id)->where('user_id', userId)->where('status', Delivered)->whereHas('items', fn($q) => $q->whereHas('variant', fn($q2) => $q2->where('product_id', productId)))->exists()`. Cả 4 điều kiện: order đúng, user đúng, đã delivered, có variant thuộc product.
**Bằng chứng:** `ReviewService.php:68-72`
**Câu hỏi xoáy:** Có cần index gì cho query này không?

#### Q-ARM2-01 — Review index RAG chỉ sau khi approved?
**Operation:** ARM2
**Trả lời ngắn:** `ReviewObserver::updated` chỉ ghi `OutboxEvent` khi status đổi sang `approved`. Review pending/rejected không vào RAG index — tránh nội dung chưa duyệt thành nguồn trả lời chatbot.
**Bằng chứng:** `ReviewObserver.php` (method updated, check `$review->wasChanged('status')` và `$review->status === Approved`)

---

## Personalization

#### Q-Z1-01 — recordProductView fire-and-forget — lỡ fail thì sao?
**Operation:** Z1
**Trả lời ngắn:** Fail hoàn toàn silent. FE không await, không toast, không retry. Mục đích: không làm chậm page load. Nếu fail, recently-viewed list sẽ thiếu sản phẩm đó, nhưng đây là tính năng phụ trợ — không ảnh hưởng nghiệp vụ chính.
**Bằng chứng:** FE: `useRecordProductView()` (mutation, không await). BE: `RecentlyViewedController::store` ghi `AuditLog` row `action='product_viewed'`.
**Câu hỏi xoáy:** AuditLog có bị phình không nếu ghi mọi lượt xem?

#### Q-Z2-01 — Dedup recently-viewed PHP thay vì SQL `DISTINCT ON`?
**Operation:** Z2
**Trả lời ngắn:** Portable — code chạy giống trên SQLite (test) và PostgreSQL (prod). `RecentlyViewedService::index`: scan audit events → dedup PHP-side (giữ lần xem mới nhất per product) → load `products` active thực.
**Bằng chứng:** `RecentlyViewedService.php` — dedup logic PHP-side
**Câu hỏi xoáy:** Có scale được với hàng triệu audit events không?

---

## RBAC

#### Q-AA1-01 — access.denied audit — ghi khi nào, không ghi khi nào?
**Operation:** AA1
**Trả lời ngắn:** **Ghi:** user đã đăng nhập, `CheckPermission` middleware từ chối (thiếu slug). **Không ghi:** user chưa đăng nhập (401). **Không ghi:** từ chối ở Policy hoặc business rule (lớp 2/3).
**Giải thích sâu:** `CheckPermission::handle` — ở nhánh từ chối, gọi `logDenied` tạo `AuditLog` action `access.denied` với `new_values = {permission, method, path}`. Bọc `try/catch` — audit fail bị nuốt, response 403 vẫn trả.
**Bằng chứng:** `CheckPermission.php` (method handle, logDenied)
**Câu hỏi xoáy:** Vì sao không ghi 401? Tại sao audit fail không được phép chặn 403?

#### Q-AA1-02 — Audit denial khi DB fail khi ghi audit thì request có bị chặn không?
**Operation:** AA1
Operation: CheckPermission middleware
**Trả lời ngắn:** Không. `logDenied` bọc `try/catch` → nếu `AuditLog::create` fail → `Log::warning` → **vẫn trả 403**. Audit là phụ trợ, bảo mật (403) là hợp đồng chính.
**Bằng chứng:** `CheckPermission.php` (logDenied method)
**Câu hỏi xoáy:** Các AuditLog khác (cancel order, refund...) có bọc try/catch không? (Không — lỗi sẽ propagate)

---

## AI/RAG

#### Q-S1-02 — SKIP LOCKED trong Outbox processing để làm gì?
**Operation:** S1
**Trả lời ngắn:** Cho phép nhiều queue worker cùng claim events mà không block nhau. Mỗi worker claim batch ≤ 50 events, lock row đang xử lý → worker khác skip qua row bị lock → claim events khác.
**Bằng chứng:** `ProcessOutboxEvents.php` (claimPendingEvents method — `FOR UPDATE SKIP LOCKED`)
**Câu hỏi xoáy:** Nếu chỉ có 1 worker thì `SKIP LOCKED` có tác dụng gì không?

---

## AI SEO Bulk Generation

#### Q-ASEO2-01 — Bus::batch allowFailures trong bulk SEO — vì sao?
**Operation:** ASEO2
**Trả lời ngắn:** 1 sản phẩm lỗi (vd AI trả JSON không parse được) không được dừng cả batch. `allowFailures()` → job fail → đánh dấu failed trong batch, job khác vẫn chạy. FE poll `GET /admin/products/seo/bulk/{batchId}` để hiện tiến độ (tổng, pending, failed).
**Bằng chứng:** `BulkSeoController.php` — `Bus::batch(...)->allowFailures()`
**Câu hỏi xoáy:** Nếu tất cả job đều fail thì batch có bị stuck không?

---

## 3D Room Planner — GLB Model

#### Q-M3-01 — Presign measure confirm 3 bước?
**Operation:** M3
**Trả lời ngắn:** Tách concern và failure boundary:
1. **Presign:** Browser PUT trực tiếp R2 → Laravel không liên quan network/file size. Token có expiry.
2. **Measure:** Copy object về server, kiểm GLB header, chạy Node.js processor (timeout 120s) → chỉ đọc, không ghi DB.
3. **Confirm:** Transaction: lock variant row → đọc measured token → bake scale → PUT immutable object R2 → GHOST DB row → consume token. Row lock chặn double-confirm.
**Bằng chứng:** `VariantModelController.php` (presign, measure, confirm). `VariantModelWorkflow.php` (confirm logic)
**Câu hỏi xoáy:** Nếu browser PUT thành công nhưng mất mạng trước khi gọi measure thì staged object có bị cleanup không? (Có — `models:cleanup-staging --hours=3`)

---

## Scheduler

#### Q-S2-01 — Reconciliation trước hay sau expiry sweep?
**Operation:** S2
**Trả lời ngắn:** Trong `routes/console.php`, reconcile được đăng ký **trước** expiry sweep. Cả 2 chạy mỗi 5 phút, `withoutOverlapping` riêng. Cửa sổ thời gian không chồng: reconcile chọn order `created_at > now-30'` (10-30 phút), expiry chọn `created_at < now-30'` (trên 30 phút). Đúng mốc 30 phút chưa thuộc tập nào cho tới tick sau.
**Bằng chứng:** `routes/console.php:8-9`; `ReconcileStalePaymentsCommand.php:22-32`; `Order.php:56-59` (scopeExpired)

---

## Scheduler — Prune & Cleanup

#### Q-S4-01 — `queue:prune-failed` — cơ chế và rủi ro vận hành?
**Operation:** S4
**Trả lời ngắn:** `queue:prune-failed` (daily) là Laravel built-in, xoá bản ghi `failed_jobs` cũ hơn 24h. Không custom business logic. Không có `withoutOverlapping()`. Rủi ro: nếu không chạy, bảng `failed_jobs` sẽ phình vô hạn.
**Luồng code:** `routes/console.php:10` → Laravel `QueuePruneCommand` → DELETE FROM failed_jobs WHERE failed_at < now()-24h.
**Logic cốt lõi:** Xoá các job thất bại cũ — các job này đã được xem xét (hoặc bỏ qua), không cần giữ lại mãi.
**Bằng chứng:** `routes/console.php` — `Schedule::command('queue:prune-failed')->daily()`
**Câu hỏi xoáy:** Làm sao kiểm tra những job nào đã bị prune? Có nên alert khi job fail count cao không?

*Cập nhật 2026-07-22 — Batch 3: tất cả 122 operations đã có Question ID mapping.*

*Cập nhật 2026-07-22 — bổ sung 15 câu hỏi mới cho Address, Catalog, Wishlist, Review, Personalization, RBAC, AI RAG, AI SEO, 3D Model, Scheduler.*

---

## Auth — Me, Profile, Logout

#### Q-A7-01 — GET /auth/me trả về những gì và ai gọi nó?
**Operation:** A7
**Trả lời ngắn:** Trả về user info (id, name, email, email_verified_at, status, roles với permissions). FE gọi khi page load để hydrate authStore, hoặc sau login/register. Sanctum middleware xác thực token.
**Luồng code:** FE `useAuthStore` init -> `GET /auth/me` -> Sanctum auth -> `LoginController::me` -> `UserResource` với `roles.permissions`.
**Logic cốt lõi:** Token revoked -> 401 -> FE clear auth + redirect. Account locked -> vẫn trả data (lock chỉ chặn login mới).
**Bằng chứng:** `LoginController.php:44-49`, `UserResource.php`, `User.php:44-65`
**Câu hỏi xoáy:** Vì sao account locked vẫn trả data qua /auth/me?

## Order — List & Detail

#### Q-O1-01 — Danh sách đơn hàng được scope như thế nào?
**Operation:** O1
**Trả lời ngắn:** `OrderService::list($user)` -> `$user->orders()->with('items')->latest()->paginate(10)`. Owner scope tự động qua Eloquent relationship `$user->orders()`.
**Luồng code:** `GET /orders` -> `OrderController::index` -> `OrderService::list` -> query `$user->orders()`.
**Logic cốt lõi:** Không cần explicit ownership check vì relationship đã scope. Paginate 10/trang, newest first.
**Bằng chứng:** `OrderService.php:261-267`, `OrderController.php:27-38`
**Câu hỏi xoáy:** Nếu user có 0 đơn hàng, response là gì?

#### Q-O3-01 — Order detail đọc từ đâu và bảo vệ ownership thế nào?
**Operation:** O3
**Trả lời ngắn:** Đọc `Order::with(['items','shippingAddress'])`, sau đó explicit check `abort_unless($user->id === $order->user_id, 403)`. Items đọc từ `variant_snapshot` (JSONB bất biến), không join lại variant.
**Luồng code:** `GET /orders/{id}` -> `OrderController::show` -> `OrderService::show` -> findOrFail + ownership abort_unless.
**Logic cốt lõi:** Snapshot đảm bảo đơn cũ không sai khi shop đổi giá/xoá variant.
**Bằng chứng:** `OrderService.php:272-280`, `OrderController.php:75-80`
**Câu hỏi xoáy:** Vì sao không dùng Policy mà dùng abort_unless inline?

## Cloudinary Sign

#### Q-CL1-01 — Signature Cloudinary được tạo thế nào và secret nằm ở đâu?
**Operation:** CL1
**Trả lời ngắn:** `sha1("key=value&..." + CLOUDINARY_API_SECRET)`. Params được sắp xếp alphabetically qua `ksort`. API_SECRET chỉ có ở server. Client nhận signature để POST trực tiếp Cloudinary.
**Luồng code:** `POST /media/sign {timestamp, folder?}` -> `PaymentWebhookController::signMedia` -> ksort params -> sha1.
**Logic cốt lõi:** Timestamp cũ -> Cloudinary từ chối (expiry). Không cần auth token cho chính Cloudinary upload (dùng unsigned preset).
**Bằng chứng:** `PaymentWebhookController.php:27-55`
**Câu hỏi xoáy:** Điều gì ngăn client tự tạo signature nếu biết timestamp?

## Health Check

#### Q-AD2-01 — Health check chứng minh được những gì và không chứng minh được gì?
**Operation:** AD2
**Trả lời ngắn:** Chứng minh: DB kết nối được, Redis cache hoạt động. KHÔNG chứng minh: queue worker đang chạy, scheduler đang hoạt động, outbox đang được xử lý, email gửi được.
**Luồng code:** `GET /admin/health/deep` -> `HealthController::deep` -> ping DB/Redis.
**Logic cốt lõi:** Mỗi check độc lập. Một check fail không ảnh hưởng check khác (tùy implementation). Response có thể leak internal details.
**Bằng chứng:** `HealthController.php`
**Câu hỏi xoáy:** Làm sao biết scheduler đang chạy nếu health check không kiểm?

## Generic Upload

#### Q-AG1-01 — Generic upload route không có permission middleware — authorization ở đâu?
**Operation:** AG1
**Trả lời ngắn:** Authorization trong `UploadAssetRequest` FormRequest. Kiểm user có `manage_products` HOẶC `manage_categories`. Route không có `check.permission` middleware mà ủy quyền cho Request.
**Luồng code:** `POST /admin/uploads` -> `UploadAssetRequest::authorize` -> `UploadController::store` -> kind-driven (Cloudinary/R2).
**Logic cốt lõi:** File validation (MIME, size) ở server-side. Model files lên R2, image/video lên Cloudinary.
**Bằng chứng:** `UploadController.php`, `UploadAssetRequest.php`
**Câu hỏi xoáy:** Vì sao dùng FormRequest authorize thay vì middleware?

## Review Moderation List

#### Q-ARM1-01 — List pending reviews — query và permission thế nào?
**Operation:** ARM1
**Trả lời ngắn:** `ReviewService::listPending()` -> `Review::where('status', ReviewStatus::Pending)->with(['user','product'])->orderBy('created_at')->cursorPaginate(20)`. Permission: `moderate_reviews`.
**Luồng code:** `GET /admin/reviews` -> `ReviewModerationController::index` -> `ReviewService::listPending`.
**Logic cốt lõi:** Cursor pagination. Load user (người viết) + product (sản phẩm được đánh giá). Chỉ review pending.
**Bằng chứng:** `ReviewService.php:103-111`
**Câu hỏi xoáy:** Vì sao dùng cursor pagination cho moderation list?

---

## Customer Session Ops

#### Q-A8-01 — Profile update cần current_password — vì sao?
**Operation:** A8
**Trả lời ngắn:** Chống session hijacking. Nếu token bị đánh cắp, attacker không thể đổi password nếu không biết current_password. Validate qua `current_password` rule trong FormRequest.
**Bằng chứng:** `AuthService.php:94-107`
**Câu hỏi xoáy:** Nếu user quên current_password thì sao?

#### Q-A9-01 — Logout chỉ huỷ token hiện tại — vì sao không huỷ tất cả?
**Operation:** A9
**Trả lời ngắn:** `AuthService::logout` gọi `$user->currentAccessToken()->delete()`. Các thiết bị khác vẫn đăng nhập. Chỉ reset password mới huỷ toàn bộ token. UX: logout 1 thiết bị không nên ảnh hưởng thiết bị khác.
**Bằng chứng:** `AuthService.php:82-85`
**Câu hỏi xoáy:** Làm sao logout tất cả thiết bị?

## Cart Ops

#### Q-C1-01 — GET /cart trả về những gì?
**Operation:** C1
**Trả lời ngắn:** `CartService::show` load cart với items.variant.product.media. Trả về CartResource với danh sách items (variant_id, quantity, unit_price_snapshot, room_scene_id). 1 user luôn có 1 cart (firstOrCreate).
**Bằng chứng:** `CartService.php:26-31`, `CartController.php:25-30`
**Câu hỏi xoáy:** Cart được tạo khi nào?

#### Q-C3-01 — Update cart quantity — ownership scope thế nào?
**Operation:** C3
**Trả lời ngắn:** `CartItem::whereHas('cart', fn($q) => $q->where('user_id', $user->id))->findOrFail($cartItemId)`. Scope qua cart của user -> không sửa được item của người khác.
**Bằng chứng:** `CartService.php:72-92`
**Câu hỏi xoáy:** Nếu update quantity vượt available_stock thì sao?

#### Q-C4-01 — Remove cart item — có ảnh hưởng stock không?
**Operation:** C4
**Trả lời ngắn:** Không. `CartService::removeItem` chỉ delete cart_items row. Không gọi ReleaseInventory. Cart không giữ chỗ inventory.
**Bằng chứng:** `CartService.php:94-104`
**Câu hỏi xoáy:** Vì sao không cần release inventory khi remove cart?

#### Q-C5-01 — Apply voucher preview có consume usage không?
**Operation:** C5
**Trả lời ngắn:** Không. `ApplyVoucher::execute` chỉ validate (side-effect-free). `ConsumeVoucher` mới atomic consume trong order transaction. Nếu preview mà consume -> mỗi lần xem cart là mất 1 lượt.
**Bằng chứng:** `ApplyVoucher.php:12-55`, `ConsumeVoucher.php`
**Câu hỏi xoáy:** Điều gì xảy ra nếu voucher hết lượt giữa preview và checkout?

## Wishlist Ops

#### Q-W1-01 — GET /wishlist trả về gì và wishlist tạo khi nào?
**Operation:** W1
**Trả lời ngắn:** `Wishlist::firstOrCreate(['user_id' => $user->id])` -> load items.variant.product.media. 1 user = 1 wishlist (tự tạo nếu chưa có).
**Bằng chứng:** `WishlistService.php:16-21`
**Câu hỏi xoáy:** Wishlist item key là gì?

#### Q-W3-01 — Wishlist remove — ownership check ở đâu?
**Operation:** W3
**Trả lời ngắn:** `WishlistItem::whereHas('wishlist', fn($q) => $q->where('user_id', $user->id))->findOrFail($itemId)->delete()`. Scope qua wishlist của user.
**Bằng chứng:** `WishlistService.php:56-66`
**Câu hỏi xoáy:** Sau khi remove, variant có bị ảnh hưởng gì không?

#### Q-W4-01 — Update notify_on_restock — ảnh hưởng gì?
**Operation:** W4
**Trả lời ngắn:** Chỉ update flag `notify_on_restock` (boolean). Khi variant chuyển available <=0 -> >0 qua Eloquent save, observer dispatch VariantRestocked -> listener gửi mail cho user có flag=true.
**Bằng chứng:** `WishlistService.php:68-81`, `ProductVariantObserver.php`
**Câu hỏi xoáy:** Nếu variant được restock qua DB::update thô (ko qua Eloquent), mail có gửi không?

#### Q-W5-01 — Move to cart — transaction bảo vệ gì?
**Operation:** W5
**Trả lời ngắn:** `DB::transaction` -> `CartService::addItem` (validate stock) -> `$item->delete()`. Nếu addItem fail (hết hàng) -> rollback -> wishlist item không bị mất.
**Bằng chứng:** `WishlistService.php:83-97`
**Câu hỏi xoáy:** Nếu cart đã có variant đó, move-to-cart sẽ merge hay tạo row mới?

## Review Comment

#### Q-R2-01 — Comment có yêu cầu verified purchase không?
**Operation:** R2
**Trả lời ngắn:** Không. `ReviewCommentService::store` chỉ cần auth+verified. Không kiểm verified purchase. Người dùng có thể comment dưới review của người khác. Comment 1 cấp (không nested).
**Bằng chứng:** `ReviewCommentService.php`
**Câu hỏi xoáy:** Làm sao chặn spam comment?

## Room Planner Quick Ops

#### Q-RP1-01 — List room scenes — pagination và eager load gì?
**Operation:** RP1
**Trả lời ngắn:** `$user->roomScenes()->with('items.variant.product.media')->latest()->paginate(10)`. Owner scope tự động.
**Bằng chứng:** `RoomSceneService.php:44-50`
**Câu hỏi xoáy:** Scene không có items thì response thế nào?

#### Q-RP3-01 — Show scene — ai được xem?
**Operation:** RP3
**Trả lời ngắn:** Owner luôn xem được. Người khác chỉ xem nếu `is_public=true` -> `ForbiddenException` (403) nếu private. Dùng `findForUser`.
**Bằng chứng:** `RoomSceneService.php:85-94`
**Câu hỏi xoáy:** Admin có bypass ownership check không?

#### Q-RP5-01 — Delete scene — cleanup preview thế nào?
**Operation:** RP5
**Trả lời ngắn:** `RoomSceneService::delete`: nếu có `preview_public_id` -> `MediaService::destroyRaw` (best-effort, try/catch) -> `$scene->delete()` (cascade items). Preview cleanup fail không block delete.
**Bằng chứng:** `RoomSceneService.php:151-157`
**Câu hỏi xoáy:** Nếu Cloudinary fail khi destroy preview thì sao?

#### Q-RP9-01 — Add scene to cart — best-effort nghĩa là gì?
**Operation:** RP9
**Trả lời ngắn:** `addSceneToCart` duyệt từng item, gọi `CartService::addItem(variant_id, 1, sceneId)`. Nếu `InsufficientStockException` -> ghi vào `skipped[]`, tiếp tục item khác. Không clear cart cũ. Response: `{cart, skipped[]}`.
**Bằng chứng:** `RoomSceneService.php:217-237`
**Câu hỏi xoáy:** Vì sao không dùng atomic transaction như convertToOrder?

#### Q-RP10-01 — Upload preview — old preview bị xoá thế nào?
**Operation:** RP10
**Trả lời ngắn:** `attachPreview`: upload ảnh mới qua Cloudinary -> nếu có `preview_public_id` cũ -> `destroyRaw` (best-effort) -> update `preview_url`, `preview_public_id`. Preview fail không block save.
**Bằng chứng:** `RoomSceneService.php:133-145`
**Câu hỏi xoáy:** Nếu upload preview fail, scene có save được không?

---

## Payment Session, Cleanup, Address, Catalog

#### Q-P1-01 — Payment session — lock order row để làm gì?
**Operation:** P1
**Trả lời ngắn:** `PaymentService::createSession` lock order row (`lockForUpdate`) trước khi kiểm status=PendingPayment và kiểm cached URL. Chặn race: 2 request tạo session đồng thời chỉ 1 request tạo link, request sau nhận cached URL.
**Bằng chứng:** `PaymentService.php:37-81`
**Câu hỏi xoáy:** Nếu PayOS timeout, session có được retry không?

#### Q-S5-01 — Model cleanup — cơ chế và orphan risk?
**Operation:** S5
**Trả lời ngắn:** `models:cleanup-staging --hours=3` (hourly) -> xoá staging tokens expired > 3h. R2 objects được xoá best-effort. Rủi ro: crash giữa R2 PUT và DB commit -> orphan object.
**Bằng chứng:** `CleanupStagedModelsCommand.php`, `routes/console.php:11`
**Câu hỏi xoáy:** Làm sao phát hiện orphan R2 objects?

#### Q-D1-01 — Address list — sắp xếp thế nào?
**Operation:** D1
**Trả lời ngắn:** `AddressService::list` -> `$user->addresses()->orderByDesc('is_default')->get()`. Default address luôn đầu tiên.
**Bằng chứng:** `AddressService.php:15-18`
**Câu hỏi xoáy:** Nếu user không có address nào thì response là gì?

#### Q-D3-01 — Address update — ownership check ở đâu?
**Operation:** D3
**Trả lời ngắn:** Route model binding dùng scope `$user->addresses()` -> tự động 404 nếu không thuộc user. Không cần explicit ownership check.
**Bằng chứng:** `AddressService.php:34-41`
**Câu hỏi xoáy:** Có thể update is_default qua endpoint này không?

#### Q-L5-01 — Category detail — trả về những gì?
**Operation:** L5
**Trả lời ngắn:** `CategoryService::findBySlug` -> `Category::where('slug', $slug)->with(['asset', 'children.asset'])->firstOrFail()`. 404 nếu không tồn tại.
**Bằng chứng:** `CategoryService.php:43-50`
**Câu hỏi xoáy:** Category không active có bị ẩn không?

#### Q-L6-01 — Product reviews — filter gì?
**Operation:** L6
**Trả lời ngắn:** `ReviewService::listForProduct` -> `Review::where('product_id', $id)->approved()->with(['user','comments.user'])->orderByDesc('created_at')->cursorPaginate(20)`. Chỉ review status=approved.
**Bằng chứng:** `ReviewService.php:22-31`
**Câu hỏi xoáy:** Nếu product không có review nào, response là gì?

#### Q-RP6-01 — Scene review — kiểm tra gì?
**Operation:** RP6
**Trả lời ngắn:** Kiểm `available_stock` cho từng variant trong scene items. Trả về danh sách purchasable/unavailable. Read-only.
**Bằng chứng:** `RoomSceneController::review`
**Câu hỏi xoáy:** Kết quả có thể stale ngay sau response không?

#### Q-RP11-01 — Shared scene — auth requirement?
**Operation:** RP11
**Trả lời ngắn:** `GET /room-scenes/share/{token}` - public, không cần auth. `findByToken` -> `where('share_token', $token)->where('is_public', true)->firstOrFail()`. 404 nếu token sai hoặc scene không public.
**Bằng chứng:** `RoomSceneService.php:99-105`
**Câu hỏi xoáy:** Token có expire không?

## Room Drafts

#### Q-RD1-01 — Guest draft — lưu thế nào khi chưa login?
**Operation:** RD1
**Trả lời ngắn:** `POST /room-drafts` (public, throttle:30,1). Lưu với draft_token (client-side identifier), không cần user_id. 30-day expiry.
**Bằng chứng:** `RoomDraftController::store`
**Câu hỏi xoáy:** Nếu xoá cookie, draft có mất không?

#### Q-RD2-01 — Get guest draft — lookup bằng gì?
**Operation:** RD2
**Trả lời ngắn:** `GET /room-drafts/current` (public, throttle:60,1). Lookup bằng draft_token từ header/cookie.
**Bằng chứng:** `RoomDraftController::show`
**Câu hỏi xoáy:** Nếu draft hết hạn, response là gì?

#### Q-RD3-01 — Update guest draft — validation gì?
**Operation:** RD3
**Trả lời ngắn:** `PUT /room-drafts/current` (public, throttle:30,1). Update room_drafts row. Không validate variant existence (client-side only).
**Bằng chứng:** `RoomDraftController::update`
**Câu hỏi xoáy:** Có validate dimension phòng không?

#### Q-RD4-01 — Claim draft — cơ chế one-shot?
**Operation:** RD4
**Trả lời ngắn:** `POST /room-drafts/claim` (auth+verified). Gán `user_id = auth()->id()` cho draft hiện tại. One-shot: sau khi claim, draft thuộc về user và không claim lại được.
**Bằng chứng:** `RoomDraftController::claim`
**Câu hỏi xoáy:** Nếu 2 user cùng claim 1 draft thì sao?

## Admin Product Quick Ops

#### Q-AP1-01 — Admin product list — khác gì public list?
**Operation:** AP1
**Trả lời ngắn:** `Product::with(['category','variants'])->latest()->paginate(20)`. Offset pagination (khác cursor của storefront). Admin thấy cả product archived.
**Bằng chứng:** `Admin/ProductController.php:22-36`
**Câu hỏi xoáy:** Có filter gì cho admin list không?

#### Q-AP3-01 — Admin product show — load những gì?
**Operation:** AP3
**Trả lời ngắn:** `AdminProductController::show` -> implicit binding -> load category, variants, media, seoDraft. Dùng cho admin edit page (deep-link/refresh).
**Bằng chứng:** `Admin/ProductController.php:45-50`
**Câu hỏi xoáy:** Nếu product không có seoDraft, response khác gì?

#### Q-AP5-01 — Archive product — soft hay hard delete?
**Operation:** AP5
**Trả lời ngắn:** `ProductService::delete` -> `$product->delete()` (soft delete nếu model dùng SoftDeletes). Không xoá Cloudinary media. Response 204.
**Bằng chứng:** `ProductService.php:190-196`
**Câu hỏi xoáy:** Product archived có còn hiện trong admin list không?

## Admin Media Quick Ops

#### Q-AM2-01 — Attach media — transaction bọc gì?
**Operation:** AM2
**Trả lời ngắn:** `MediaService::attachToProduct` trong `DB::transaction`: tìm max sort_order -> tạo batch ProductMedia rows (product_id, media_asset_id, variant_id, sort_order nối tiếp).
**Bằng chứng:** `MediaService.php:227-240`
**Câu hỏi xoáy:** Nếu attach asset không tồn tại thì sao?

#### Q-AM3-01 — Reorder media — validate gì?
**Operation:** AM3
**Trả lời ngắn:** `MediaService::reorder`: pluck tất cả product.media.id -> `array_diff` với ids gửi lên -> nếu có ID lạ -> 422. Transaction: update sort_order từng row.
**Bằng chứng:** `MediaService.php:161-185`
**Câu hỏi xoáy:** Nếu gửi thiếu ID, những ID đó có bị xoá không?

#### Q-AM4-01 — Update media tag — variant_id validate thế nào?
**Operation:** AM4
**Trả lời ngắn:** Ownership check `$media->product_id === $product->id` (403 nếu không khớp). Validate `variant_id` nullable, phải `exists:product_variants,id` WHERE `product_id = $product->id`.
**Bằng chứng:** `ProductMediaController.php:132-161`
**Câu hỏi xoáy:** Có thể gán media cho variant của product khác không?

#### Q-ML2-01 — Library upload — khác gì product media upload?
**Operation:** ML2
**Trả lời ngắn:** `MediaService::uploadToLibrary` tạo MediaAsset row KHÔNG kèm attachment. Asset có thể dùng lại nhiều lần qua attach. Product media upload (AM1) tạo cả asset + attachment.
**Bằng chứng:** `MediaService.php:196-222`
**Câu hỏi xoáy:** Library upload có tự động attach vào đâu không?

#### Q-ML3-01 — Update alt_text — validate gì?
**Operation:** ML3
**Trả lời ngắn:** `MediaLibraryController::update` -> validate `alt_text` (present, nullable, string, max:255) -> `$asset->update(['alt_text' => $data['alt_text']])`.
**Bằng chứng:** `MediaLibraryController.php:76-81`
**Câu hỏi xoáy:** alt_text có dùng cho SEO không?

## Admin Category Quick Ops

#### Q-AC1-01 — Admin category list — khác gì public?
**Operation:** AC1
**Trả lời ngắn:** Cùng `CategoryService::allWithChildren` -> `Category::root()->with(['asset','children.asset'])`. Public và admin dùng chung service. Admin có thêm permission check.
**Bằng chứng:** `CategoryService.php:29-36`
**Câu hỏi xoáy:** Admin có thấy category không active không?

#### Q-AC2-01 — Create category — max 2 cấp enforce thế nào?
**Operation:** AC2
**Trả lời ngắn:** `CategoryService::create`: nếu `parent_id` set -> kiểm `parent->parent_id === null` (cha phải root). Không có DB constraint.
**Bằng chứng:** `CategoryService.php:55-69`
**Câu hỏi xoáy:** Nếu insert trực tiếp DB bỏ qua code thì sao?

#### Q-AC3-01 — Update category — self-parent check?
**Operation:** AC3
**Trả lời ngắn:** `CategoryService::update`: chặn `parent_id === id` (không thể là cha của chính mình). Chặn chuyển category có children thành con. Cleanup Cloudinary old image.
**Bằng chứng:** `CategoryService.php:76-117`
**Câu hỏi xoáy:** Nếu đổi parent, children có bị ảnh hưởng không?

#### Q-AC4-01 — Delete category — chặn khi nào?
**Operation:** AC4
**Trả lời ngắn:** Chặn nếu `children()->exists()` hoặc `products()->where('status','active')->count() > 0`. Response 409 với message cụ thể.
**Bằng chứng:** `CategoryService.php:124-151`
**Câu hỏi xoáy:** Category có products archived có xoá được không?

## Admin Order Quick Ops

#### Q-AO1-01 — Admin order list — filter gì?
**Operation:** AO1
**Trả lời ngắn:** `GET /admin/orders` -> AdminOrderController::index -> query orders với optional status filter, offset pagination.
**Bằng chứng:** `Admin/OrderController.php` (index method)
**Câu hỏi xoáy:** Có phân biệt được đơn COD và PayOS không?

#### Q-AO2-01 — Admin order detail — thấy những gì?
**Operation:** AO2
**Trả lời ngắn:** `GET /admin/orders/{id}` -> load order với items, payments, shippingAddress. Admin thấy tất cả orders (không giới hạn ownership).
**Bằng chứng:** `Admin/OrderController.php` (show method)
**Câu hỏi xoáy:** Admin có thấy payment history đầy đủ không?

#### Q-AO3-01 — Order transition — state machine validate thế nào?
**Operation:** AO3
**Trả lời ngắn:** `OrderService::transition` -> check `$allowedTransitions[$currentStatus]` chứa `$newStatus`. Hợp lệ: PendingPayment->Cancelled, Paid->Processing|Cancelled, Processing->Shipped|Cancelled, Shipped->Delivered. Cancelled -> reverseOrderHolds + AuditLog.
**Bằng chứng:** `OrderService.php:287-328`
**Câu hỏi xoáy:** Có transition nào tự động refund không?

## Admin Voucher Quick Ops

#### Q-AVOC1-01 — Voucher list — pagination thế nào?
**Operation:** AVOC1
**Trả lời ngắn:** `AdminVoucherController::index` -> `VoucherService::index($perPage)` -> paginate. Default 20/trang.
**Bằng chứng:** `Admin/VoucherController.php:22-28`
**Câu hỏi xoáy:** Có filter voucher theo status không?

#### Q-AVOC2-01 — Create voucher — validate gì?
**Operation:** AVOC2
**Trả lời ngắn:** `StoreVoucherRequest`: code unique, type in [percentage, fixed], value > 0, max_usage_per_user >= 1, date range valid.
**Bằng chứng:** `Admin/VoucherController.php:30-35`
**Câu hỏi xoáy:** Có thể tạo voucher với max_usage_total = null không?

#### Q-AVOC3-01 — Show voucher — response gì?
**Operation:** AVOC3
**Trả lời ngắn:** `Voucher::findOrFail($id)` -> `VoucherResource`. Trả về tất cả field của voucher.
**Bằng chứng:** `Admin/VoucherController.php:37-42`
**Câu hỏi xoáy:** Có expose current_usage không?

#### Q-AVOC4-01 — Update voucher — field nào được sửa?
**Operation:** AVOC4
**Trả lời ngắn:** `UpdateVoucherRequest` -> `VoucherService::update`. Sửa được type, value, max_discount, min_order_total, max_usage_total, max_usage_per_user, starts_at, ends_at, status. Code không đổi.
**Bằng chứng:** `Admin/VoucherController.php:44-49`
**Câu hỏi xoáy:** Nếu đổi value của voucher đang có người dùng thì sao?

#### Q-AVOC5-01 — Delete voucher — ảnh hưởng orders cũ không?
**Operation:** AVOC5
**Trả lời ngắn:** `VoucherService::destroy` -> `$voucher->delete()`. FK orders.voucher_id là nullable + SET NULL -> orders cũ không bị ảnh hưởng.
**Bằng chứng:** `Admin/VoucherController.php:51-56`
**Câu hỏi xoáy:** Voucher đã có usages có xoá được không?

## Admin User & Role Quick Ops

#### Q-AU1-01 — User list — filter type/role thế nào?
**Operation:** AU1
**Trả lời ngắn:** `UserService::list(search?, type?, role?)`. type=staff -> whereHas roles != customer. type=customer -> whereDoesntHave roles != customer. role=<name> -> whereHas roles name=<name>. Paginate 20.
**Bằng chứng:** `UserService.php:25-43`
**Câu hỏi xoáy:** Admin có tự thấy mình trong list không?

#### Q-AU2-01 — Assign roles — guard last super_admin thế nào?
**Operation:** AU2
**Trả lời ngắn:** `UserService::assignRoles` -> `guardLastSuperAdmin`: nếu target là super_admin và role_ids mới không chứa super_admin -> kiểm còn super_admin khác không -> nếu không -> ForbiddenException.
**Bằng chứng:** `UserService.php:45-68, 147-164`
**Câu hỏi xoáy:** Nếu gỡ role cuối cùng của user thì user có role gì?

#### Q-AR1-01 — Role list — locked flag tính thế nào?
**Operation:** AR1
**Trả lời ngắn:** `RoleController::index` -> `Role::withCount('users')->with('permissions')`. `locked` flag được tính trong `RoleResource`: `in_array($this->name, ['super_admin','customer'])`.
**Bằng chứng:** RoleController::index, RoleResource
**Câu hỏi xoáy:** locked flag có phải là DB column không?

#### Q-AR2-01 — Role create — name tự sinh thế nào?
**Operation:** AR2
**Trả lời ngắn:** `StoreRoleRequest::prepareForValidation` -> `name = Str::slug($display_name, '_')`. Validate unique. `RoleService::create` trong transaction: Role::create + permissions sync + AuditLog.
**Bằng chứng:** `RoleService.php:18-29`
**Câu hỏi xoáy:** Nếu display_name đổi, name có đổi theo không?

#### Q-AR3-01 — Role update — name có đổi được không?
**Operation:** AR3
**Trả lời ngắn:** Không. `UpdateRoleRequest` chỉ cho update `display_name` + `permissions`. `name` bất biến sau khi tạo. Đây là cố ý vì code phụ thuộc name để check locked/super_admin bypass.
**Bằng chứng:** `RoleService.php:32-48`
**Câu hỏi xoáy:** Nếu cần đổi name thì phải làm gì?

#### Q-AR4-01 — Role delete — chặn system role thế nào?
**Operation:** AR4
**Trả lời ngắn:** `assertMutable` -> chặn `super_admin`, `customer` (403). Sau đó kiểm `users()->count() > 0` -> `RoleInUseException` (409). Chỉ xoá khi không có user nào giữ role.
**Bằng chứng:** `RoleService.php:50-63`
**Câu hỏi xoáy:** Nếu xoá role đang dùng bằng SQL trực tiếp thì sao?

#### Q-AR5-01 — Permission catalogue — dùng để làm gì?
**Operation:** AR5
**Trả lời ngắn:** `Permission::orderBy('slug')->get()` -> `PermissionResource {slug, display_name}`. Read-only catalogue cho FE checkbox matrix khi tạo/sửa role.
**Bằng chứng:** `PermissionController::index`
**Câu hỏi xoáy:** Permission catalogue có thay đổi được qua API không?

## Admin Review, SEO, Dashboard Quick Ops

#### Q-ARM3-01 — Reject review — có notify user không?
**Operation:** ARM3
**Trả lời ngắn:** `ReviewService::reject` -> `$review->update(['status' => ReviewStatus::Rejected])`. Không gửi notification. Không trigger Outbox (chỉ approved mới vào RAG index).
**Bằng chứng:** `ReviewService.php:141-154`
**Câu hỏi xoáy:** Có nên thông báo lý do từ chối không?

#### Q-ASEO3-01 — SEO drafts list — query thế nào?
**Operation:** ASEO3
**Trả lời ngắn:** `ProductSeoDraft::where('status', $status)->with('product')->latest('generated_at')->paginate(20)`. Map kết quả qua để thêm product_name + thumbnail.
**Bằng chứng:** `BulkSeoController.php:57-82`
**Câu hỏi xoáy:** Có filter được theo batch_id không?

#### Q-ASEO4-01 — Batch progress — poll cơ chế gì?
**Operation:** ASEO4
**Trả lời ngắn:** `Bus::findBatch($batchId)` -> trả `{total, pending, processed, failed, finished}`. FE poll mỗi 3s. Batch hoàn thành khi `finished = true`.
**Bằng chứng:** `BulkSeoController.php:150-165`
**Câu hỏi xoáy:** Batch có TTL không? Batch cũ có bị xoá không?

#### Q-ASEO5-01 — Update draft — chỉ được sửa khi nào?
**Operation:** ASEO5
**Trả lời ngắn:** `updateDraft` chỉ cho phép nếu draft tồn tại và `status === 'pending'`. Nếu không -> 404. Sau update -> recalculate `pending_draft_score`.
**Bằng chứng:** `BulkSeoController.php:85-110`
**Câu hỏi xoáy:** Có thể sửa draft đã applied không?

#### Q-ASEO7-01 — Dismiss draft — có xoá draft không?
**Operation:** ASEO7
**Trả lời ngắn:** Không xoá. `dismiss()` chỉ update `status = 'dismissed'`. Draft vẫn tồn tại trong DB. Có thể query lại nếu cần.
**Bằng chứng:** `BulkSeoController.php:137-147`
**Câu hỏi xoáy:** Có thể apply lại draft đã dismissed không?

#### Q-AD1-01 — Dashboard — revenue tính từ đâu?
**Operation:** AD1
**Trả lời ngắn:** `DashboardController::index` -> SUM total của orders có status IN (Paid, Processing, Shipped, Delivered). Đơn pending_payment và cancelled không tính vào revenue.
**Bằng chứng:** `DashboardController.php:27-55`
**Câu hỏi xoáy:** Revenue có tính cả đơn COD chưa giao không?

## Observer Quick Ops

#### Q-OB2-01 — Restock notify — vì sao chỉ trigger với Eloquent save?
**Operation:** OB2
**Trả lời ngắn:** `ProductVariantObserver::updated` check `wasChanged('stock_quantity')`. `wasChanged` chỉ hoạt động với Eloquent `save()`. Các Action inventory (Reserve/Commit/Release/Restock) dùng `DB::update` thô -> không trigger observer -> không spam mail khi reserved dao động.
**Bằng chứng:** `ProductVariantObserver.php:9-18`
**Câu hỏi xoáy:** Nếu admin cập nhật stock qua API, observer có trigger không?

#### Q-OB3-01 — Product Outbox — trigger khi nào?
**Operation:** OB3
**Trả lời ngắn:** `ProductObserver::created` (luôn). `::updated` khi `wasChanged(['name', 'description', 'attributes'])`. Thay đổi status, min_price, meta_title không trigger.
**Bằng chứng:** `ProductObserver.php`
**Câu hỏi xoáy:** Nếu update product qua DB::update thô, Outbox có trigger không?

#### Q-OB4-01 — Review Outbox — vì sao chỉ khi approved?
**Operation:** OB4
**Trả lời ngắn:** `ReviewObserver::updated` -> check `$review->wasChanged('status')` && `$review->status === Approved`. Review pending/rejected không vào RAG index -> tránh nội dung chưa duyệt thành nguồn chatbot.
**Bằng chứng:** `ReviewObserver.php`
**Câu hỏi xoáy:** Nếu review chuyển từ approved sang rejected thì sao?

---

## ASEO6 — Apply Draft

#### Q-ASEO6-01 — Apply SEO draft — gap workflow?
**Operation:** ASEO6
**Trả lời ngắn:** `apply()` chỉ kiểm `status !== 'applied'`, không kiểm `status === 'pending'`. Nếu draft ở status failed/dismissed nhưng record tồn tại, direct API caller có thể apply. UI chỉ hiện nút Apply cho pending.
**Luồng code:** `BulkSeoController::apply` — `if (! $draft || $draft->status === 'applied') { abort(404); }` → copy non-empty fields → save product + draft.
**Bằng chứng:** `BulkSeoController.php:116-134`
**Câu hỏi xoáy:** Sửa thế nào để chặn gap này?
---

---

## Câu hỏi bổ sung xuyên domain

Các câu hỏi trong section này là tài liệu học bổ sung. Chúng giải thích các cơ chế xuyên suốt hệ thống nhưng **không** dùng để thỏa mãn coverage của một operation riêng lẻ.

#### Q-XDOMAIN-VERIFY — Làm sao chặn người dùng chưa verify email mua hàng?
**Coverage role:** Supplemental — giải thích middleware `verified` áp dụng cho tất cả route customer.
**Domains liên quan:** Auth, Cart, Order, Wishlist, Review, Personalization, AI Chat, Room Planner.
**Trả lời ngắn:** Middleware `verified` (alias `EnsureEmailVerified`) kiểm `email_verified_at !== null` → null thì 403.
**Bằng chứng:** `bootstrap/app.php` alias `verified` → `EnsureEmailVerified`; `routes/api.php:75`.
**Câu hỏi xoáy:** Vì sao resend verification không nằm sau `verified` middleware?

#### Q-XDOMAIN-RBAC — RBAC 3 lớp là gì?
**Coverage role:** Supplemental — giải thích kiến trúc phân quyền 3 lớp.
**Domains liên quan:** Tất cả admin operations, Audit, User management.
**Trả lời ngắn:** 1. Middleware `check.permission:<slug>`. 2. Policy/ownership. 3. Business rule. Super-admin bypass qua `Gate::before`.
**Bằng chứng:** `CheckPermission.php`, `AppServiceProvider.php`, `User.php:44-65`.
**Câu hỏi xoáy:** Policy và business rule — cái nào chạy trước?

#### Q-XDOMAIN-GATE — Gate::before bypass những gì?
**Coverage role:** Supplemental — giải thích cơ chế bypass của super_admin.
**Domains liên quan:** Tất cả admin operations.
**Trả lời ngắn:** `Gate::before(fn($user) => $user->hasRole('super_admin') ? true : null)`. Bypass mọi Gate check. KHÔNG bypass business rule như `isStaff()` trong `OrderService::create`.
**Bằng chứng:** `AppServiceProvider.php` — `Gate::before`.
**Câu hỏi xoáy:** Super_admin có mua hàng được không? (Không.)
