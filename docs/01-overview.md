# 01 — Overview

> **Status:** Initial design reference. Cập nhật khi requirement thay đổi.
> **Last updated:** 2026-04-16
> **See also:** [`README.md`](README.md) cho doc index · [`decisions-pending.md`](decisions-pending.md) cho unresolved choices.

---

## Ý tưởng cốt lõi

Trang web bán đồ nội thất. Khác với e-commerce thông thường ở **2 tính năng phân biệt**:

### 1. 3D Room Planner

Khách tạo phòng ảo với kích thước tùy chỉnh (dài × rộng × cao), kéo thả mô hình 3D sản phẩm (`.glb`) vào phòng với tọa độ và góc xoay. Kích thước model được admin xác nhận/bake trước; customer không được scale tự do.

Scene có thể được lưu, share public qua token URL, đẩy best-effort sang giỏ, hoặc **convert sang đơn hàng qua pipeline giỏ hàng** để tái dùng reserve/snapshot/voucher guard. Mỗi item giữ đúng variant đang preview.

### 2. AI Chatbot RAG

Trả lời câu hỏi ngữ nghĩa về sản phẩm (độ bền, chất liệu, kích thước, so sánh, gợi ý). Nguồn dữ liệu: thông tin sản phẩm + review thực tế từ khách đã mua.

Pipeline: event ghi vào outbox table → scheduler xử lý embedding → lưu vector trong PostgreSQL (pgvector) → similarity search tìm Top-K context → LLM tổng hợp câu trả lời.

---

## Actors

| Actor | Mô tả |
|---|---|
| Guest | Khách chưa đăng nhập — xem sản phẩm, tìm kiếm, đọc review |
| Customer | Khách đã đăng nhập — mua, review, tạo scene |
| Admin | Quản lý toàn bộ hệ thống — tùy role |

RBAC: roles + permissions, nhiều role cho 1 user. Permission check qua middleware và Policy.

---

## Features chi tiết

### Catalog

- **Category**: 2-level (ví dụ: Phòng khách → Ghế sofa). Sâu hơn dùng JSONB attributes làm faceted filter.
- **Product**: thuộc 1 category. Có nhiều variant.
- **Variant**: đơn vị bán thực tế. Mỗi variant có SKU, giá, tồn kho, file 3D model riêng.
- **Attributes**: JSONB — cấp product (style, brand, wood type) và cấp variant (color, material, size). GIN index cho faceted search.

### Account

- Đăng ký, đăng nhập, reset password, verify email.
- Nhiều địa chỉ giao hàng — **người đặt có thể khác người nhận**.
- Một địa chỉ đánh dấu default (enforce tại DB bằng partial unique index).

### Cart & Order

- Thêm variant vào giỏ, áp voucher, chọn địa chỉ, đặt hàng.
- **Checkout = toàn bộ cart** — không checkout từng item riêng lẻ.
- Cart xóa sau khi checkout thành công. Thiết kế từng nêu cleanup cart bỏ quên sau 90 ngày, nhưng scheduler hiện **không có job này**; cart tồn tại cho tới khi checkout/luồng nghiệp vụ xóa. **Needs human confirmation:** production có automation ngoài repo hay không.
- `unit_price_snapshot` lưu giá lúc thêm vào giỏ → hiển thị badge "Giá thay đổi" nếu giá variant thay đổi sau đó và hiện là giá checkout dùng tính subtotal/order snapshot; tồn kho vẫn được reserve lại lúc tạo order.
- **Shipping address snapshot tại thời điểm đặt** — bất biến dù user sau này xóa địa chỉ.
- **Giá sản phẩm snapshot tại thời điểm mua** — bất biến dù giá thay đổi.
- Một order có thể **retry thanh toán nhiều lần** nếu lần trước fail.

### Wishlist

- Lưu variant để theo dõi lâu dài — không checkout trực tiếp, phải move to cart trước.
- Hàng hết vẫn thêm được vào wishlist (khác với cart).
- `notify_on_restock` — khi variant có hàng trở lại, hệ thống gửi email thông báo.
- Wishlist tồn tại vô thời hạn, không tự xóa.
- Move-to-cart: chuyển 1 wishlist item sang cart (validate còn hàng trước khi cho phép).

### Inventory

- `stock_quantity` = tồn kho thực tế.
- `reserved_quantity` = số lượng đang giữ chỗ cho pending order chưa thanh toán.
- **Available** = `stock_quantity - reserved_quantity`.
- Oversell prevention: atomic UPDATE tại DB layer.
- **Reservation timeout: 30 phút** — scheduler job `ReleaseExpiredReservations` chạy mỗi 5 phút, cancel order và release `reserved_quantity`.

### Payment

- Tích hợp duy nhất PayOS; session thanh toán có thể tạo lại và reconcile chủ động khi webhook chậm/mất.
- **Idempotency** — unique constraint trên `gateway_transaction_id` chống duplicate callback.

### Voucher

- 2 loại: percentage (có thể có max cap) và fixed amount.
- Minimum order value threshold.
- Giới hạn **tổng số lần sử dụng toàn hệ thống** — chống race bằng atomic UPDATE.
- Giới hạn **số lần mỗi user dùng**.

### Review

- Chỉ user đã **Verified Purchase** mới review được (check qua `order_id`).
- Mỗi user chỉ review 1 lần cho 1 sản phẩm (DB unique constraint).
- Flow moderation: `pending` → `approved` / `rejected`.
- Không có luồng bình luận/đối đáp dưới review; khách đã nhận hàng chỉ gửi một đánh giá cho mỗi sản phẩm.

### 3D Room Planner

- Tạo phòng với kích thước tùy chỉnh.
- Drag & drop variant vào phòng với position/rotation; scale khách hàng bị cố định identity. FE clamp footprint đã xoay vào biên phòng, nhưng BE chỉ reject scale khác `1 ± 0.000001`: BE không bounds-check, ép Y=0, giới hạn rotation hay chặn overlap.
- Lưu scene, share public qua `share_token`.
- **Share token không hết hạn mặc định**, owner có thể revoke bất cứ lúc nào (set `is_public = false`).
- Convert scene → order.

### AI Chatbot

- User hỏi câu hỏi natural language.
- Backend embed query, similarity search top-K chunks, gọi LLM tổng hợp.
- Nguồn context: product description + review approved.

### Admin

- Quản lý category, product, variant, media.
- Quản lý order, cập nhật trạng thái.
- Quản lý voucher.
- Moderate review.
- Xem audit log toàn hệ thống.

### Audit

- Log mọi thao tác quan trọng: ai, làm gì, lúc nào, từ IP nào.
- `user_id` nullable — cover system jobs và webhook callbacks không có user context.

---

## Out of scope (giai đoạn MVP)

- Multi-language (i18n).
- Multi-currency / multi-region pricing.
- Affiliate program, referral system.
- Live chat với human support.
- Mobile app native.
- Advanced analytics dashboard (chỉ có audit log basic).

---

## Open questions

Tất cả open questions đã được consolidate vào [`decisions-pending.md`](decisions-pending.md).
