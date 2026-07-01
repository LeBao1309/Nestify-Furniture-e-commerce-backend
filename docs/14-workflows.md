# 14 — Workflow các chức năng (tài liệu học & phản biện)

> **Mục đích:** 1 tài liệu duy nhất mô tả **luồng end-to-end** của từng chức năng để
> teammate đọc, hiểu hệ thống, và **phản biện** (trả lời câu hỏi hội đồng).
> **Cách đọc mỗi mục:** *Actor → Entry point → Luồng qua các tầng → Side-effect/Event →
> Lỗi → **Điểm phản biện*** (vì sao thiết kế thế, câu hỏi hay bị hỏi).
> **Last updated:** 2026-07-01 · **See also:** [`03-architecture.md`](03-architecture.md), [`06-api.md`](06-api.md), [`04-database.md`](04-database.md), [`12-payment.md`](12-payment.md), [`11-ai-rag.md`](11-ai-rag.md).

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

## 1. Tài khoản & xác thực

**Actor:** Guest → Customer.

```mermaid
sequenceDiagram
  actor U as Guest
  participant API as Laravel
  participant DB
  U->>API: POST /auth/register (name,email,password)
  API->>DB: tạo User (email_verified_at=null)
  API-->>U: gửi email verify (signed URL 60')
  U->>API: POST /auth/verify-email (signed)
  API->>DB: set email_verified_at
  U->>API: POST /auth/login
  API-->>U: Sanctum token (abilities = permission slugs)
```

- **Đăng ký:** `RegisterController` → `AuthService` tạo user **chưa verify**. Email verify = signed URL, TTL 60 phút.
- **Đăng nhập:** `LoginController` → trả Sanctum personal access token, abilities = các permission slug của user → token scope ≤ user scope.
- **Profile:** `PATCH /auth/profile` (`ProfileController` + `UpdateProfileRequest`) — đổi tên; đổi mật khẩu yêu cầu `current_password`.
- **Lỗi:** sai mật khẩu / chưa verify khi vào route `verified` → 403; rate-limit `auth` (5/phút theo ip+email).

> **Phản biện:** (1) Vì sao `email_verified_at=null` mặc định? Để test/guard verify-email không bị che (bài học A2). (2) Token TTL 30 ngày, lưu **hash** phía server, không lưu plaintext. (3) Đổi mật khẩu bắt `current_password` chống chiếm phiên.

---

## 2. Catalog (duyệt sản phẩm)

**Actor:** Guest+. **Entry:** `GET /products`, `GET /products/{slug}`, `GET /categories`.

- `ProductController@index` → list + filter theo category/attributes (JSONB + GIN index), phân trang.
- Cấu trúc: **Category** (2 cấp) → **Product** → **Variant** (đơn vị bán: SKU, giá, tồn kho, model 3D). `attributes` JSONB ở cả product (style/brand) và variant (color/size) cho **faceted filter**. Biến thể Shopify-style: `products.variant_options` định nghĩa option, `product_variants.attributes` map `{option: label}` (xem `use-cases-and-erd.md`).

> **Phản biện:** Vì sao JSONB + GIN thay vì bảng EAV? Linh hoạt thêm thuộc tính không migrate, GIN index đủ nhanh cho faceted ở quy mô đồ án. Giá hiển thị = `min(price)` các variant active.

> **⚠️ Bẫy test jsonb (Postgres):** cột `jsonb` của Postgres **KHÔNG bảo toàn thứ tự key** trong object — nó chuẩn hoá lại (key ngắn trước, vd `hex` trước `label`). Khi test so sánh dữ liệu đọc lại từ cột jsonb **phải dùng `assertEquals` (`==`, bỏ qua thứ tự key), KHÔNG `assertSame` (`===`)**. SQLite (runbook test local) giữ nguyên thứ tự chèn nên bug **chỉ lộ trên CI/Postgres** → dễ "xanh local, đỏ CI". Thứ tự **phần tử mảng** (list) thì jsonb vẫn giữ.

---

## 3. Giỏ hàng & Voucher

**Actor:** Customer. **Entry:** `POST /cart/items`, `PATCH/DELETE /cart/items/{id}`, `POST /cart/apply-voucher`.

- Thêm variant vào cart → lưu **`unit_price_snapshot`** (giá lúc thêm). Nếu giá variant đổi sau đó → FE hiện badge "Giá thay đổi" (giá thanh toán vẫn là giá hiện tại lúc đặt).
- **Voucher** (`ApplyVoucher` action): 2 loại percentage (có max cap) / fixed; có ngưỡng min order; giới hạn tổng lượt dùng toàn hệ thống + lượt/user.

> **Phản biện:** Vì sao snapshot giá ở cart? Để minh bạch với khách khi giá biến động, nhưng không "khóa" giá (tránh lạm dụng). Chống race khi nhiều người dùng cùng voucher → atomic UPDATE lúc consume (xem §5).

---

## 4. Đặt hàng (Order)

**Actor:** Customer. **Entry:** `POST /orders` → `OrderService::create` (1 transaction).

Luồng:
1. Lấy cart, chặn nếu rỗng (422).
2. Kiểm địa chỉ thuộc về user (`findOrFail` → 404/403).
3. **Reserve tồn kho** từng item (`ReserveInventory`, atomic UPDATE) → thiếu hàng ném `InsufficientStockException`.
4. Tính subtotal từ `unit_price_snapshot`; áp voucher nếu có (`ApplyVoucher`).
5. Tạo `Order` status **PendingPayment**; `ConsumeVoucher` (trong transaction → vượt cap thì rollback cả đơn).
6. **Snapshot** variant + địa chỉ giao hàng vào order (`SnapshotOrderData`) → bất biến.
7. Clear cart.

- **Hủy đơn** (`OrderService::cancel`, chỉ PendingPayment, đúng owner): `reverseOrderHolds` → đơn Paid thì **restock**, đơn pending thì **release reservation**; luôn nhả voucher.

> **Phản biện:** (1) Vì sao snapshot variant + địa chỉ? Bất biến: khách xóa địa chỉ / shop đổi giá sau này không làm sai đơn cũ. (2) Vì sao reserve ngay lúc đặt (chưa trả tiền)? Chống oversell trong 30' chờ thanh toán (xem §13). (3) Toàn bộ trong 1 transaction → lỗi bất kỳ bước nào rollback sạch, không để đơn "nửa vời".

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

- **Tạo phiên:** `PaymentSessionController` → gateway PayOS thật (`Http::post`), throttle 10/phút.
- **Webhook:** `PaymentWebhookController@payos` → **verify HMAC** (sai → 400 `PAYMENT_SIGNATURE_INVALID`) → `PaymentService::handleCallback` trong transaction:
  - **Success:** cập nhật `Payment` + Order → **Paid** (chỉ khi đang PendingPayment, `$updated>0`), rồi **commit tồn kho** từng item (`CommitInventory`: trừ stock thật, nhả reserved). Dispatch `OrderPaid` **sau commit**.
  - **Failed:** dispatch `PaymentFailed` nếu đơn còn PendingPayment.
- **Idempotency:** unique `gateway_transaction_id` + check `$updated>0` → callback trùng/đến trễ **không** trừ kho 2 lần.
- `OrderPaid` → `SendOrderPaidNotification` (mail xác nhận); `PaymentFailed` → `SendPaymentFailedNotification` (mail + link retry). 1 đơn **retry thanh toán nhiều lần** được.

> **Phản biện:** (1) Vì sao dispatch event **sau** commit? Tránh gửi mail "đã thanh toán" rồi transaction rollback. (2) Idempotency là điểm chí mạng của webhook — cổng có thể gọi lại nhiều lần. (3) Vì sao tách `reserved` và `commit`? Reserve giữ chỗ lúc đặt; commit trừ kho thật khi đã trả tiền → không double-count.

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

- Thêm được cả khi **hết hàng** (khác cart). Move-to-cart **validate còn hàng** trước.
- **Báo hàng về:** đổi `notify_on_restock=true` → khi `ProductVariantObserver` thấy variant từ available≤0 → available>0 → dispatch **`VariantRestocked`** → `SendRestockNotifications` gửi mail cho mọi user có wishlist item đó bật cờ.

> **Phản biện:** Vì sao dùng Observer + Event thay vì check thủ công? Tách side-effect khỏi luồng cập nhật kho; điều kiện restock tính trên **available** (`stock - reserved`) chứ không chỉ `stock`.

---

## 8. Review & moderation

**Actor:** Customer (đã mua) + Admin. **Entry:** `POST /products/{id}/reviews`, `POST /reviews/{id}/comments`, admin `PATCH /admin/reviews/{id}/approve|reject`.

- **Verified Purchase:** chỉ user có order chứa sản phẩm mới review được (`VerifiedPurchaseCheck`); **1 review/user/sản phẩm** (unique DB).
- Vòng đời: `pending` → `approved`/`rejected`. Review `approved` mới hiện public **và** mới được index cho RAG (xem §10).
- Comment trả lời review **1 cấp** (không nested).
- Khi review submit → `ReviewObserver` ghi `OutboxEvent` (để embed) + event `ReviewSubmitted` → `NotifyAdminNewReview`.

> **Phản biện:** Vì sao chặn review nếu chưa mua? Chống review giả/spam. Vì sao moderation? Lọc nội dung xấu trước khi public + trước khi đưa vào nguồn trả lời của chatbot.

---

## 9. 3D Room Planner (BE xong, FE hoãn)

**Actor:** Customer. **Entry:** `room-scenes` CRUD, `POST /room-scenes/{id}/share`, `POST /room-scenes/{id}/convert-to-order`, public `GET /room-scenes/share/{token}`.

- Tạo phòng (kích thước) + đặt variant với transform (position/rotation/scale).
- **Share:** sinh `share_token`, `is_public=true`; xem công khai qua token; owner revoke = set `is_public=false` (token **không hết hạn mặc định**).
- **Convert → order:** `RoomSceneService::convertToOrder` đưa các variant trong scene thành cart rồi tạo order (biết chính xác variant nào đang preview).

> **Phản biện:** Đây là 1 trong 2 tính năng phân biệt của đồ án. **FE UI đang hoãn** (BE đủ API). Câu hỏi hay gặp: vì sao convert qua cart? Tái dùng nguyên luồng đặt hàng (reserve/snapshot/voucher) thay vì viết lại.

---

## 10. AI Chatbot RAG (tính năng phân biệt #2)

**Hai pipeline tách rời:**

**(a) Index (offline, qua Outbox):**
```
Product/Review thay đổi → Observer ghi outbox_events(pending)
  → Scheduler mỗi phút chạy ProcessOutboxEvents
  → claim batch (FOR UPDATE SKIP LOCKED, ≤50, attempts<3)
  → chunk text (3200 ký tự) → Gemini embedContent (dim 1536)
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
- Gemini lỗi → **hoàn budget** (decrement) để không phạt oan, trả 503.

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

## 11. Khu vực Admin

**Actor:** Admin (mỗi nhóm 1 permission). **Entry:** prefix `/admin/*`.

- **Catalog:** `apiResource products` (CRUD + `show` cho trang edit), `categories` (CRUD, không `show`), `variants`, media upload (`POST /admin/products/{id}/media`).
- **Order:** list + `PATCH /admin/orders/{id}/status` (state machine: Paid→Processing→Shipped→Delivered…).
- **Voucher:** `apiResource vouchers`.
- **Review moderation:** approve/reject (§8).
- **Dashboard:** `GET /admin/dashboard` (perm `view_dashboard`) — đếm đơn theo trạng thái, doanh thu, catalog, khách, review chờ duyệt.
- **Users/roles:** gán role; **Audit log:** `GET /admin/audit-logs`.

> **Phản biện:** Order status là **state machine** (`OrderService::transition` chỉ cho phép chuyển hợp lệ) → chống đổi trạng thái lung tung. Media upload hiện đi **server-side** qua Laravel (endpoint ký Cloudinary direct-upload có sẵn nhưng FE chưa dùng — divergence đã ghi nhận).

---

## 12. RBAC (phân quyền 3 lớp)

Mỗi lớp đều có thể từ chối:
1. **Middleware** `check.permission:<slug>` — có quyền hay không (thô).
2. **Policy/ownership** — sở hữu tài nguyên + đúng trạng thái (mịn).
3. **Action** — luật nghiệp vụ (verified purchase, còn hàng).

- `Gate::before` cho `super_admin` bypass tất cả. Chỉ seed 2 role: `super_admin` (đủ quyền) + `customer`.

> **Phản biện:** Vì sao tự implement RBAC (không `spatie/laravel-permission`)? Phụ thuộc ít, đủ cho scope. *Nợ đã biết:* các Policy class tồn tại nhưng ownership hiện check ad-hoc bằng query-scoping (`$user->roomScenes()->find()`), chưa gọi `$this->authorize()` — xem `internal/AI_CONTEXT.md`.

---

## 13. Tồn kho & chống oversell (xuyên suốt)

- `stock_quantity` (thật) − `reserved_quantity` (giữ chỗ cho đơn chưa trả) = **available**.
- 4 Action nguyên tử, đều **atomic UPDATE** ở DB: `ReserveInventory` (đặt hàng) · `CommitInventory` (đã trả tiền: trừ stock, nhả reserved) · `ReleaseInventory` (huỷ/hết hạn: nhả reserved) · `RestockInventory` (refund/cancel sau khi đã commit: cộng lại stock).
- **Reservation timeout 30':** đơn PendingPayment quá hạn → `ReleaseExpiredReservations` (scheduler) huỷ đơn + nhả reserved.

> **Phản biện:** Vì sao atomic UPDATE thay vì đọc-rồi-ghi? Chống race khi 2 người mua món cuối cùng cùng lúc (oversell). Vòng đời kho khớp đúng vòng đời đơn: reserve→commit / reserve→release.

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
| Thanh toán/webhook | `PaymentService::handleCallback` | `PayosWebhookTest`, `CreatePaymentSessionTest` |
| Hoàn tiền | `PaymentService::refund` | `AdminOrderTest` |
| Wishlist/restock | `ProductVariantObserver`, `SendRestockNotifications` | `TransactionalEmailTest`, Wishlist tests |
| Review | `VerifiedPurchaseCheck`, `ReviewObserver` | review tests, `ReviewModerationTest` |
| RAG index | `ProcessOutboxEvents`, `GenerateEmbedding` | `ProcessOutboxEventsTest` |
| RAG chat | `ChatbotService`, `RetrieveContext` | `ChatTest`, `RetrieveContextTest` (pgsql) |
| Admin dashboard | `DashboardController` | `AdminDashboardTest` |
