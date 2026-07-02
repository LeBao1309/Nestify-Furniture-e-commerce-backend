# Use Cases & ERD Chi Tiết — Nestify

> **Last updated:** 2026-05
> **Actors:** Guest · Customer · Admin

---

## Mục lục

- [1. Use Cases theo Role](#1-use-cases-theo-role)
  - [1.1 Guest](#11-guest)
  - [1.2 Customer](#12-customer)
  - [1.3 Admin](#13-admin)
- [2. ERD theo Module](#2-erd-theo-module)
  - [2.1 Auth & RBAC](#21-auth--rbac)
  - [2.2 Address](#22-address)
  - [2.3 Catalog](#23-catalog)
  - [2.4 Cart & Wishlist](#24-cart--wishlist)
  - [2.5 Order](#25-order)
  - [2.6 Payment](#26-payment)
  - [2.7 Voucher](#27-voucher)
  - [2.8 Review](#28-review)
  - [2.9 3D Room Planner](#29-3d-room-planner)
  - [2.10 AI / RAG](#210-ai--rag)
  - [2.11 Audit Log](#211-audit-log)

---

# 1. Use Cases theo Role

## 1.1 Guest

> Guest là người dùng chưa đăng nhập. Chỉ được xem, không được thực hiện giao dịch.

---

### UC-G01 — Xem danh sách sản phẩm

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-G01 |
| **Tên** | Xem danh sách sản phẩm |
| **Tác nhân** | Guest |
| **Điều kiện trước** | Không có |
| **Luồng chính** | 1. Guest truy cập trang danh sách sản phẩm hoặc chọn danh mục.<br>2. Hệ thống truy vấn sản phẩm đang active theo danh mục được chọn.<br>3. Hệ thống trả về danh sách sản phẩm (phân trang cursor, 20/trang) kèm tên, hình ảnh, giá, trạng thái còn hàng.<br>4. Guest có thể sắp xếp theo giá tăng/giảm, mới nhất, đánh giá cao nhất. |
| **Luồng ngoại lệ** | E1. Danh mục không tồn tại → 404 NOT_FOUND. |
| **Điều kiện sau** | Danh sách sản phẩm được hiển thị. |

---

### UC-G02 — Tìm kiếm và lọc sản phẩm

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-G02 |
| **Tên** | Tìm kiếm và lọc sản phẩm |
| **Tác nhân** | Guest |
| **Điều kiện trước** | Không có |
| **Luồng chính** | 1. Guest nhập từ khóa vào ô tìm kiếm và/hoặc chọn bộ lọc (thương hiệu, phong cách, chất liệu gỗ, xuất xứ, bảo hành).<br>2. Hệ thống thực hiện full-text search trên PostgreSQL `search_vector` (tsvector) kết hợp lọc JSONB `attributes`.<br>3. Kết quả trả về danh sách sản phẩm phù hợp, có thể kết hợp nhiều bộ lọc cùng lúc.<br>4. Guest có thể tinh chỉnh bộ lọc mà không cần tải lại trang. |
| **Luồng ngoại lệ** | E1. Không có kết quả phù hợp → trả về danh sách rỗng kèm thông báo gợi ý. |
| **Điều kiện sau** | Danh sách sản phẩm phù hợp với tiêu chí tìm kiếm/lọc được hiển thị. |

---

### UC-G03 — Xem chi tiết sản phẩm

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-G03 |
| **Tên** | Xem chi tiết sản phẩm |
| **Tác nhân** | Guest |
| **Điều kiện trước** | Không có |
| **Luồng chính** | 1. Guest nhấn vào sản phẩm từ danh sách.<br>2. Hệ thống trả về thông tin đầy đủ: tên, mô tả, thuộc tính (phong cách, chất liệu, xuất xứ…), tất cả biến thể kèm giá và trạng thái tồn kho, hình ảnh/video.<br>3. Guest chọn biến thể (màu sắc, kích thước, chất liệu) để xem giá và tình trạng hàng cụ thể.<br>4. Nếu biến thể có file 3D (.glb), hiển thị nút "Xem 3D". |
| **Luồng ngoại lệ** | E1. Sản phẩm không tồn tại hoặc bị ẩn → 404 NOT_FOUND. |
| **Điều kiện sau** | Thông tin chi tiết sản phẩm và các biến thể được hiển thị. |

---

### UC-G04 — Xem đánh giá sản phẩm

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-G04 |
| **Tên** | Xem đánh giá sản phẩm |
| **Tác nhân** | Guest |
| **Điều kiện trước** | Sản phẩm tồn tại và đang active |
| **Luồng chính** | 1. Guest xem trang chi tiết sản phẩm, cuộn xuống phần đánh giá.<br>2. Hệ thống trả về danh sách đánh giá có `status = 'approved'`, sắp xếp mới nhất trước.<br>3. Mỗi đánh giá hiển thị: điểm (1–5 sao), nội dung, tên người đánh giá (không hiện email), ngày đánh giá, nhãn "Đã mua hàng". |
| **Luồng ngoại lệ** | E1. Chưa có đánh giá nào được duyệt → hiển thị thông báo "Chưa có đánh giá". |
| **Điều kiện sau** | Danh sách đánh giá đã duyệt được hiển thị. |

---

### UC-G05 — Xem phòng 3D được chia sẻ

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-G05 |
| **Tên** | Xem phòng 3D được chia sẻ công khai |
| **Tác nhân** | Guest |
| **Điều kiện trước** | Có link share hợp lệ (`/room-scenes/share/{token}`) |
| **Luồng chính** | 1. Guest truy cập link chia sẻ.<br>2. Hệ thống tìm room_scene có `share_token` khớp và `is_public = true`.<br>3. Hệ thống trả về dữ liệu scene (kích thước phòng, danh sách sản phẩm với transform). Frontend render phòng 3D ở chế độ chỉ xem.<br>4. Guest có thể xem thông tin các sản phẩm trong phòng, nhấn vào để xem trang sản phẩm. |
| **Luồng ngoại lệ** | E1. Token không tồn tại hoặc scene đã set private → 404 NOT_FOUND. |
| **Điều kiện sau** | Phòng 3D được hiển thị ở chế độ read-only. |

---

## 1.2 Customer

> Customer là người dùng đã đăng nhập và đã xác thực email. Kế thừa toàn bộ quyền của Guest.

---

### UC-C01 — Đăng ký tài khoản

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C01 |
| **Tên** | Đăng ký tài khoản |
| **Tác nhân** | Guest |
| **Điều kiện trước** | Email chưa tồn tại trong hệ thống |
| **Luồng chính** | 1. Guest điền form: họ tên, email, mật khẩu, xác nhận mật khẩu.<br>2. Hệ thống validate: email đúng định dạng và chưa tồn tại; mật khẩu ≥ 10 ký tự và có xác nhận khớp (rule `min:10` + `confirmed`).<br>3. Hệ thống tạo tài khoản với mật khẩu bcrypt cost 12, `status = 'active'`.<br>4. Hệ thống gửi email xác nhận chứa signed URL (TTL 60 phút).<br>5. Trả về thông báo "Đăng ký thành công, vui lòng kiểm tra email". |
| **Luồng ngoại lệ** | E1. Email đã tồn tại → 422 "Email đã được sử dụng".<br>E2. Mật khẩu không đủ mạnh → 422 kèm chi tiết lỗi.<br>E3. Rate limit (nhóm auth: 5 lần/phút theo email+IP và 20 lần/phút theo IP) → 429 RATE_LIMITED. |
| **Điều kiện sau** | Tài khoản được tạo ở trạng thái chưa xác thực email. |

---

### UC-C02 — Đăng nhập

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C02 |
| **Tên** | Đăng nhập |
| **Tác nhân** | Guest (có tài khoản) |
| **Điều kiện trước** | Tài khoản đã được tạo |
| **Luồng chính** | 1. Guest nhập email và mật khẩu.<br>2. Hệ thống xác thực email tồn tại và mật khẩu khớp (bcrypt verify).<br>3. Hệ thống kiểm tra tài khoản không bị archived.<br>4. Hệ thống tạo Sanctum Bearer Token (TTL 30 ngày).<br>5. Trả về token và thông tin người dùng. |
| **Luồng ngoại lệ** | E1. Email hoặc mật khẩu sai → 422 (không nói rõ cái nào sai, tránh enumeration).<br>E2. Tài khoản bị archived → 403 "Tài khoản đã bị vô hiệu hóa".<br>E3. Rate limit (5 lần/phút/IP+email) → 429 RATE_LIMITED. |
| **Điều kiện sau** | Customer nhận được Bearer Token, có thể sử dụng các chức năng yêu cầu xác thực. |

---

### UC-C03 — Xác thực email

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C03 |
| **Tên** | Xác thực email |
| **Tác nhân** | Customer (chưa xác thực) |
| **Điều kiện trước** | Đã đăng ký tài khoản, chưa xác thực email |
| **Luồng chính** | 1. Customer nhấn link trong email xác nhận.<br>2. Hệ thống kiểm tra chữ ký URL hợp lệ và chưa hết hạn (60 phút).<br>3. Hệ thống set `email_verified_at = NOW()`.<br>4. Redirect về trang chủ với thông báo "Email đã được xác thực". |
| **Luồng ngoại lệ** | E1. Link hết hạn hoặc đã dùng → 400 kèm nút "Gửi lại email xác thực".<br>E2. Chữ ký URL không hợp lệ → 400. |
| **Điều kiện sau** | `email_verified_at` được set, customer có thể mua hàng. |

---

### UC-C04 — Đặt lại mật khẩu

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C04 |
| **Tên** | Đặt lại mật khẩu (quên mật khẩu) |
| **Tác nhân** | Guest (có tài khoản) |
| **Điều kiện trước** | Không có |
| **Luồng chính** | 1. Guest nhập email và yêu cầu đặt lại mật khẩu.<br>2. Hệ thống tìm tài khoản theo email (nếu có) và gửi email chứa link reset (TTL 60 phút, dùng một lần).<br>3. Guest nhấn link, nhập mật khẩu mới và xác nhận.<br>4. Hệ thống validate mật khẩu mới, cập nhật hash mật khẩu, vô hiệu hóa token reset.<br>5. Trả về thông báo thành công. |
| **Luồng ngoại lệ** | E1. Email không tồn tại → Vẫn trả về thông báo thành công (không lộ thông tin user tồn tại).<br>E2. Token reset hết hạn → 400 "Link đã hết hạn".<br>E3. Rate limit (3 lần/giờ/email) → 429. |
| **Điều kiện sau** | Mật khẩu được cập nhật, token reset bị vô hiệu hóa. |

---

### UC-C05 — Quản lý địa chỉ giao hàng

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C05 |
| **Tên** | Quản lý địa chỉ giao hàng |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Đã đăng nhập và xác thực email |
| **Luồng chính** | 1. Customer xem danh sách địa chỉ đã lưu.<br>2. Customer có thể: thêm địa chỉ mới (tên người nhận, SĐT, địa chỉ chi tiết, tỉnh/thành), sửa địa chỉ hiện có, xóa địa chỉ không còn dùng, đặt một địa chỉ làm mặc định.<br>3. Khi đặt địa chỉ mặc định mới, hệ thống bỏ cờ default của địa chỉ cũ trong cùng transaction. |
| **Luồng ngoại lệ** | E1. Thao tác trên địa chỉ không thuộc customer → 403 Forbidden.<br>E2. Xóa địa chỉ đang được dùng trong đơn hàng chờ xử lý → 409 (không cho xóa). |
| **Điều kiện sau** | Danh sách địa chỉ được cập nhật. Mỗi user tối đa 1 địa chỉ mặc định (đảm bảo bằng partial unique index). |

---

### UC-C06 — Thêm sản phẩm vào giỏ hàng

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C06 |
| **Tên** | Thêm sản phẩm vào giỏ hàng |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Đã đăng nhập và xác thực email |
| **Luồng chính** | 1. Customer chọn biến thể (màu, kích thước…) và số lượng, nhấn "Thêm vào giỏ".<br>2. Hệ thống kiểm tra biến thể tồn tại, active và còn hàng đủ số lượng yêu cầu.<br>3. Nếu biến thể đã có trong giỏ: cộng dồn số lượng. Nếu chưa có: tạo cart_item mới với `unit_price_snapshot = giá hiện tại`.<br>4. Trả về giỏ hàng đã cập nhật. |
| **Luồng ngoại lệ** | E1. Biến thể hết hàng (`stock_quantity - reserved_quantity = 0`) → 409 INSUFFICIENT_STOCK.<br>E2. Số lượng yêu cầu vượt tồn kho available → 409 kèm số lượng còn lại.<br>E3. Biến thể bị ẩn hoặc không tồn tại → 404. |
| **Điều kiện sau** | Cart item được tạo hoặc cập nhật. Giá snapshot được lưu tại thời điểm thêm vào. |

---

### UC-C07 — Quản lý giỏ hàng

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C07 |
| **Tên** | Xem và cập nhật giỏ hàng |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Đã đăng nhập |
| **Luồng chính** | 1. Customer xem giỏ hàng: danh sách sản phẩm, số lượng, giá hiện tại.<br>2. Hệ thống so sánh giá hiện tại với `unit_price_snapshot` — hiển thị badge "Giá tăng X₫" hoặc "Giá giảm X₫" nếu có thay đổi.<br>3. Hệ thống cảnh báo nếu có sản phẩm hết hàng hoặc không đủ số lượng.<br>4. Customer có thể cập nhật số lượng (tối đa = available stock) hoặc xóa item. |
| **Luồng ngoại lệ** | E1. Cập nhật số lượng vượt tồn kho → 409 INSUFFICIENT_STOCK. |
| **Điều kiện sau** | Giỏ hàng được cập nhật theo yêu cầu. |

---

### UC-C08 — Áp mã giảm giá

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C08 |
| **Tên** | Áp mã giảm giá vào giỏ hàng |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Giỏ hàng không rỗng |
| **Luồng chính** | 1. Customer nhập mã giảm giá.<br>2. Hệ thống kiểm tra: voucher tồn tại, active, trong thời hạn, còn lượt dùng (tổng và per-user), giá trị đơn hàng ≥ `min_order_total`.<br>3. Hệ thống tính số tiền giảm: nếu loại `percentage` thì `min(value% × subtotal, max_discount)`, nếu loại `fixed` thì `min(value, subtotal)`.<br>4. Trả về preview: tổng tiền trước giảm, số tiền giảm, thành tiền. Chưa trừ vào kho. |
| **Luồng ngoại lệ** | E1. Mã không tồn tại hoặc đã archived → 400 VOUCHER_NOT_APPLICABLE.<br>E2. Đơn hàng không đủ giá trị tối thiểu → 400 VOUCHER_NOT_APPLICABLE kèm `min_order_total`.<br>E3. Voucher hết lượt dùng (tổng) → 409 VOUCHER_EXHAUSTED.<br>E4. User đã dùng voucher này đủ số lần cho phép → 409 VOUCHER_NOT_APPLICABLE. |
| **Điều kiện sau** | Preview giảm giá được hiển thị. Voucher chưa bị trừ lượt (chỉ trừ khi đặt hàng thành công). |

---

### UC-C09 — Đặt hàng

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C09 |
| **Tên** | Đặt hàng |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Giỏ hàng không rỗng, đã xác thực email |
| **Luồng chính** | 1. Customer chọn địa chỉ giao hàng (hoặc nhập mới), nhập mã giảm giá (tùy chọn), nhấn "Đặt hàng".<br>2. Hệ thống mở DB transaction:<br>&nbsp;&nbsp;2a. Kiểm tra và giữ chỗ tồn kho bằng atomic UPDATE (`reserved_quantity += quantity WHERE available >= quantity`).<br>&nbsp;&nbsp;2b. Tăng `current_usage` của voucher bằng atomic UPDATE (nếu có).<br>&nbsp;&nbsp;2c. Snapshot giá hiện tại vào `order_items.unit_price` và `variant_snapshot`.<br>&nbsp;&nbsp;2d. Snapshot địa chỉ vào `order_shipping_addresses`.<br>&nbsp;&nbsp;2e. Tạo `orders` với `status = 'pending_payment'`.<br>3. Xóa `cart_items` sau khi tạo đơn thành công.<br>4. Trả về `order_id`. |
| **Luồng ngoại lệ** | E1. Tồn kho không đủ khi checkout → rollback, 409 INSUFFICIENT_STOCK.<br>E2. Voucher hết lượt khi checkout (race condition) → rollback, 409 VOUCHER_EXHAUSTED.<br>E3. Địa chỉ không hợp lệ → 422. |
| **Điều kiện sau** | Đơn hàng tạo với `status = 'pending_payment'`. Tồn kho được giữ chỗ. Giỏ hàng được xóa. Đơn tự hủy sau 30 phút nếu không thanh toán. |

---

### UC-C10 — Thanh toán

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C10 |
| **Tên** | Thanh toán đơn hàng |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Đơn hàng tồn tại với `status = 'pending_payment'` |
| **Luồng chính** | 1. Customer thanh toán qua PayOS, nhấn "Thanh toán".<br>2. Hệ thống gọi API cổng thanh toán để tạo phiên, nhận `redirect_url` và `gateway_transaction_id`.<br>3. Hệ thống tạo bản ghi `payments` với `status = 'pending'`.<br>4. Customer được redirect đến trang thanh toán của cổng.<br>5. Sau khi thanh toán, cổng gọi webhook về hệ thống.<br>6. Hệ thống xác minh chữ ký HMAC, cập nhật `payments.status = 'success'` và `orders.status = 'paid'` trong transaction.<br>7. Gửi email xác nhận đơn hàng. |
| **Luồng ngoại lệ** | E1. Thanh toán thất bại (hủy hoặc lỗi) → `payments.status = 'failed'`. Customer có thể thử lại (tạo phiên thanh toán mới).<br>E2. Webhook chữ ký không hợp lệ → 400 PAYMENT_SIGNATURE_INVALID, không xử lý.<br>E3. Đơn hàng đã paid (callback trùng) → 200, bỏ qua (idempotent). |
| **Điều kiện sau** | `orders.status = 'paid'`. Email xác nhận được gửi. |

---

### UC-C11 — Theo dõi đơn hàng

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C11 |
| **Tên** | Xem lịch sử và theo dõi đơn hàng |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Đã có ít nhất một đơn hàng |
| **Luồng chính** | 1. Customer vào trang "Đơn hàng của tôi".<br>2. Hệ thống trả về danh sách đơn hàng của customer (phân trang offset), sắp xếp mới nhất trước.<br>3. Customer nhấn vào đơn để xem chi tiết: danh sách sản phẩm (từ `variant_snapshot` — bất biến), địa chỉ giao hàng (snapshot), trạng thái hiện tại, lịch sử thanh toán. |
| **Luồng ngoại lệ** | E1. Truy cập đơn hàng không thuộc customer → 403 Forbidden. |
| **Điều kiện sau** | Thông tin đơn hàng được hiển thị. |

---

### UC-C12 — Hủy đơn hàng

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C12 |
| **Tên** | Hủy đơn hàng |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Đơn hàng đang ở trạng thái `pending_payment` |
| **Luồng chính** | 1. Customer nhấn "Hủy đơn hàng" trên trang chi tiết đơn.<br>2. Hệ thống kiểm tra đơn hàng thuộc customer và đang ở `pending_payment`.<br>3. Hệ thống thực hiện trong transaction: release `reserved_quantity` cho từng item, cập nhật `orders.status = 'cancelled'`, nếu có voucher thì giảm `current_usage`.<br>4. Trả về thông báo hủy thành công. |
| **Luồng ngoại lệ** | E1. Đơn hàng không ở `pending_payment` (đã paid, shipped...) → 409 ORDER_CANNOT_CANCEL. |
| **Điều kiện sau** | Đơn hủy. Tồn kho giữ chỗ được giải phóng. |

---

### UC-C13 — Thêm vào Wishlist

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C13 |
| **Tên** | Thêm biến thể vào danh sách yêu thích (Wishlist) |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Đã đăng nhập |
| **Luồng chính** | 1. Customer chọn biến thể (kể cả khi hết hàng), nhấn "Thêm vào Wishlist".<br>2. Nếu customer chưa có wishlist, hệ thống tạo wishlist mới (lazy create).<br>3. Hệ thống tạo `wishlist_items` với `notify_on_restock = true` mặc định.<br>4. Trả về thông báo thêm thành công. |
| **Luồng ngoại lệ** | E1. Biến thể đã có trong wishlist → 409 "Sản phẩm đã có trong danh sách yêu thích". |
| **Điều kiện sau** | Wishlist item được tạo. Nếu biến thể hết hàng, sẽ nhận email khi về hàng. |

---

### UC-C14 — Quản lý Wishlist

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C14 |
| **Tên** | Xem và quản lý Wishlist |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Đã đăng nhập |
| **Luồng chính** | 1. Customer xem danh sách wishlist: tên sản phẩm, biến thể, giá hiện tại, trạng thái còn hàng/hết hàng, cài đặt thông báo.<br>2. Customer có thể bật/tắt thông báo khi về hàng cho từng item.<br>3. Customer có thể xóa item khỏi wishlist. |
| **Luồng ngoại lệ** | E1. Thao tác trên item không thuộc customer → 403 Forbidden. |
| **Điều kiện sau** | Wishlist được cập nhật theo yêu cầu. |

---

### UC-C15 — Chuyển Wishlist item sang giỏ hàng

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C15 |
| **Tên** | Chuyển sản phẩm từ Wishlist sang giỏ hàng |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Wishlist item tồn tại, biến thể phải còn hàng |
| **Luồng chính** | 1. Customer nhấn "Thêm vào giỏ hàng" trên wishlist item.<br>2. Hệ thống kiểm tra biến thể còn hàng (available > 0).<br>3. Hệ thống thêm biến thể vào giỏ hàng với số lượng 1 và snapshot giá hiện tại.<br>4. Trả về giỏ hàng đã cập nhật. |
| **Luồng ngoại lệ** | E1. Biến thể vẫn hết hàng → 409 INSUFFICIENT_STOCK, wishlist item giữ nguyên. |
| **Điều kiện sau** | Biến thể được thêm vào giỏ hàng. Wishlist item vẫn còn (không tự xóa). |

---

### UC-C16 — Viết đánh giá sản phẩm

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C16 |
| **Tên** | Viết đánh giá sản phẩm (Verified Purchase) |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Đã đăng nhập, xác thực email, đã mua sản phẩm và đơn hàng đã `delivered` hoặc `paid` |
| **Luồng chính** | 1. Customer vào trang sản phẩm, nhấn "Viết đánh giá".<br>2. Hệ thống kiểm tra customer có đơn hàng chứa sản phẩm này không (Verified Purchase check qua `order_id`).<br>3. Hệ thống kiểm tra customer chưa đánh giá sản phẩm này (UNIQUE constraint).<br>4. Customer điền điểm (1–5 sao) và nội dung đánh giá.<br>5. Hệ thống tạo review với `status = 'pending'` chờ admin duyệt. |
| **Luồng ngoại lệ** | E1. Chưa mua sản phẩm → 403 "Chỉ khách hàng đã mua mới được đánh giá".<br>E2. Đã có đánh giá cho sản phẩm này → 409 "Bạn đã đánh giá sản phẩm này". |
| **Điều kiện sau** | Review được tạo với `status = 'pending'`, chờ admin duyệt. |

---

### UC-C17 — Tạo phòng 3D

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C17 |
| **Tên** | Tạo phòng 3D mới |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Đã đăng nhập và xác thực email |
| **Luồng chính** | 1. Customer nhấn "Tạo phòng mới".<br>2. Customer đặt tên phòng, nhập kích thước (chiều rộng, chiều sâu, chiều cao tính bằng mét).<br>3. Hệ thống tạo `room_scenes` với `is_public = false`.<br>4. Chuyển customer vào canvas 3D editor. |
| **Luồng ngoại lệ** | E1. Kích thước không hợp lệ (âm, quá lớn) → 422. |
| **Điều kiện sau** | Phòng 3D mới được tạo, sẵn sàng để bố trí sản phẩm. |

---

### UC-C18 — Bố trí sản phẩm trong phòng 3D

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C18 |
| **Tên** | Kéo thả và bố trí sản phẩm 3D trong phòng |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Phòng 3D đã được tạo, biến thể có file 3D model (.glb) |
| **Luồng chính** | 1. Customer chọn biến thể có 3D model từ danh sách sản phẩm.<br>2. Hệ thống load file .glb từ Cloudinary, thêm model vào canvas tại vị trí mặc định.<br>3. Customer điều chỉnh vị trí (pos_x, pos_y, pos_z), góc xoay (rot_x, rot_y, rot_z) và tỷ lệ (scale).<br>4. Customer nhấn "Lưu scene".<br>5. Hệ thống upsert `room_scene_items` với transform data mới nhất. |
| **Luồng ngoại lệ** | E1. Biến thể không có file 3D model → không hiển thị trong danh sách model 3D. |
| **Điều kiện sau** | Scene được lưu với vị trí mới nhất của tất cả sản phẩm. |

---

### UC-C19 — Chia sẻ phòng 3D

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C19 |
| **Tên** | Chia sẻ phòng 3D qua link công khai |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Phòng 3D đã được tạo |
| **Luồng chính** | 1. Customer nhấn "Chia sẻ".<br>2. Nếu chưa có share token, hệ thống tạo token ngẫu nhiên (64 ký tự, UNIQUE), set `is_public = true`.<br>3. Trả về link dạng `/room-scenes/share/{token}`.<br>4. Customer có thể nhấn "Đặt về riêng tư" để set `is_public = false`, link sẽ không còn truy cập được. |
| **Luồng ngoại lệ** | Không có. |
| **Điều kiện sau** | Phòng 3D có thể được xem bởi bất kỳ ai có link (kể cả guest). |

---

### UC-C20 — Chuyển phòng 3D thành đơn hàng

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C20 |
| **Tên** | Chuyển phòng 3D thành đơn hàng |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Phòng 3D có ít nhất 1 sản phẩm, đã đăng nhập, đã xác thực email |
| **Luồng chính** | 1. Customer nhấn "Đặt hàng từ scene này".<br>2. Hệ thống lấy tất cả `room_scene_items` thuộc scene, tổng hợp `variant_id` và `quantity` (items cùng variant cộng dồn số lượng).<br>3. Hệ thống thêm toàn bộ vào giỏ hàng (merge với giỏ hiện có).<br>4. Chuyển customer đến trang checkout. |
| **Luồng ngoại lệ** | E1. Một số biến thể trong scene đã hết hàng → thêm các sản phẩm còn hàng, cảnh báo danh sách sản phẩm hết hàng. |
| **Điều kiện sau** | Giỏ hàng chứa các sản phẩm từ scene, customer được chuyển đến checkout. |

---

### UC-C21 — Chat với AI Chatbot

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-C21 |
| **Tên** | Tư vấn sản phẩm qua AI Chatbot |
| **Tác nhân** | Customer |
| **Điều kiện trước** | Đã đăng nhập |
| **Luồng chính** | 1. Customer gõ câu hỏi (tối đa 500 ký tự) về sản phẩm.<br>2. Hệ thống kiểm tra rate limit (10 câu/phút, 50 câu/ngày).<br>3. Hệ thống chuyển câu hỏi thành vector embedding (Gemini `gemini-embedding-001`, `outputDimensionality=1536`).<br>4. Tìm kiếm cosine similarity trên `embeddings` table (HNSW index), lấy top 10 chunks phù hợp nhất.<br>5. Nếu không có ít nhất 3 chunks có độ tương đồng > 75% → trả thông báo fallback, không gọi LLM.<br>6. Gọi Gemini `gemini-2.0-flash` với context từ top 10 chunks, nhiệt độ 0.3.<br>7. Trả về câu trả lời kèm trích dẫn nguồn (product_id hoặc review_id). |
| **Luồng ngoại lệ** | E1. Câu hỏi > 500 ký tự → 422.<br>E2. Rate limit phút → 429.<br>E3. Hết hạn mức request ngày → 429 AI_TOKEN_BUDGET_EXCEEDED.<br>E4. Gemini API timeout → 503, gợi ý thử lại (budget được hoàn lại). |
| **Điều kiện sau** | Câu trả lời được trả về (hoặc fallback message). Token usage được ghi vào Redis counter. |

---

## 1.3 Admin

> Admin là người dùng được cấp một hoặc nhiều role quản trị. Mỗi role có permission slug riêng.

---

### UC-A01 — Quản lý danh mục sản phẩm

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-A01 |
| **Tên** | Quản lý danh mục sản phẩm |
| **Tác nhân** | Admin (permission: `manage_categories`) |
| **Điều kiện trước** | Đã đăng nhập với quyền manage_categories |
| **Luồng chính** | 1. Admin xem danh sách danh mục (2 cấp).<br>2. Admin thêm danh mục: tên, slug (tự generate hoặc tự nhập), chọn danh mục cha (cấp 1 thì để trống).<br>3. Hệ thống validate: danh mục cha nếu có phải là cấp 1 (parent_id IS NULL), slug chưa tồn tại.<br>4. Admin có thể sửa tên/slug, bật/tắt trạng thái hiển thị.<br>5. Admin xóa danh mục: chỉ xóa được khi không có sản phẩm nào thuộc danh mục đó. |
| **Luồng ngoại lệ** | E1. Xóa danh mục đang có sản phẩm → 409 "Danh mục đang có sản phẩm, không thể xóa".<br>E2. Slug đã tồn tại → 422. |
| **Điều kiện sau** | Danh mục được tạo/cập nhật/xóa. |

---

### UC-A02 — Quản lý sản phẩm

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-A02 |
| **Tên** | Quản lý sản phẩm |
| **Tác nhân** | Admin (permission: `manage_products`) |
| **Điều kiện trước** | Đã đăng nhập với quyền manage_products |
| **Luồng chính** | 1. Admin xem danh sách sản phẩm (phân trang offset, bộ lọc theo danh mục/trạng thái).<br>2. Admin tạo sản phẩm mới: tên, danh mục, mô tả, thuộc tính JSONB (style, brand, wood_type, origin, warranty_years).<br>3. Admin tải lên hình ảnh/video (multipart) qua backend `POST /admin/products/{id}/media`; `MediaService` kiểm tra mime + dung lượng rồi đẩy lên Cloudinary.<br>4. Admin sửa thông tin sản phẩm.<br>5. Admin ẩn sản phẩm (set `status = 'archived'`) thay vì xóa cứng. |
| **Luồng ngoại lệ** | E1. Slug trùng → 422. |
| **Điều kiện sau** | Sản phẩm được tạo/cập nhật. Observer ghi outbox event để cập nhật embedding cho AI. |

---

### UC-A03 — Quản lý biến thể sản phẩm

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-A03 |
| **Tên** | Quản lý biến thể (variant) sản phẩm |
| **Tác nhân** | Admin (permission: `manage_products`) |
| **Điều kiện trước** | Sản phẩm đã tồn tại |
| **Luồng chính** | 1. Admin mở trang quản lý biến thể của sản phẩm.<br>2. Admin **định nghĩa thuộc tính** (`variant_options`): thêm các option (vd Màu sắc/Kích thước/Chất liệu), chọn loại text hoặc màu (kèm mã hex cho swatch), nhập các giá trị — lưu qua cập nhật sản phẩm.<br>3. Admin nhấn **"Tạo biến thể từ tùy chọn"**: hệ thống tính tích Descartes mọi tổ hợp, **chỉ hiện tổ hợp còn thiếu** (diff theo signature), điền giá gốc + tồn kho rồi gọi endpoint bulk → tên biến thể tự suy ra, SKU tự sinh.<br>4. Admin cũng có thể thêm/sửa từng biến thể đơn lẻ: SKU (unique, để trống → tự sinh), giá, tồn kho. Với SP **có** thuộc tính, form bắt **chọn giá trị cho từng option** (không nhập tên tự do) — tên tự suy ra, mỗi tổ hợp chỉ một biến thể; với SP **không** có thuộc tính thì nhập tên tự do.<br>5. Admin gán file 3D model (.glb) nếu có bằng cách nhập Cloudinary URL vào trường `model_3d_url` (hiện chưa có luồng upload .glb trong FE).<br>6. Admin cập nhật giá hoặc nhập thêm hàng (tăng `stock_quantity`); ẩn biến thể (is_active = false). |
| **Luồng ngoại lệ** | E1. SKU đã tồn tại → 422.<br>E2. `attributes` không khớp `variant_options` (key/label lệch) hoặc thiếu option (không phủ đủ) → 422.<br>E3. Option `color` thiếu mã hex → 422.<br>E4. Bulk gặp tổ hợp đã tồn tại → **bỏ qua** (idempotent), không nhân đôi.<br>E5. Ẩn biến thể đang có trong wishlist của khách → vẫn cho phép (wishlist item giữ nguyên, hiển thị trạng thái "hết kinh doanh").<br>E6. SP có thuộc tính nhưng thêm biến thể **không kèm `attributes`** (luồng thủ công cũ) → 422 (chống biến thể orphan).<br>E7. Tạo/sửa biến thể **trùng tổ hợp** đã có (`UNIQUE(product_id, options_key)`) → 422 "Tổ hợp thuộc tính này đã có biến thể." |
| **Điều kiện sau** | Định nghĩa option được lưu; các biến thể tổ hợp được tạo/cập nhật. Khách hàng trong wishlist sẽ nhận thông báo khi biến thể có hàng trở lại. |

---

### UC-A04 — Cập nhật trạng thái đơn hàng

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-A04 |
| **Tên** | Cập nhật trạng thái đơn hàng |
| **Tác nhân** | Admin (permission: `manage_orders`) |
| **Điều kiện trước** | Đơn hàng tồn tại |
| **Luồng chính** | 1. Admin xem danh sách đơn hàng (lọc theo trạng thái, ngày).<br>2. Admin mở chi tiết đơn hàng: sản phẩm, địa chỉ giao hàng, lịch sử thanh toán.<br>3. Admin cập nhật trạng thái theo state machine:<br>&nbsp;&nbsp;`paid` → `processing` → `shipped` → `delivered`<br>4. Hệ thống validate chuyển trạng thái hợp lệ.<br>5. Hệ thống ghi audit log và gửi email thông báo cho khách hàng. |
| **Luồng ngoại lệ** | E1. Chuyển trạng thái không hợp lệ (ví dụ: pending_payment → shipped) → 422. |
| **Điều kiện sau** | Trạng thái đơn hàng được cập nhật, audit log ghi nhận, email thông báo gửi đi. |

---

### UC-A05 — Hoàn tiền đơn hàng

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-A05 |
| **Tên** | Hoàn tiền đơn hàng |
| **Tác nhân** | Admin (permission: `refund`) |
| **Điều kiện trước** | Đơn hàng có `status = 'paid'` (hoặc processing/shipped/delivered) |
| **Luồng chính** | 1. Admin nhập số tiền hoàn (toàn phần hoặc một phần) và lý do.<br>2. Hệ thống validate: số tiền ≤ tổng đơn hàng - đã hoàn trước đó.<br>3. **PayOS** (cổng duy nhất): admin xử lý hoàn tiền bằng chuyển khoản ngoài hệ thống; hệ thống cộng dồn `payments.refunded_amount`.<br>4. Cập nhật `payments.status = 'refunded'` (hoàn toàn) hoặc `'partially_refunded'`. |
| **Luồng ngoại lệ** | E1. Số tiền hoàn vượt tổng đơn → 422. |
| **Điều kiện sau** | Hoàn tiền được ghi nhận, trạng thái đơn hàng cập nhật. |

---

### UC-A06 — Kiểm duyệt đánh giá

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-A06 |
| **Tên** | Kiểm duyệt đánh giá sản phẩm |
| **Tác nhân** | Admin (permission: `moderate_reviews`) |
| **Điều kiện trước** | Có đánh giá đang chờ duyệt (`status = 'pending'`) |
| **Luồng chính** | 1. Admin xem danh sách đánh giá pending.<br>2. Admin đọc nội dung và quyết định:<br>&nbsp;&nbsp;**Duyệt**: set `status = 'approved'` → đánh giá hiển thị công khai, Observer ghi outbox event để cập nhật embedding.<br>&nbsp;&nbsp;**Từ chối**: set `status = 'rejected'` → không hiển thị. |
| **Luồng ngoại lệ** | Không có. |
| **Điều kiện sau** | Đánh giá được duyệt hiển thị trên trang sản phẩm và được đưa vào pipeline AI embedding. |

---

### UC-A07 — Quản lý mã giảm giá

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-A07 |
| **Tên** | Quản lý mã giảm giá (Voucher) |
| **Tác nhân** | Admin (permission: `manage_vouchers`) |
| **Điều kiện trước** | Đã đăng nhập với quyền manage_vouchers |
| **Luồng chính** | 1. Admin tạo voucher: code (unique), loại (percentage/fixed), giá trị, giảm tối đa (nếu percentage), giá trị đơn tối thiểu, tổng lượt dùng, tối đa/user, ngày hiệu lực.<br>2. Admin có thể sửa voucher (trừ các đơn đã dùng không bị ảnh hưởng).<br>3. Admin ẩn voucher (status = 'archived') khi không muốn dùng nữa. |
| **Luồng ngoại lệ** | E1. Code trùng → 422.<br>E2. Xóa voucher đang được dùng trong đơn hàng active → không cho xóa (ON DELETE SET NULL bảo vệ). |
| **Điều kiện sau** | Voucher được tạo/cập nhật và có thể sử dụng theo cấu hình. |

---

### UC-A08 — Quản lý người dùng và phân quyền

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-A08 |
| **Tên** | Quản lý người dùng và gán vai trò |
| **Tác nhân** | Admin (permission: `manage_users`) |
| **Điều kiện trước** | Đã đăng nhập với quyền manage_users |
| **Luồng chính** | 1. Admin xem danh sách tài khoản người dùng (khách hàng và nhân viên; phân trang, lọc theo role/status).<br>2. Admin gán hoặc gỡ bỏ role cho người dùng (super_admin, admin, store_manager, order_staff, catalog_staff, moderator).<br>3. Admin khóa/mở khóa tài khoản qua `PATCH /admin/users/{id}/status` (active ↔ archived): khi khóa, hệ thống thu hồi toàn bộ token (buộc đăng xuất ngay) và ghi audit `user.lock`/`user.unlock`. |
| **Luồng ngoại lệ** | E1. Admin tự xóa quyền super_admin của mình → 409 "Không thể tự gỡ quyền của mình".<br>E2. Admin tự khóa chính mình → 403 FORBIDDEN.<br>E3. Khóa super_admin đang hoạt động cuối cùng → 403 FORBIDDEN. |
| **Điều kiện sau** | Quyền người dùng được cập nhật ngay lập tức. Khi khóa tài khoản, mọi token của người đó bị thu hồi (đăng xuất ngay); khi gán/gỡ role, token cũ vẫn còn hiệu lực. |

---

### UC-A09 — Xem nhật ký hệ thống (Audit Log)

| Thành phần | Mô tả |
|---|---|
| **Mã UC** | UC-A09 |
| **Tên** | Xem nhật ký hoạt động hệ thống |
| **Tác nhân** | Admin (permission: `view_audit`) |
| **Điều kiện trước** | Đã đăng nhập với quyền view_audit |
| **Luồng chính** | 1. Admin truy cập trang Audit Log.<br>2. Admin lọc theo: loại thực thể, hành động, ngày tháng, user_id.<br>3. Hệ thống trả về danh sách log phân trang offset, hiển thị: ai làm gì, với thực thể nào, lúc nào, từ IP nào, giá trị trước/sau thay đổi.<br>4. Audit log là append-only — không thể sửa hoặc xóa qua giao diện. |
| **Luồng ngoại lệ** | Không có. |
| **Điều kiện sau** | Audit log được hiển thị. Lưu trữ 1 năm, xóa định kỳ qua cron job. |

---

# 2. ERD theo Module

> Mỗi module hiển thị các bảng liên quan với đầy đủ cột chính và quan hệ.  
> Ký hiệu quan hệ: `||--||` (1-1), `||--o{` (1-nhiều), `}o--o{` (nhiều-nhiều qua bảng trung gian).

---

## 2.1 Auth & RBAC

Quản lý tài khoản, vai trò và phân quyền theo mô hình RBAC tự xây dựng (không dùng package spatie/laravel-permission).

```mermaid
erDiagram
    users {
        bigint id PK
        varchar name
        varchar email UK
        varchar password
        varchar status
        timestamp email_verified_at
        timestamp created_at
        timestamp updated_at
    }

    roles {
        bigint id PK
        varchar name UK
        timestamp created_at
    }

    permissions {
        bigint id PK
        varchar slug UK
        varchar description
    }

    user_role {
        bigint id PK
        bigint user_id FK
        bigint role_id FK
    }

    role_permission {
        bigint id PK
        bigint role_id FK
        bigint permission_id FK
    }

    users ||--o{ user_role : "được gán"
    roles ||--o{ user_role : "gán cho"
    roles ||--o{ role_permission : "có"
    permissions ||--o{ role_permission : "thuộc về"
```

**Lưu ý thiết kế:**
- 1 user có thể có nhiều role (ví dụ super_admin có thể kiêm store_manager).
- 1 role có nhiều permission.
- Kiểm tra quyền tại runtime: `user → user_role → role → role_permission → permission.slug`.
- Không lưu cache permission trong token → permission thay đổi có hiệu lực ngay.

---

## 2.2 Address

Mỗi user có nhiều địa chỉ giao hàng, tối đa 1 địa chỉ mặc định.

```mermaid
erDiagram
    users {
        bigint id PK
        varchar name
        varchar email UK
    }

    addresses {
        bigint id PK
        bigint user_id FK
        varchar recipient_name
        varchar phone
        text address_line
        varchar province
        boolean is_default
        timestamp created_at
    }

    users ||--o{ addresses : "có"
```

**Lưu ý thiết kế:**
- `UNIQUE INDEX ON addresses(user_id) WHERE is_default = TRUE` — đảm bảo mỗi user tối đa 1 địa chỉ mặc định tại DB.
- Địa chỉ trong đơn hàng (`order_shipping_addresses`) là snapshot độc lập, không FK về bảng này.

---

## 2.3 Catalog

Danh mục 2 cấp, sản phẩm nhiều biến thể, mỗi biến thể có tồn kho riêng và có thể có file 3D model.

```mermaid
erDiagram
    categories {
        bigint id PK
        varchar name
        varchar slug UK
        bigint parent_id FK
        boolean is_active
    }

    products {
        bigint id PK
        bigint category_id FK
        varchar name
        varchar slug UK
        text description
        jsonb attributes
        jsonb variant_options
        decimal min_price
        tsvector search_vector
        varchar status
        timestamp created_at
        timestamp updated_at
    }

    product_variants {
        bigint id PK
        bigint product_id FK
        varchar sku UK
        varchar name
        jsonb attributes
        varchar options_key
        decimal price
        int stock_quantity
        int reserved_quantity
        varchar model_3d_url
        boolean is_active
    }

    product_media {
        bigint id PK
        bigint product_id FK
        varchar media_url
        varchar media_type
        int sort_order
    }

    categories ||--o{ categories : "danh mục cha"
    categories ||--o{ products : "chứa"
    products ||--o{ product_variants : "có biến thể"
    products ||--o{ product_media : "có media"
```

**Lưu ý thiết kế:**
- `products.attributes` (JSONB) chứa thuộc tính cấp sản phẩm: style, brand, wood_type, origin, warranty_years — GIN index để faceted filter.
- `products.search_vector` (TSVECTOR) — GENERATED ALWAYS AS từ name + description — GIN index cho full-text search.
- `stock_quantity - reserved_quantity` = available (hàng thực sự có thể bán).
- CHECK constraint: `reserved_quantity <= stock_quantity`.

### Cách ERD xử lý biến thể (Shopify-style options)

Hệ thống tách **định nghĩa thuộc tính** (ở `products`) khỏi **tổ hợp biến thể cụ thể** (ở `product_variants`),
dùng 2 cột JSONB thay vì bảng chuẩn hóa `product_options`/`option_values` — đơn giản, không thêm bảng, đủ cho
phạm vi đồ án.

- **`products.variant_options` (JSONB, default `[]`)** — *định nghĩa* các thuộc tính biến thể của sản phẩm.
  Mỗi phần tử: `{ name, type: "text"|"color", values: [{ label, hex? }] }`. Ví dụ:
  ```json
  [
    { "name": "Màu sắc",   "type": "color", "values": [{"label":"Đỏ","hex":"#C0392B"}, {"label":"Xanh","hex":"#2E5FCC"}] },
    { "name": "Kích thước", "type": "text",  "values": [{"label":"S"}, {"label":"M"}] }
  ]
  ```
  `type=color` bắt buộc có `hex` (để storefront vẽ swatch màu thật); `type=text` chỉ cần `label`. Không giới hạn
  số option. Sản phẩm cũ giữ `variant_options = []`.

- **`product_variants.attributes` (JSONB)** — *chọn một giá trị* cho từng option, map theo **label**:
  `{ "option.name": "label" }`, ví dụ `{"Màu sắc":"Đỏ","Kích thước":"S"}`. Key phải khớp `option.name`, value phải
  nằm trong tập `label` đã khai báo ở `variant_options` (validate ở BE, lệch → 422). Không lưu `hex` ở đây (tra
  ngược từ `variant_options` theo label) → tránh trùng dữ liệu. Có GIN index.

- **`product_variants.name`** — **tự suy ra** = nối các label theo **đúng thứ tự option** trong `variant_options`,
  ngăn bằng `" / "` → ví dụ `"Đỏ / S"`. Biến thể cũ (sản phẩm chưa định nghĩa option) vẫn cho nhập tên tự do.

- **`product_variants.options_key` (string, nullable)** — *dẫn xuất* = chữ ký tổ hợp đã persist vào cột thật, phục
  vụ **ràng buộc toàn vẹn** thay vì so JSONB (thứ tự key/whitespace không ổn định). Quy tắc:
  - SP **có** `variant_options`: biến thể **bắt buộc** gắn tổ hợp đầy đủ (`attributes` khớp + phủ **mọi** option) →
    `options_key` = signature. Luồng "thêm thủ công" cũ (chỉ nhập tên, không attributes) nay **bị chặn (422)** để
    không sinh biến thể orphan tách rời hệ thuộc tính.
  - SP **không** có option: biến thể tự do → `options_key = NULL` (nhiều biến thể tự do vẫn hợp lệ).
  - **`UNIQUE(product_id, options_key)`** ⇒ *một biến thể / một tổ hợp*; NULL luôn distinct nên chỉ ràng buộc biến
    thể gắn thuộc tính. Đây cũng là chốt an toàn cho race giữa "Lưu sản phẩm" và "Thêm biến thể" — DB chặn bản trùng
    (không cần lock ứng dụng). Sửa `attributes` qua PATCH sẽ tính lại `options_key`+tên và chống clash → dùng để
    **gán lại** biến thể orphan cũ về một tổ hợp thật.

- **Chữ ký tổ hợp (signature)** = chuỗi nối label theo thứ tự option (ngăn bằng ký tự điều khiển `\x01`). Dùng để
  **chống trùng** khi sinh ma trận: endpoint bulk `POST /admin/products/{id}/variants/bulk` tính tích Descartes mọi
  tổ hợp, **bỏ qua** tổ hợp đã tồn tại (idempotent, chạy trong 1 transaction), chỉ tạo phần còn thiếu.

- **`products.min_price` (decimal, nullable)** — *denormalized* = MIN giá của variant `is_active`, giữ đồng bộ bởi
  `ProductVariantObserver`; phục vụ **sắp xếp theo giá** với cursor pagination (không keyset được trên aggregate subquery).

- **Tương thích ngược & an toàn lịch sử:** bỏ 1 value khỏi `variant_options` **không** xóa biến thể đang có (có thể
  dính đơn/kho) — admin tự ẩn/xóa. `order_items.variant_snapshot` đã chụp `name + attributes` lúc mua nên đơn lịch
  sử không bị ảnh hưởng khi đổi định nghĩa option.

> Lưu ý phân biệt với `products.attributes`: cột đó dùng để **lọc catalog** (brand, wood_type…), KHÔNG chứa định
> nghĩa biến thể. Hai cột JSONB phục vụ hai mục đích khác nhau.

---

## 2.4 Cart & Wishlist

Cart cho hàng sắp mua, Wishlist cho hàng theo dõi lâu dài (kể cả hết hàng).

```mermaid
erDiagram
    users {
        bigint id PK
        varchar name
    }

    carts {
        bigint id PK
        bigint user_id FK
        timestamp created_at
        timestamp updated_at
    }

    cart_items {
        bigint id PK
        bigint cart_id FK
        bigint variant_id FK
        int quantity
        decimal unit_price_snapshot
    }

    wishlists {
        bigint id PK
        bigint user_id FK
        timestamp created_at
    }

    wishlist_items {
        bigint id PK
        bigint wishlist_id FK
        bigint variant_id FK
        boolean notify_on_restock
        timestamp added_at
    }

    product_variants {
        bigint id PK
        varchar sku UK
        decimal price
        int stock_quantity
        int reserved_quantity
    }

    users ||--o| carts : "có 1 giỏ hàng"
    carts ||--o{ cart_items : "chứa"
    product_variants ||--o{ cart_items : "được thêm vào"

    users ||--o| wishlists : "có 1 wishlist"
    wishlists ||--o{ wishlist_items : "chứa"
    product_variants ||--o{ wishlist_items : "được lưu vào"
```

**Lưu ý thiết kế:**

| | Cart | Wishlist |
|---|---|---|
| Xóa sau checkout | ✓ Xóa cart_items | ✗ Giữ nguyên |
| Hàng hết thêm được | ✗ Không | ✓ Có |
| Cleanup tự động | 90 ngày không active | Không bao giờ |
| `unit_price_snapshot` | ✓ Hiển thị giá thay đổi | — |
| `notify_on_restock` | — | ✓ Email khi về hàng |

---

## 2.5 Order

Đơn hàng snapshot giá và địa chỉ tại thời điểm đặt — dữ liệu bất biến sau khi tạo.

```mermaid
erDiagram
    users {
        bigint id PK
        varchar name
    }

    orders {
        bigint id PK
        bigint user_id FK
        bigint voucher_id FK
        varchar status
        decimal subtotal
        decimal discount_amount
        decimal total
        text note
        timestamp created_at
        timestamp updated_at
    }

    order_items {
        bigint id PK
        bigint order_id FK
        bigint variant_id FK
        jsonb variant_snapshot
        int quantity
        decimal unit_price
    }

    order_shipping_addresses {
        bigint id PK
        bigint order_id FK
        varchar recipient_name
        varchar phone
        text address_line
        varchar province
    }

    product_variants {
        bigint id PK
        varchar sku UK
        decimal price
    }

    vouchers {
        bigint id PK
        varchar code UK
        varchar type
        decimal value
    }

    users ||--o{ orders : "đặt"
    orders ||--o{ order_items : "gồm"
    orders ||--|| order_shipping_addresses : "giao đến"
    product_variants ||--o{ order_items : "bán dưới dạng"
    vouchers ||--o{ orders : "áp dụng cho"
```

**Lưu ý thiết kế:**
- `order_items.variant_snapshot` (JSONB): snapshot tên sản phẩm, SKU, thuộc tính, tên danh mục tại thời điểm mua → bất biến dù sản phẩm sau này đổi tên hay bị xóa.
- `order_items.unit_price`: giá tại thời điểm mua → bất biến dù giá variant thay đổi sau đó.
- `order_shipping_addresses`: không FK về `addresses` — snapshot hoàn toàn → xóa địa chỉ trong sổ địa chỉ không ảnh hưởng lịch sử đơn.
- State machine: `pending_payment → paid → processing → shipped → delivered` hoặc `→ cancelled`.

---

## 2.6 Payment

Một đơn hàng có thể có nhiều lần thanh toán (retry). Chỉ cần 1 lần `success` là đơn được thanh toán.

```mermaid
erDiagram
    orders {
        bigint id PK
        varchar status
        decimal total
    }

    payments {
        bigint id PK
        bigint order_id FK
        varchar gateway
        varchar gateway_transaction_id UK
        decimal amount
        varchar status
        timestamp created_at
        timestamp updated_at
    }

    orders ||--o{ payments : "được thanh toán bởi"
```

**Lưu ý thiết kế:**
- `gateway_transaction_id` UNIQUE: idempotency key — cùng 1 callback gửi nhiều lần chỉ xử lý 1 lần.
- `status`: pending → success / failed. failed → pending (khi retry).
- Webhook luôn trả 200 nếu chữ ký hợp lệ dù đã xử lý, để cổng thanh toán không retry vô tận.
- Cron job mỗi 5 phút: hủy đơn `pending_payment` quá 30 phút.

---

## 2.7 Voucher

Chống race condition khi nhiều người dùng cùng áp cùng 1 voucher.

```mermaid
erDiagram
    vouchers {
        bigint id PK
        varchar code UK
        varchar type
        decimal value
        decimal max_discount
        decimal min_order_total
        int max_usage_total
        int current_usage
        int max_usage_per_user
        timestamp starts_at
        timestamp ends_at
        varchar status
    }

    voucher_usages {
        bigint id PK
        bigint voucher_id FK
        bigint user_id FK
        bigint order_id FK
    }

    users {
        bigint id PK
        varchar name
    }

    orders {
        bigint id PK
        bigint voucher_id FK
        decimal total
    }

    vouchers ||--o{ voucher_usages : "được theo dõi qua"
    users ||--o{ voucher_usages : "đã dùng"
    orders ||--o{ voucher_usages : "sử dụng voucher"
```

**Lưu ý thiết kế:**
- Chống race condition: `UPDATE vouchers SET current_usage = current_usage + 1 WHERE id = ? AND current_usage < max_usage_total` — atomic, không cần SELECT FOR UPDATE.
- `voucher_usages` UNIQUE(voucher_id, order_id): mỗi đơn chỉ dùng 1 voucher 1 lần.
- Kiểm tra per-user: `COUNT(*) FROM voucher_usages WHERE voucher_id=? AND user_id=?` so với `max_usage_per_user`.

---

## 2.8 Review

Chỉ khách hàng đã mua thực tế mới được đánh giá (Verified Purchase). Đánh giá phải qua kiểm duyệt trước khi hiển thị.

```mermaid
erDiagram
    products {
        bigint id PK
        varchar name
        varchar slug UK
    }

    users {
        bigint id PK
        varchar name
    }

    orders {
        bigint id PK
        varchar status
    }

    reviews {
        bigint id PK
        bigint product_id FK
        bigint user_id FK
        bigint order_id FK
        tinyint rating
        text body
        varchar status
        timestamp created_at
    }

    review_comments {
        bigint id PK
        bigint review_id FK
        bigint user_id FK
        text body
        timestamp created_at
    }

    products ||--o{ reviews : "nhận"
    users ||--o{ reviews : "viết"
    orders ||--o{ reviews : "xác nhận đã mua"
    reviews ||--o{ review_comments : "có bình luận"
    users ||--o{ review_comments : "viết"
```

**Lưu ý thiết kế:**
- `reviews.order_id` FK (ON DELETE RESTRICT): không thể xóa đơn hàng có review → bảo toàn lịch sử.
- UNIQUE(product_id, user_id): mỗi user 1 review / 1 sản phẩm.
- `status = 'approved'` → hiển thị công khai + trigger outbox để tạo embedding cho AI.
- `review_comments`: 1 cấp — không có `parent_id`.

---

## 2.9 3D Room Planner

Khách hàng tạo phòng ảo với kích thước thực, kéo thả sản phẩm 3D vào.

```mermaid
erDiagram
    users {
        bigint id PK
        varchar name
    }

    room_scenes {
        bigint id PK
        bigint user_id FK
        varchar name
        decimal width
        decimal depth
        decimal height
        boolean is_public
        varchar share_token UK
        timestamp created_at
        timestamp updated_at
    }

    room_scene_items {
        bigint id PK
        bigint room_scene_id FK
        bigint variant_id FK
        decimal pos_x
        decimal pos_y
        decimal pos_z
        decimal rot_x
        decimal rot_y
        decimal rot_z
        decimal scale_x
        decimal scale_y
        decimal scale_z
    }

    product_variants {
        bigint id PK
        varchar sku UK
        varchar model_3d_url
        decimal price
    }

    users ||--o{ room_scenes : "sở hữu"
    room_scenes ||--o{ room_scene_items : "chứa"
    product_variants ||--o{ room_scene_items : "được đặt trong"
```

**Lưu ý thiết kế:**
- `share_token` UNIQUE, NULL: `NULL` = private, set giá trị = public.
- `product_variants.model_3d_url`: Cloudinary URL file `.glb` — chỉ variant có URL này mới xuất hiện trong danh sách model 3D.
- `room_scene_items.variant_id` ON DELETE RESTRICT: không thể xóa variant đang được dùng trong scene.
- Convert scene → order: đọc tất cả `room_scene_items` → thêm vào giỏ hàng → checkout.

---

## 2.10 AI / RAG

Pipeline bất đồng bộ để đồng bộ embedding khi nội dung thay đổi, phục vụ AI chatbot tìm kiếm ngữ nghĩa.

```mermaid
erDiagram
    products {
        bigint id PK
        varchar name
        text description
        jsonb attributes
    }

    reviews {
        bigint id PK
        bigint product_id FK
        text body
        varchar status
    }

    outbox_events {
        bigint id PK
        varchar entity_type
        bigint entity_id
        varchar event_type
        varchar status
        int attempts
        timestamp processed_at
        timestamp created_at
    }

    embeddings {
        bigint id PK
        varchar entity_type
        bigint entity_id
        int chunk_index
        text content
        vector embedding
        varchar model_version
        timestamp created_at
        timestamp updated_at
    }

    products ||--o{ outbox_events : "trigger khi cập nhật"
    reviews ||--o{ outbox_events : "trigger khi approved"
    outbox_events ||--o{ embeddings : "sinh ra"
```

**Lưu ý thiết kế:**
- **Outbox pattern**: Observer ghi `outbox_events` trong cùng transaction với UPDATE product/review → đảm bảo atomic, không mất event.
- Worker dùng `SELECT FOR UPDATE SKIP LOCKED` — nhiều worker song song không conflict.
- `embeddings.embedding` kiểu `VECTOR(1536)` — cần PostgreSQL extension pgvector.
- UNIQUE(entity_type, entity_id, chunk_index): UPSERT thay vì INSERT duplicate khi re-embed.
- HNSW index (`vector_cosine_ops`) cho similarity search sub-ms với < 1M records.
- Cleanup: cron job weekly xóa outbox_events `processed` cũ hơn 30 ngày.

---

## 2.11 Audit Log

Ghi lại mọi thao tác quan trọng của hệ thống — append-only, không UPDATE/DELETE.

```mermaid
erDiagram
    users {
        bigint id PK
        varchar name
        varchar email UK
    }

    audit_logs {
        bigint id PK
        bigint user_id FK
        varchar action
        varchar entity_type
        bigint entity_id
        jsonb old_values
        jsonb new_values
        inet ip_address
        timestamp created_at
    }

    users ||--o{ audit_logs : "thực hiện"
```

**Lưu ý thiết kế:**
- `user_id` nullable: `NULL` cho system job (cron, scheduler) và webhook callback (không có user context).
- `old_values` / `new_values` (JSONB): full diff của record bị thay đổi.
- `ip_address` kiểu `INET` của PostgreSQL (hỗ trợ cả IPv4 và IPv6).
- **Append-only**: application không được UPDATE hoặc DELETE bất kỳ dòng nào.
- Retention: 1 năm — cron job monthly `DELETE FROM audit_logs WHERE created_at < NOW() - INTERVAL '1 year'`.
- Index: `(entity_type, entity_id)` để filter log theo thực thể cụ thể.
