# Backend Workflow Logic Audit — Plan

Mục tiêu: rà soát **logic workflow** của từng module để tìm bug kiểu "wiring/luồng
sai nhưng test xanh" (giống bug `register` 500 và bug RBAC). Sau khi tìm, đề xuất
hướng sửa.

## Tại sao cần (bài học từ các bug đã gặp)

Cả 4 bug nghiêm trọng gần đây đều **không bị test bắt** vì test chỉ chạy happy-path
trên fixture đã "sạch":

| Bug | Vì sao test không bắt |
|-----|------------------------|
| RBAC: `Gate::before` thiếu → `can()` luôn false | Test cũ tự `Gate::define()` trong setUp |
| `register` 500: typo `formRequest` | **Không có** feature test cho register |
| `register`/`login` 500: thiếu migration `personal_access_tokens` | Test dùng `Sanctum::actingAs` (không đụng bảng token) |
| `register` 500: User thiếu `MustVerifyEmail` | Không có test register |
| **Email verification lockout** (mới phát hiện) | `UserFactory` set sẵn `email_verified_at => now()` → mọi test là user đã verify |

→ **Nguyên tắc audit:** với mỗi module, trace luồng end-to-end bằng user/dữ liệu
*như thật* (chưa verify, chưa seed role, token thật, callback lặp lại), không chỉ
happy-path trên factory.

## Phương pháp (áp dụng cho từng module)

Với mỗi endpoint/workflow, kiểm 5 trục:

1. **Wiring** — route ↔ controller ↔ DTO ↔ service ↔ FormRequest tồn tại & khớp tên
   (typo `formRequest` là ví dụ). Mọi method `::fromRequest`, `authorize()`, alias
   middleware có thật không.
2. **Coverage** — endpoint có feature test gọi qua HTTP không? Nếu không → ưu tiên cao.
3. **State machine** — chuyển trạng thái hợp lệ (order: pending→paid→shipped→…; không
   cho cancel order đã giao; không refund 2 lần).
4. **Atomicity / race / idempotency** — tồn kho, voucher, webhook trùng, double-submit.
5. **Real-data guards** — user chưa verify, chưa có role, cart rỗng, voucher hết hạn,
   token sai, payload thiếu field.

## Findings đã xác nhận trong lần quét nhanh (cần xử lý)

### 🔴 P0 — Hoàn thiện & test luồng Email verification (QUYẾT ĐỊNH: GIỮ tính năng)
Hiện trạng: user mới có `email_verified_at = null`, middleware `verified`
(`EnsureEmailVerified`) chặn **mọi** route đã đăng nhập với 403. Đây là hành vi
**đúng ý đồ** — nhưng luồng chưa hoàn chỉnh/chưa test nên dễ vỡ. Việc cần làm:

- [x] **Queue mail verification**: `VerifyEmailNotification implements ShouldQueue`
      (qua queue worker prod, QUEUE_CONNECTION=database) → không block request.
- [x] **Sửa wiring `verify` (đang vỡ)**: route `auth/verify-email` không có param
      `{id}/{hash}` → controller `findOrFail(null)` 404. Đổi route thành
      `POST auth/verify-email/{id}/{hash}`. Notification cũ (default) trỏ route
      `verification.verify` không tồn tại → mail throw; thay bằng `VerifyEmailNotification`
      trỏ link FE `FRONTEND_URL/verify-email/{id}/{hash}`.
- [x] **Thêm endpoint resend**: `POST auth/email/verification-notification`
      (auth:sanctum, KHÔNG behind `verified`, throttle:6/phút), no-op nếu đã verify.
- [x] **Feature test end-to-end** (`tests/Feature/Auth/EmailVerificationTest.php`, 8 case):
      register gửi notification, notification queued, link đúng verify, hash sai 403,
      idempotent, user chưa verify bị 403 ở `/api/cart`, resend, resend khi đã verify.
- [ ] **Cấu hình SMTP prod** trong `/opt/nestify/.env` (user đã có sẵn mail) + đặt
      `FRONTEND_URL=https://www.nestify.asia`, `APP_URL=https://api.nestify.asia`.
- [ ] **FE phụ thuộc** (repo frontend): trang `/verify-email/:id/:hash` gọi
      `POST /api/auth/verify-email/{id}/{hash}`; nút "gửi lại email"; và xử lý 403
      `FORBIDDEN "Vui lòng xác thực email"` (điều hướng tới trang "hãy xác thực email").

### ✅ P1 — Cụm endpoint auth (ĐÃ XỬ LÝ)
- `login`, `auth/me`, `logout` → `tests/Feature/Auth/LoginTest.php` (6 case). **Không có bug**,
  chỉ bổ sung coverage (login từng sẽ 500 vì thiếu bảng `personal_access_tokens` — nay đã sửa).
- `forgot-password`, `reset-password` → `tests/Feature/Auth/PasswordResetTest.php` (4 case).
  **Phát hiện + sửa 2 bug production** (cùng họ với register):
  - Thiếu migration `password_reset_tokens` → broker reset 500 "no such table". Đã thêm
    `2026_05_01_000011_create_password_reset_tokens_table.php`.
  - `forgot-password` dùng notification mặc định trỏ route `password.reset` (không tồn tại)
    → gửi mail throw → 500. Đã thêm `ResetPasswordNotification` (queued, link FE
    `FRONTEND_URL/reset-password?token=&email=`) + override `User::sendPasswordResetNotification`.
- `verify-email` đã xong ở P0.

### ✅ P1 — Webhook / media
- `webhooks/payment/stripe` → `tests/Feature/Payment/StripeWebhookTest.php` (7 case: paid,
  commit tồn kho, idempotency, chữ ký sai 400, replay 400, failed event, no-auth). **Không bug.**
- Smoke-check (không có bug wiring kiểu register): không còn typo `formRequest` nào khác;
  mọi DTO factory đặt đúng tên `fromRequest`; `config/cloudinary.php` tồn tại đủ key cho
  `media/sign`. `webhooks/cloudinary` hiện là no-op (chưa dùng).
- **Còn lại (ưu tiên thấp, chưa viết test):** admin `products/{id}/media` (store/reorder/destroy),
  `variants` (store/update) — sau RBAC, ít rủi ro; để khi audit module Catalog.

## Checklist audit theo module

### Auth & Account
- [ ] Trace từng auth endpoint (wiring + viết feature test).
- [ ] Quyết định & sửa luồng email verification (P0).
- [ ] `login` xoá token cũ cùng tên → kiểm tác dụng phụ "đăng nhập máy mới đá văng máy cũ"
      có phải ý đồ không.
- [ ] Reset password: token hợp lệ/hết hạn, có vô hiệu hoá token API cũ sau khi đổi mật khẩu?

### ✅ Order (ĐÃ AUDIT — phát hiện + sửa 1 bug HIGH)
- [x] **BUG HIGH (đã sửa): admin `transition()` → Cancelled không hoàn tác side-effect.**
      Cho phép `PendingPayment→Cancelled` và `Paid→Cancelled` nhưng chỉ đổi status + audit:
      KHÔNG nhả reservation, KHÔNG restock hàng đã bán, KHÔNG hoàn voucher → leak/mất hàng
      + voucher cháy. (owner `cancel()` và sweep hết hạn làm đúng; chỉ path admin sót.)
      Fix: thêm `RestockInventory`, rút helper `reverseOrderHolds()` dùng chung cho
      `cancel()`+`transition()` (pending→nhả reservation, paid→restock, luôn hoàn voucher).
      Test: `tests/Feature/Order/AdminCancelReversalTest.php`.
- [x] create→reserve→consumeVoucher trong 1 transaction, rollback đúng; owner cancel +
      `ReleaseExpiredReservations` + `SnapshotOrderData` đều OK.

### ✅ Payment (audit ở P1 + đọc code — không bug)
- [x] payos & stripe: chữ ký + replay + idempotency (StripeWebhookTest, PayosWebhookTest).
- [x] Commit tồn kho 1 lần (guard `$updated > 0`); refund chặn vượt tiền/nhiều lần (OK).

### ✅ Cart & Voucher / Inventory (đọc code — không bug)
- [x] `ApplyVoucher` side-effect-free, `ConsumeVoucher` atomic+per-user, `ReleaseVoucher`
      idempotent; reserve/commit/release/restock atomic, clamp không âm.

### ✅ Category / Catalog admin / AI / ReviewComment (audit vòng cuối)
- [x] Catalog admin CRUD (Product/Variant/Media): wiring OK, `ProductMediaController::destroy`
      verify `media.product_id === product.id` (chặn xoá chéo).
- [x] **Nit (đã sửa) ReviewComment**: chỉ cho bình luận lên review đã `approved`
      (`Review::approved()->findOrFail` → 404 nếu chưa duyệt). Test bổ sung.
- [x] **Nit (đã sửa) Category**: chặn tự-làm-cha (cycle), chặn chuyển category-có-con thành
      con (tránh 3 cấp), chặn xoá category còn danh mục con. `tests/Feature/Catalog/CategoryGuardTest.php`.
- [x] **Nit (đã sửa) Chatbot**: hoàn budget khi gọi AI fail (`refundBudget` trong
      `AiServiceUnavailableException`). Test bổ sung `ChatTest`.

### ✅ Schema / Index (kiểm kê 33 bảng)
- [x] Không thiếu bảng nào (kể cả framework: failed_jobs, jobs, cache, PAT, password_reset).
- [x] **Đã sửa: thêm index cho các cột FK còn sót** (Postgres không tự index FK):
      `order_items.{order_id,variant_id}`, `product_variants.product_id`, `products.category_id`,
      `product_media.product_id`, `review_comments.review_id`, `room_scene_items.room_scene_id`,
      `reviews.order_id`. Migration `2026_06_18_000001_add_missing_foreign_key_indexes.php`.
      (embeddings đã có HNSW vector index; các FK khác đã có index/unique sẵn.)

### ✅ Review / RoomScene / Wishlist / Address (audit — phát hiện + sửa 1 bug MEDIUM)
- [x] Review: chặn trùng + bắt buộc đơn `Delivered` chứa sản phẩm (OK).
- [x] **BUG MEDIUM (đã sửa): `convertToOrder` không atomic.** Xoá + nạp lại cart TRƯỚC khi
      gọi `orderService->create()` (có thể fail), không bọc transaction → fail thì mất sạch
      cart cũ của user. Fix: bọc toàn bộ trong `DB::transaction`. Test:
      `ConvertToOrderTest::test_a_failed_conversion_does_not_destroy_the_existing_cart`.
- [x] RoomScene token (public+token), Wishlist move-to-cart (transaction), Address
      `setDefault` (transaction, duy nhất 1 default; store/update không nhận `is_default`) — OK.
- [x] **Nit (đã sửa): địa chỉ ĐẦU TIÊN của user tự set `is_default`** (`AddressService::store`).
      Test: `tests/Feature/Address/AddressDefaultOnCreateTest.php`.

### ✅ RBAC / Admin (đã sửa + khẳng định)
- [x] `Gate::before` + `hasPermission` + super_admin bypass (`PermissionGateTest`); mỗi route
      admin có `check.permission` đúng slug.
- [x] **Nit (đã sửa): chặn gỡ super_admin của người dùng cuối cùng** (`UserService::assignRoles`
      → `guardLastSuperAdmin`, ném `ForbiddenException` 403). Test:
      `tests/Feature/Admin/AssignRolesGuardTest.php`.

## Hướng sửa (nguyên tắc chung)
- **Wiring/typo** → sửa trực tiếp + thêm feature test cho endpoint đó.
- **Coverage gap** → thêm feature test chạy qua HTTP với dữ liệu thật (user chưa verify,
  chưa seed role…), không chỉ factory đã verify.
- **State/atomicity** → đẩy logic vào Action/Service trong transaction; test bằng case
  song song / callback lặp.
- **Fixture che bug** → thêm biến thể `unverified()` / no-role vào test các luồng tương ứng.

## Quyết định đã chốt
- **Email verification: GIỮ tính năng.** User đã có mail sẵn sàng cấu hình. P0 = hoàn
  thiện + test luồng verify (xem mục P0), không bypass gate.

## Cách thực thi plan
Audit theo thứ tự ưu tiên: P0 (verification) → P1 (auth tests, webhook tests) → còn lại
theo module. Mỗi lần sửa 1 module: trace → viết test đỏ → sửa → test xanh → chạy full suite.
Không commit nếu chưa được yêu cầu.
