# Cẩm nang khái niệm và công nghệ Nestify

> **Mục đích:** tài liệu nhập môn độc lập cho thành viên mới, người chấm đồ án và người cần đọc code Nestify nhưng chưa quen thuật ngữ kỹ thuật.
>
> **Phạm vi:** cả Backend Laravel, Frontend React, cơ sở dữ liệu, bảo mật, hạ tầng, thanh toán, AI và 3D.
>
> **Cách đọc:** không cần đọc theo thứ tự. Mỗi mục trả lời bốn câu hỏi: **là gì**, **dùng để làm gì**, **Nestify dùng như thế nào**, và **điểm dễ nhầm**.
>
> **Cập nhật theo code:** 2026-08-18. Đây là tài liệu giải nghĩa, không thay thế hợp đồng API trong `FE_AI_CONTEXT.md` hoặc mô tả luồng runtime trong `14-workflows.md`.

---

## 1. Bức tranh tổng thể

Nestify là hệ thống thương mại điện tử tách thành hai ứng dụng:

```text
Trình duyệt
   │
   │ HTTPS + JSON
   ▼
React SPA (Frontend)
   │
   │ REST API + Bearer token
   ▼
Laravel API (Backend)
   ├── PostgreSQL: dữ liệu nghiệp vụ, full-text, vector
   ├── Redis: cache/khóa tùy cấu hình, health check
   ├── Cloudinary: ảnh, video, preview
   ├── R2/S3: staging và lưu model GLB
   ├── PayOS: thanh toán
   └── Gemini/Vertex AI: sinh nội dung, embedding, chatbot RAG
```

Frontend chịu trách nhiệm hiển thị và trải nghiệm. Backend là nơi xác thực quyền, kiểm tra nghiệp vụ, giao dịch dữ liệu và tích hợp dịch vụ ngoài. Không được coi việc ẩn nút ở Frontend là một biện pháp bảo mật; request vẫn phải bị Backend từ chối nếu không hợp lệ.

---

## 2. Nền tảng Web và API

### 2.1 Client và Server

**Client** là chương trình gửi yêu cầu; trong Nestify thường là ứng dụng React chạy trong trình duyệt. **Server** là chương trình nhận yêu cầu, xử lý và trả kết quả; trong Nestify là Laravel API.

Ví dụ: khi người dùng mở danh mục sofa, React gửi request lấy sản phẩm. Laravel đọc bộ lọc, truy vấn PostgreSQL và trả JSON. React biến JSON thành các thẻ sản phẩm.

### 2.2 HTTP và HTTPS

**HTTP** là giao thức trao đổi request/response trên Web. Một request thường có:

- Method: hành động muốn thực hiện.
- URL: tài nguyên muốn truy cập.
- Headers: metadata như loại nội dung và token.
- Body: dữ liệu gửi lên, thường là JSON hoặc multipart.

Các method chính:

| Method | Ý nghĩa thường dùng | Ví dụ Nestify |
|---|---|---|
| `GET` | Đọc dữ liệu | Lấy danh sách sản phẩm |
| `POST` | Tạo mới hoặc chạy một operation | Tạo đơn, hủy đơn, đăng nhập |
| `PATCH` | Cập nhật một phần | Sửa sản phẩm, duyệt review |
| `PUT` | Thay thế/cập nhật trạng thái tài nguyên theo dạng đầy đủ | Lưu room draft hiện tại |
| `DELETE` | Xóa | Xóa media hoặc room scene |

**HTTPS** là HTTP được mã hóa bằng TLS. HTTPS ngăn người đứng giữa đọc token, mật khẩu và dữ liệu đơn hàng khi truyền trên mạng. HTTPS không tự ngăn XSS, SQL injection hay sai phân quyền.

### 2.3 API

**API** là giao diện cho phần mềm giao tiếp với phần mềm. API định nghĩa endpoint, request, response, mã lỗi và quy tắc quyền.

Ví dụ:

```http
GET /api/products?filter[category]=phong-khach
Authorization: Bearer <token nếu endpoint yêu cầu>
```

API contract là lời hứa giữa FE và BE. Đổi tên field hoặc đổi cấu trúc response có thể làm FE hỏng dù BE vẫn chạy.

### 2.4 REST API

**REST** là phong cách thiết kế API xoay quanh tài nguyên và HTTP. Nestify dùng URL như `/products`, `/orders/{id}`, `/room-scenes/{id}` và HTTP method để diễn tả hành động.

Nestify là REST-oriented chứ không tuyệt đối thuần REST. Các endpoint operation như `/orders/{id}/cancel` hay `/payment/reconcile` được dùng khi hành động có nghiệp vụ rõ hơn một CRUD thông thường.

### 2.5 JSON và JSON envelope

**JSON** là định dạng text biểu diễn object, array, số, chuỗi, boolean và `null`.

Nestify bọc response thành envelope thống nhất:

```json
{
  "data": { "id": 10, "name": "Sofa" }
}
```

Lỗi có dạng:

```json
{
  "error": {
    "code": "VALIDATION_FAILED",
    "message": "Dữ liệu không hợp lệ.",
    "details": { "fields": { "email": ["Email không hợp lệ."] } }
  }
}
```

`code` dành cho logic chương trình; `message` dành cho người dùng; `details` cung cấp ngữ cảnh có cấu trúc.

### 2.6 HTTP status code

| Mã | Ý nghĩa | Ví dụ |
|---|---|---|
| `200` | Thành công | Lấy/sửa dữ liệu thành công |
| `201` | Đã tạo | Tạo order/review thành công |
| `401` | Chưa xác thực | Thiếu hoặc sai token |
| `403` | Đã xác thực nhưng không có quyền | Customer gọi API admin |
| `404` | Không tìm thấy | Product slug không tồn tại |
| `409` | Xung đột trạng thái | Hết tồn kho, đơn đã thanh toán |
| `422` | Dữ liệu/nghiệp vụ không hợp lệ | Form sai, voucher không áp dụng |
| `429` | Quá nhiều request | Vượt rate limit |
| `500` | Lỗi server không dự kiến | Bug hoặc dependency lỗi chưa xử lý |
| `503` | Dịch vụ tạm thời không sẵn sàng | Upload provider gặp sự cố |

`401` khác `403`: `401` là chưa chứng minh danh tính; `403` là đã biết người gọi nhưng họ không được phép.

### 2.7 Serialization và API Resource

**Serialization** là chuyển object trong ứng dụng thành dữ liệu gửi qua API. Laravel API Resource kiểm soát field nào được xuất ra.

Nestify dùng Resource để giữ response ổn định và che dữ liệu nội bộ. Ví dụ `cloudinary_id`/public ID là định danh vận hành để xóa tài nguyên, không được serialize cho client.

### 2.8 Pagination, offset và cursor

**Pagination** chia tập dữ liệu lớn thành nhiều trang.

- **Offset pagination:** trang 1, 2, 3; dễ nhảy trang nhưng dữ liệu có thể dịch chuyển khi có record mới.
- **Cursor pagination:** server trả con trỏ của phần tử cuối; client dùng nó để lấy tiếp. Ổn định và hiệu quả hơn cho infinite scroll.

Nestify dùng cursor cho danh sách sản phẩm/review và offset ở các nơi cần tổng số trang rõ ràng.

### 2.9 Idempotency

Một operation **idempotent** nếu gọi lại cùng ý định không tạo thêm side effect ngoài dự kiến. `GET` thường idempotent; tạo đơn bằng `POST` thì không tự nhiên idempotent.

Nestify dùng idempotency key khi checkout. Nếu mạng mất response và FE gửi lại, BE nhận ra cùng yêu cầu, trả đơn cũ thay vì tạo hai đơn. DB uniqueness và transaction là chốt cuối; disable nút ở FE chỉ hỗ trợ UX.

### 2.10 Webhook

**Webhook** là request do dịch vụ ngoài chủ động gọi về hệ thống khi có sự kiện. PayOS gọi webhook khi trạng thái thanh toán thay đổi.

Webhook không phải request từ người dùng, nên không dùng Sanctum. Backend phải xác minh chữ ký, chống giả mạo và xử lý việc webhook có thể gửi trùng hoặc đến sai thứ tự.

---

## 3. Backend: PHP và Laravel

### 3.1 PHP

**PHP** là ngôn ngữ chạy phía server. Code Backend Nestify dùng PHP 8.3+ và chạy qua PHP-FPM trong container.

PHP nhận request qua Laravel, thực thi logic, truy vấn DB và sinh response. PHP không chạy trong trình duyệt của khách hàng.

### 3.2 Laravel

**Laravel** là web framework PHP. Framework cung cấp cấu trúc và thư viện chuẩn cho routing, middleware, validation, ORM, migration, queue, cache, notification, test và nhiều phần khác.

Trong Nestify, Laravel là lõi của API. Nó không render giao diện storefront; React ở repo FE làm việc đó.

### 3.3 Framework và Library khác nhau thế nào?

**Library** là công cụ mà code chủ động gọi. **Framework** cung cấp vòng đời ứng dụng và gọi code của ta tại điểm quy định—thường gọi là inversion of control.

Ví dụ: code gọi Cloudinary SDK là dùng library. Laravel nhận HTTP request rồi gọi Controller theo route là framework điều phối code.

### 3.4 MVC

**MVC** viết tắt của Model–View–Controller:

- Model: dữ liệu và quan hệ.
- View: giao diện HTML.
- Controller: nhận request và điều phối.

Nestify Backend là API nên gần như không dùng View cho storefront. Kiến trúc thực tế là `Route → Middleware → FormRequest → Controller → Service/Action → Model → Resource`.

### 3.5 Route

**Route** ánh xạ method + URL tới Controller và middleware.

Ví dụ route admin có thể gắn cả `auth:sanctum` và `check.permission:manage_products`. Request phải qua mọi lớp gate trước khi tới Controller.

### 3.6 Middleware

**Middleware** là lớp chạy trước hoặc sau Controller. Nó phù hợp cho concern dùng chung như xác thực, CORS, rate limit, quyền và ghi request ID.

Middleware không nên chứa toàn bộ nghiệp vụ. Ví dụ quyền truy cập chung nằm ở middleware, nhưng kiểm tra đơn có thuộc user và có được hủy ở trạng thái hiện tại hay không vẫn thuộc service/policy nghiệp vụ.

### 3.7 Controller

**Controller** nhận request đã qua middleware, gọi lớp nghiệp vụ và trả response. Controller nên mỏng: không nhồi query phức tạp và transaction dài vào đây.

### 3.8 Service và Action

**Service** gom một nhóm use case của domain, ví dụ `OrderService`, `ProductService`. **Action** thường đại diện một thao tác nhỏ, tập trung và tái sử dụng được, ví dụ reserve inventory hoặc snapshot order.

Đây là convention kiến trúc của Nestify, không phải Laravel bắt buộc.

### 3.9 Dependency Injection và Service Container

**Dependency Injection (DI)** là truyền dependency từ bên ngoài thay vì tự `new` bên trong class. **Service Container** của Laravel biết cách tạo object và nối dependency.

DI giúp thay implementation và test bằng fake/mock. Ví dụ PaymentService có thể dùng PayOS gateway thật trong production và fake gateway trong test.

### 3.10 Eloquent ORM

**ORM** ánh xạ bảng/row DB thành class/object. **Eloquent** là ORM của Laravel.

Ví dụ `Product::active()->with('variants')->get()` tạo SQL tương ứng và trả collection Product. ORM tăng khả năng đọc nhưng không loại bỏ nhu cầu hiểu SQL, index, N+1 và transaction.

### 3.11 Relationship

Relationship mô tả quan hệ giữa model:

- `belongsTo`: sản phẩm thuộc một danh mục.
- `hasMany`: danh mục có nhiều sản phẩm.
- `belongsToMany`: role có nhiều permission và permission thuộc nhiều role.

`with(...)` là eager loading, dùng để nạp quan hệ trước và tránh N+1 query.

### 3.12 N+1 Query

N+1 xảy ra khi lấy N record bằng một query rồi mỗi record lại phát sinh một query quan hệ. Tổng cộng thành 1 + N query.

Nestify dùng eager loading như `with(['category', 'variants', 'media'])` để gom truy vấn. N+1 làm API chậm nhanh chóng khi danh sách lớn.

### 3.13 Migration

**Migration** là code mô tả thay đổi schema DB có thứ tự và có thể triển khai lại. Ví dụ tạo bảng, thêm cột, index hoặc constraint.

Migration production của Nestify chạy trong release pipeline. Migration mới phải backward-compatible và idempotent theo quy ước dự án; không tự sửa trực tiếp DB production.

### 3.14 Seeder và Factory

- **Seeder:** tạo dữ liệu nền/dữ liệu mẫu có chủ đích.
- **Factory:** sinh model hợp lệ, thường dùng trong test.

Factory giúp test tập trung vào điều kiện cần kiểm tra thay vì lặp lại mọi field.

### 3.15 FormRequest và Validation

**Validation** kiểm tra shape và quy tắc đầu vào: bắt buộc, kiểu dữ liệu, độ dài, enum, tồn tại trong DB.

Laravel FormRequest gom validation và authorization gần endpoint. Validation không thay thế nghiệp vụ phức tạp; ví dụ `quantity` là số dương chưa chứng minh còn đủ tồn kho.

### 3.16 Exception

**Exception** biểu diễn luồng lỗi không thể tiếp tục bình thường. Nestify dùng exception domain như insufficient stock hoặc duplicate review, sau đó chuyển thành status code và error envelope ổn định.

Không nên trả raw stack trace cho client vì vừa khó hiểu vừa có thể lộ chi tiết hệ thống.

### 3.17 Observer và Event/Listener

- **Observer:** theo dõi lifecycle của model như created/updated.
- **Event:** mô tả một việc đã xảy ra.
- **Listener:** phản ứng với event.

Ví dụ thay đổi product/review có thể sinh outbox event để đồng bộ embedding; hủy order có thể phát event gửi thông báo.

### 3.18 Queue và Job

**Queue** là hàng đợi công việc chạy nền. **Job** là đơn vị công việc trong queue.

Việc chậm hoặc có thể retry như gửi email, tạo SEO draft và xử lý embedding không nên giữ HTTP request mở quá lâu. Nestify hiện dùng database queue trên PostgreSQL; Redis không phải queue driver chính.

### 3.19 Scheduler và Cron

**Scheduler** định nghĩa công việc định kỳ trong Laravel. **Cron** hoặc tiến trình tương đương kích hoạt scheduler theo nhịp.

Ví dụ: release reservation hết hạn, reconcile payment cũ, drain outbox. Scheduler không tự chạy chỉ vì code đã khai báo; production cần process/cron gọi nó.

### 3.20 Notification và Mail

Laravel Notification trừu tượng hóa việc gửi thông báo qua mail hoặc channel khác. Local dùng Mailpit để nhận email giả; provider production là cấu hình triển khai.

### 3.21 Artisan, Composer, Pint và PHPUnit

- **Artisan:** CLI của Laravel, ví dụ migrate, test, queue worker.
- **Composer:** package manager và autoloader của PHP.
- **Pint:** formatter/code-style fixer cho PHP.
- **PHPUnit:** test framework; suite Nestify dùng test class PHPUnit/Laravel.

---

## 4. Xác thực, phân quyền và bảo mật

### 4.1 Authentication và Authorization

- **Authentication (xác thực):** bạn là ai?
- **Authorization (phân quyền):** bạn được làm gì?

Sanctum giải quyết xác thực token. RBAC/permission middleware giải quyết quyền. Đăng nhập thành công không có nghĩa được phép vào admin.

### 4.2 Laravel Sanctum

**Laravel Sanctum** là package xác thực nhẹ cho SPA, mobile app và personal access token.

Nestify dùng personal access token:

1. User gửi email/password.
2. BE xác minh và tạo token Sanctum có TTL 30 ngày.
3. FE lưu token trong Zustand persisted storage.
4. Axios gắn `Authorization: Bearer <token>` vào request.
5. Middleware `auth:sanctum` tra token và gắn user vào request.

Sanctum dùng để biết request thuộc user nào. Nó không tự quyết định user có permission `manage_orders`, không tự xác minh email và không thay HTTPS.

### 4.3 Bearer Token

**Bearer token** là credential mà người sở hữu có thể dùng để truy cập—“bearer” nghĩa là ai cầm token thì được coi là chủ thể tương ứng.

Vì vậy token phải được bảo vệ như mật khẩu phiên. Không ghi token vào log, URL hoặc error message. Nếu XSS đọc được local storage, attacker có thể lấy token; đây là lý do phòng XSS rất quan trọng với cách lưu hiện tại.

### 4.4 Session và Cookie

**Session** là trạng thái đăng nhập phía server, thường được liên kết bằng cookie. **Cookie** là dữ liệu trình duyệt tự gửi theo domain/path phù hợp.

Nestify API hiện dùng Bearer token cho FE, không dựa vào cookie session cho luồng chính. Do đó CSRF không phải mối đe dọa trung tâm như app cookie-based, nhưng CORS, XSS và bảo vệ token vẫn cần thiết.

### 4.5 TTL

**TTL (Time To Live)** là thời gian một dữ liệu/credential còn hợp lệ trước khi hết hạn.

Ví dụ Nestify:

- Token đăng nhập Sanctum: 30 ngày.
- Access token Vertex được cache khoảng 50 phút.
- Staging token cho model 3D: 30 phút.
- Cache/query ở FE có `staleTime`—liên quan nhưng không hoàn toàn giống TTL tuyệt đối.

TTL giảm thời gian rủi ro và tránh dữ liệu tạm tồn tại vĩnh viễn. TTL không có nghĩa dữ liệu tự được cleanup nếu storage cần một worker riêng để xóa.

### 4.6 RBAC

**RBAC (Role-Based Access Control)** là phân quyền dựa trên vai trò.

Mô hình Nestify:

```text
User ── nhiều-nhiều ── Role ── nhiều-nhiều ── Permission
```

Ví dụ role `order_staff` có `manage_orders`; role khác có `manage_products`. Middleware `check.permission:*` chặn endpoint admin. `super_admin` được xử lý để có toàn bộ permission.

FE dùng permissions để ẩn nav và bảo vệ route cho UX. BE mới là security boundary. Preview role ở FE chỉ mô phỏng giao diện, không thay quyền thật trên server.

### 4.7 Role và Permission

- **Role:** nhóm trách nhiệm, dễ gán cho user.
- **Permission:** hành động cụ thể, ví dụ `refund`, `moderate_reviews`.

Kiểm tra permission thường linh hoạt hơn hard-code role, vì có thể thay tổ hợp quyền mà không sửa mọi endpoint.

### 4.8 Principle of Least Privilege

**Nguyên tắc quyền tối thiểu** yêu cầu mỗi tài khoản/service chỉ có đúng quyền cần thiết. Nhân viên quản lý sản phẩm không mặc nhiên được refund hoặc quản lý user.

### 4.9 CORS

**CORS (Cross-Origin Resource Sharing)** là cơ chế của trình duyệt quyết định JavaScript từ origin A có được đọc response từ origin B hay không.

Origin gồm scheme + host + port. FE Vercel và BE API là hai origin khác nhau, nên BE phải cho phép origin FE, method và header cần thiết—đặc biệt `Authorization`.

Request phức tạp có thể phát sinh **preflight** `OPTIONS`. CORS là chính sách trình duyệt, không phải authentication: curl hoặc server khác không bị CORS chặn. Vì vậy “CORS đã chặn” không thay thế Sanctum/RBAC.

### 4.10 Same-Origin Policy

**Same-Origin Policy** là quy tắc nền của trình duyệt ngăn script tùy ý đọc dữ liệu từ origin khác. CORS là cách server nới quy tắc này có kiểm soát.

### 4.11 XSS

**XSS (Cross-Site Scripting)** xảy ra khi dữ liệu không tin cậy được biến thành JavaScript/HTML có khả năng thực thi trong trang.

Ví dụ nguy hiểm: render mô tả sản phẩm chứa `<script>` hoặc handler như `onerror`. React tự escape text bình thường, nhưng `dangerouslySetInnerHTML` bỏ lớp bảo vệ đó.

Nestify dùng **DOMPurify** để sanitize HTML trước khi render mô tả. Backend cũng phải kiểm soát nguồn dữ liệu; sanitize ở FE là defense-in-depth. XSS đặc biệt nghiêm trọng vì FE đang giữ Bearer token trong persisted browser storage.

### 4.12 Sanitization và Escaping

- **Escaping:** biến ký tự đặc biệt thành text vô hại theo output context.
- **Sanitization:** phân tích nội dung và loại bỏ tag/attribute không được phép.

Rich text cần sanitization theo allow-list. Chuỗi text thông thường nên để React escape, không đưa vào `innerHTML`.

### 4.13 CSRF

**CSRF (Cross-Site Request Forgery)** dụ trình duyệt đã đăng nhập tự gửi request ngoài ý muốn, thường lợi dụng cookie được gửi tự động.

Bearer token trong header không tự được trình duyệt gắn từ một site lạ, nên luồng API token của Nestify ít phơi nhiễm CSRF hơn cookie auth. Nếu chuyển sang Sanctum cookie SPA mode, phải cấu hình CSRF cookie và stateful domains đúng cách.

### 4.14 SQL Injection

**SQL injection** xảy ra khi input được ghép vào SQL như code. Eloquent/query binding giảm rủi ro bằng parameter binding.

Raw SQL vẫn phải dùng placeholder/binding. Không nối trực tiếp search term hoặc sort field. Sort field nên map qua allow-list vì tên cột thường không bind giống value.

### 4.15 SSRF

**SSRF (Server-Side Request Forgery)** xảy ra khi attacker khiến server gọi URL tùy ý, có thể truy cập mạng nội bộ hoặc metadata service.

Nestify có luồng BE fetch ảnh để gửi Gemini, nên chỉ cho HTTPS và allow-list host Cloudinary. Chỉ kiểm tra đuôi file hoặc tin URL client gửi là chưa đủ.

### 4.16 Rate Limiting và Throttling

**Rate limit** giới hạn số request trong một khoảng thời gian. Laravel gọi middleware này là `throttle`.

Nestify áp limit chặt cho login, resend verification, AI chat, payment session và room draft. Mục tiêu là chống brute force, abuse, chi phí AI và request lặp. Rate limit không thay authorization và không đảm bảo transaction consistency.

### 4.17 Brute Force và Credential Stuffing

- **Brute force:** thử nhiều mật khẩu cho một tài khoản.
- **Credential stuffing:** dùng email/mật khẩu rò rỉ từ hệ thống khác.

Rate limit, mật khẩu mạnh, phản hồi đăng nhập không tiết lộ email tồn tại và theo dõi log giúp giảm rủi ro.

### 4.18 Hashing, Encryption và HMAC

- **Hashing:** một chiều; dùng lưu mật khẩu.
- **Encryption:** hai chiều bằng key; dùng khi cần giải mã dữ liệu.
- **HMAC:** chữ ký xác thực tính toàn vẹn và nguồn gốc bằng secret key.

PayOS dùng HMAC-SHA256 cho signature. So sánh signature nên dùng hàm constant-time để giảm timing attack.

### 4.19 Validation không phải Sanitization

Validation trả lời “dữ liệu có đúng shape/quy tắc không?”. Sanitization trả lời “nội dung này có an toàn để đưa vào context HTML không?”. Một chuỗi body dài dưới 5.000 ký tự vẫn có thể chứa XSS.

### 4.20 Audit Log

**Audit log** ghi ai làm gì, khi nào, trên tài nguyên nào và kết quả ra sao. Nó phục vụ truy vết, bảo mật và phản biện nghiệp vụ.

Audit log khác application log: application log thiên về chẩn đoán kỹ thuật; audit log là bằng chứng hành động người dùng/quản trị.

---

## 5. Dữ liệu và PostgreSQL

### 5.1 Database và DBMS

**Database** là dữ liệu có tổ chức. **DBMS** là phần mềm quản lý database. PostgreSQL là DBMS quan hệ mà Nestify dùng.

### 5.2 Relational Database

CSDL quan hệ lưu dữ liệu trong bảng, nối bằng khóa. Ví dụ `orders.user_id` liên kết order với user; `order_items.order_id` liên kết item với order.

### 5.3 Primary Key và Foreign Key

- **Primary key:** định danh duy nhất của row.
- **Foreign key:** tham chiếu row ở bảng khác.

Foreign key bảo vệ tính toàn vẹn tham chiếu. Quy tắc cascade/null khi xóa phải phản ánh đúng nghiệp vụ, không chọn tùy tiện.

### 5.4 Constraint

**Constraint** là quy tắc DB bắt buộc mọi writer tuân theo: unique, not null, check, foreign key.

Ví dụ unique `(product_id, user_id)` chặn hai review cho cùng sản phẩm ngay cả khi hai request chạy đồng thời. Validation ở app cho lỗi đẹp; constraint DB là chốt chống race.

### 5.5 Index

**Index** là cấu trúc phụ giúp tìm/sort nhanh, đổi lại tốn dung lượng và chi phí khi ghi. Không phải cột nào cũng nên index.

Nestify dùng B-tree cho lookup phổ biến, GIN cho JSONB/full-text và HNSW cho vector.

### 5.6 Transaction

**Transaction** gom nhiều thao tác DB thành một đơn vị all-or-nothing. Các tính chất thường được tóm tắt bằng ACID.

Checkout cần transaction vì reserve tồn kho, tạo order, consume voucher và clear cart phải nhất quán. Nếu giữa chừng lỗi, rollback tránh trạng thái nửa vời.

### 5.7 ACID

- **Atomicity:** hoặc tất cả thành công, hoặc không gì được giữ.
- **Consistency:** dữ liệu luôn thỏa invariant/constraint.
- **Isolation:** transaction đồng thời không làm nhau thấy trạng thái sai.
- **Durability:** commit rồi thì dữ liệu tồn tại qua sự cố theo bảo đảm DB.

### 5.8 Race Condition

**Race condition** xảy ra khi kết quả phụ thuộc thứ tự timing của các thao tác đồng thời. Hai người cùng mua item cuối là ví dụ điển hình.

Disable nút FE không ngăn hai thiết bị. Nestify dùng transaction, row lock, atomic update và DB constraint ở BE/DB.

### 5.9 Row Lock và `SELECT ... FOR UPDATE`

Row lock khóa row cho transaction sửa an toàn. `FOR UPDATE` buộc các transaction tranh chấp phải chờ hoặc xử lý theo chiến lược.

`SKIP LOCKED` cho phép worker bỏ qua job đang bị worker khác khóa, hữu ích cho queue/outbox.

### 5.10 Deadlock

**Deadlock** xảy ra khi transaction A chờ lock của B trong khi B chờ A. Giảm bằng thứ tự lock nhất quán, transaction ngắn và retry lỗi deadlock phù hợp.

### 5.11 JSON và JSONB

PostgreSQL `JSONB` lưu JSON dạng nhị phân đã chuẩn hóa, hỗ trợ query/index tốt. Nestify dùng cho attributes và variant options linh hoạt.

JSONB object không bảo toàn thứ tự key. Không dùng thứ tự key để định danh tổ hợp variant; Nestify tạo signature canonical theo option order.

### 5.12 Full-text Search, `tsvector` và GIN

**Full-text search** tìm theo token/ngôn ngữ tốt hơn `LIKE '%...%'`. PostgreSQL chuyển nội dung thành `tsvector`, query thành `tsquery`, và GIN index tăng tốc.

Nestify dùng `websearch_to_tsquery` để nhận chuỗi người dùng an toàn hơn cú pháp query thô.

### 5.13 pgvector

**pgvector** là extension PostgreSQL thêm kiểu vector và phép đo độ tương đồng. Nestify lưu embedding 1.536 chiều trong cột `vector(1536)`.

pgvector không phải AI model. Nó chỉ lưu và tìm vector; Gemini tạo embedding.

### 5.14 Embedding

**Embedding** là mảng số biểu diễn ý nghĩa của nội dung. Nội dung có nghĩa gần nhau thường có vector gần nhau.

Nestify tạo embedding cho product/review đã duyệt, rồi tìm các đoạn liên quan với câu hỏi khách hàng để cấp context cho chatbot.

### 5.15 Vector Similarity

Độ gần vector có thể đo bằng cosine distance, inner product hoặc Euclidean distance. Chọn metric phải nhất quán giữa cách model sinh vector, index và query.

### 5.16 HNSW

**HNSW** là index approximate nearest neighbor theo cấu trúc graph nhiều tầng. Nó tìm vector gần nhanh hơn scan toàn bảng, đổi lại tốn RAM/dung lượng và kết quả là xấp xỉ.

### 5.17 Denormalization

**Denormalization** lưu dữ liệu dẫn xuất để đọc nhanh hơn. Ví dụ `products.min_price` giúp sort bằng cursor mà không aggregate variants mỗi request.

Đánh đổi là phải giữ dữ liệu dẫn xuất đồng bộ, thường qua observer/service và test.

### 5.18 Snapshot Data

**Snapshot** sao chép dữ liệu tại thời điểm giao dịch để lịch sử không đổi theo dữ liệu nguồn.

Order item giữ tên, SKU, giá, thumbnail và slug lúc mua. Sau này admin đổi tên/giá product thì hóa đơn cũ vẫn phản ánh quyết định ban đầu.

### 5.19 Soft Delete và Hard Delete

- **Soft delete:** đánh dấu đã xóa nhưng giữ row.
- **Hard delete:** xóa thật.

Chọn cách nào phụ thuộc audit, quan hệ và quyền riêng tư. Media còn được nhiều nơi dùng không được hard-delete chỉ vì gỡ khỏi một product.

---

## 6. Cache, Redis, Queue và tính nhất quán

### 6.1 Cache

**Cache** lưu tạm kết quả để lần sau đọc nhanh hơn hoặc giảm call dịch vụ ngoài. Cache không phải nguồn sự thật nếu dữ liệu gốc vẫn nằm ở DB/provider.

Cache cần key, TTL và chiến lược invalidation. “Cache nhanh” nhưng sai hoặc không bao giờ invalidated có thể nguy hiểm hơn không cache.

### 6.2 Redis

**Redis** là kho key-value trong bộ nhớ, hỗ trợ TTL, counter, set, lock, pub/sub và nhiều cấu trúc khác.

Trong hạ tầng Nestify có Redis 7 và health check. Laravel hỗ trợ dùng Redis cho cache/lock tùy `CACHE_STORE`; tuy nhiên cấu hình mặc định trong `config/cache.php` là database nếu môi trường không override. Queue chính hiện là database queue, không phải Redis queue.

Điểm cần nói chính xác: “có Redis service” không đồng nghĩa mọi cache/session/queue chắc chắn đang chạy bằng Redis; phải xem biến môi trường deployment.

### 6.3 Cache Hit và Cache Miss

- **Hit:** key tồn tại, lấy kết quả cache.
- **Miss:** không có/hết hạn, phải tính hoặc fetch lại.

`Cache::remember(key, ttl, callback)` trả cache khi hit; khi miss chạy callback và lưu kết quả.

### 6.4 Cache Invalidation

**Invalidation** làm cache cũ hết hiệu lực sau mutation. Đây là phần khó nhất của cache.

FE dùng TanStack Query invalidation sau khi tạo/hủy/sửa. BE có TTL hoặc xóa key tương ứng. TTL chỉ giới hạn độ cũ tối đa, không thay invalidation khi cần dữ liệu ngay lập tức.

### 6.5 Distributed Lock

**Distributed lock** phối hợp nhiều process/máy qua một storage chung như Redis hoặc DB. Nó khác mutex chỉ có tác dụng trong một process.

Lock cần TTL để tránh khóa vĩnh viễn nếu worker chết, nhưng TTL quá ngắn có thể hết hạn khi job vẫn chạy.

### 6.6 Queue Worker

**Worker** là process liên tục lấy job và thực thi. Đưa job vào queue chưa có nghĩa job sẽ chạy nếu worker không hoạt động.

Worker cần timeout, retry, backoff, failed-job handling và graceful restart khi deploy.

### 6.7 Retry và Backoff

**Retry** thử lại lỗi tạm thời. **Backoff** tăng khoảng chờ giữa các lần thử để tránh dồn tải.

Không retry mù mọi lỗi. Validation sai hoặc permission denied là permanent; timeout, 429 hoặc provider 503 có thể transient.

### 6.8 Outbox Pattern

**Outbox Pattern** ghi “sự kiện cần gửi/xử lý” vào cùng transaction với dữ liệu nghiệp vụ. Worker xử lý outbox sau.

Nestify dùng outbox để đồng bộ embedding product/review. Nếu update product commit thì outbox cũng tồn tại; tránh trường hợp DB đã đổi nhưng event bị mất giữa hai hệ thống.

Outbox thường cung cấp at-least-once, nên consumer phải idempotent.

### 6.9 Eventual Consistency

**Eventual consistency** nghĩa là các bản biểu diễn có thể lệch trong một khoảng ngắn nhưng cuối cùng hội tụ.

Ví dụ product vừa sửa đã đúng trong DB/API, nhưng vector chatbot chỉ cập nhật sau khi outbox worker chạy. UI phải tránh hứa “AI biết ngay lập tức”.

---

## 7. Frontend: JavaScript, React và hệ sinh thái

### 7.1 JavaScript và ECMAScript Module

JavaScript là ngôn ngữ chạy trong trình duyệt. Nestify FE dùng plain JavaScript/JSX, không dùng TypeScript.

`import`/`export` là ECMAScript Modules; `package.json` khai báo `type: module`.

### 7.2 SPA

**SPA (Single-Page Application)** tải một shell HTML rồi JavaScript thay nội dung khi điều hướng, thay vì server trả trang HTML hoàn chỉnh cho mỗi URL.

Nestify React là SPA. Ưu điểm là tương tác mượt và state client linh hoạt; nhược điểm gồm SEO/prerender, bundle, loading/error state và phụ thuộc JavaScript.

### 7.3 React

**React** là library xây UI theo component và state. Khi props/state thay đổi, React tính lại cây UI và cập nhật DOM cần thiết.

React không tự cung cấp router, API cache hay global state; Nestify ghép React Router, TanStack Query và Zustand.

### 7.4 Component

**Component** là đơn vị UI tái sử dụng nhận props và trả JSX. Component nên có trách nhiệm rõ ràng.

Page Nestify giữ mỏng, compose component và feature hooks; không gọi Axios trực tiếp từ page theo convention.

### 7.5 JSX

**JSX** là cú pháp gần HTML trong JavaScript, được Vite/Babel transform thành lời gọi React. JSX không phải HTML string; React escape giá trị text mặc định.

### 7.6 Props và State

- **Props:** dữ liệu cha truyền xuống, component con không sửa trực tiếp.
- **State:** dữ liệu thay đổi theo thời gian và làm component render lại.

Không đưa mọi thứ vào global state. State form ngắn hạn có thể local; server data thuộc TanStack Query; auth thuộc Zustand.

### 7.7 Hook

**Hook** là hàm React bắt đầu bằng `use`, cho phép component dùng state, effect, context hoặc logic tái sử dụng.

Rules of Hooks yêu cầu gọi hook ở top level và thứ tự ổn định. Không gọi hook trong `if`, vòng lặp hoặc callback tùy ý.

### 7.8 `useEffect`

`useEffect` đồng bộ component với hệ thống bên ngoài sau render: event listener, timer, imperative API.

Không dùng `useEffect + fetch` cho server state nếu TanStack Query đã giải quyết cache, retry và race. Effect cần cleanup nếu đăng ký listener hoặc resource.

### 7.9 Virtual DOM và Reconciliation

React giữ biểu diễn UI trong bộ nhớ và **reconciliation** để xác định thay đổi DOM. `key` ổn định giúp React nhận diện item trong list.

Dùng array index làm key có thể gây state gắn sai item khi reorder.

### 7.10 React Router

**React Router** ánh xạ URL phía client tới page component mà không full reload. Nestify dùng route guard như `ProtectedRoute`, `AdminRoute`, `RequirePermission`.

Guard FE chỉ điều hướng/UX; API vẫn phải kiểm tra token và permission.

### 7.11 Axios

**Axios** là HTTP client. Nestify có một `apiClient` dùng interceptor để:

- Gắn Bearer token.
- Trả thẳng `response.data`.
- Chuẩn hóa lỗi thành `ApiError`.
- Logout và clear query cache khi nhận 401 phù hợp.

### 7.12 Interceptor

**Interceptor** chặn request/response chung trước khi tới code gọi. Nó phù hợp cho auth header và normalization, nhưng cần tránh side effect bất ngờ hoặc vòng lặp retry vô hạn.

### 7.13 TanStack Query

**TanStack Query** quản lý server state ở client: fetch, cache, stale state, retry, deduplication, pagination và invalidation.

Nó không thay Backend cache và không phải global state cho mọi thứ. Query cache mất/refresh được; nguồn sự thật vẫn là server.

### 7.14 Query Key

**Query key** định danh một cache entry. Ví dụ `['products', filters]`. Mọi input làm response khác phải xuất hiện trong key, nếu không có thể hiển thị dữ liệu của bộ lọc cũ.

### 7.15 `staleTime` và `gcTime`

- **staleTime:** trong bao lâu dữ liệu được coi là còn mới; hết thời gian không có nghĩa bị xóa ngay.
- **gcTime:** query không còn observer được giữ trong cache bao lâu trước garbage collection.

Đây không hoàn toàn là TTL server. Stale query có thể vẫn hiển thị trong khi refetch.

### 7.16 Mutation và Invalidation

**Mutation** là thao tác làm đổi server state. Sau success, Nestify invalidate query liên quan để fetch dữ liệu đúng.

**Optimistic update** cập nhật UI trước khi server trả lời và rollback nếu lỗi. Nestify ưu tiên chờ server cho nghiệp vụ tiền/tồn kho để tránh rollback phức tạp.

### 7.17 Zustand

**Zustand** là state manager nhẹ cho client state. Nestify dùng cho auth và một số UI state.

Middleware `persist` lưu auth qua reload. Server data không nên copy vào Zustand vì sẽ tạo hai cache phải đồng bộ.

### 7.18 React Hook Form và Yup

- **React Hook Form:** quản lý form hiệu quả, giảm render và chuẩn hóa submit/error.
- **Yup:** khai báo validation schema phía FE.

Validation FE cho phản hồi nhanh nhưng không đáng tin về bảo mật—client có thể bỏ qua nó. BE vẫn validate toàn bộ request.

### 7.19 Tailwind CSS

**Tailwind CSS** là utility-first CSS framework. Nestify dùng Tailwind v4 và semantic token như `bg-surface`, `text-foreground`, `border-border`.

Semantic token diễn tả vai trò thay vì màu cụ thể, giúp theme và Design DNA nhất quán. Không hard-code hex trong component storefront.

### 7.20 Design Token

**Design token** là tên chuẩn cho quyết định thiết kế: màu, font, radius, spacing, motion. `foreground` nói vai trò rõ hơn `gray-900`.

Token không chỉ để “đổi theme”; nó tạo vocabulary thống nhất giữa thiết kế và code.

### 7.21 Radix UI

**Radix UI** cung cấp primitive headless, accessible cho dialog, tabs, toast… “Headless” nghĩa là quản lý behavior/accessibility nhưng không ép giao diện.

### 7.22 DOMPurify

**DOMPurify** là sanitizer HTML phía client. Nestify dùng trước khi render mô tả rich text bằng `dangerouslySetInnerHTML`.

DOMPurify không làm mọi URL ngoài hệ thống an toàn và không thay CSP/server validation; nó tập trung loại payload XSS trong markup.

### 7.23 TipTap

**TipTap** là rich-text editor dựa trên ProseMirror. Admin dùng để soạn mô tả có cấu trúc và chèn ảnh.

Editor output là HTML/dữ liệu không nên được tin tuyệt đối chỉ vì do admin tạo; account admin vẫn có thể bị chiếm hoặc payload đi thẳng API.

### 7.24 Vite

**Vite** là dev server và build tool cho FE. Dev dùng native ESM/HMR nhanh; production build bundle và tối ưu asset.

Biến môi trường expose cho FE phải có prefix phù hợp và được coi là public. Không đặt secret PayOS/Gemini trong bundle Vite.

### 7.25 Vitest và React Testing Library

- **Vitest:** test runner tương thích hệ sinh thái Vite.
- **React Testing Library:** test UI theo cách người dùng tìm và tương tác, ưu tiên role/label/text.
- **jsdom:** mô phỏng DOM trong Node, không phải trình duyệt/WebGL thật.

Unit/component test không thay kiểm tra runtime thực trên mobile, WebGL và redirect thanh toán.

### 7.26 ESLint

**ESLint** phân tích tĩnh JavaScript để bắt lỗi và vi phạm convention. Lint pass không chứng minh logic đúng; test và review vẫn cần thiết.

### 7.27 Accessibility (a11y)

**Accessibility** là khả năng dùng sản phẩm bởi người có nhiều nhu cầu khác nhau. `a11y` viết tắt vì có 11 ký tự giữa a và y.

Nestify cần semantic HTML, label, keyboard navigation, focus-visible, contrast, live region và touch target phù hợp. ARIA không sửa được cấu trúc HTML sai; ưu tiên element native.

### 7.28 Responsive Design

**Responsive design** cho UI thích ứng kích thước và capability. Room Planner còn phải kiểm tra WebGL, không chỉ chiều rộng màn hình.

---

## 8. Three.js, React Three Fiber và đồ họa 3D

### 8.1 WebGL

**WebGL** là API trình duyệt để vẽ đồ họa 2D/3D bằng GPU qua canvas. Nó ở mức thấp: buffer, shader, matrix và draw call.

Không phải thiết bị/trình duyệt nào cũng hỗ trợ ổn định. Nestify kiểm tra capability trước khi mở Room Planner và có fallback về trang sản phẩm.

### 8.2 Three.js

**Three.js** là thư viện JavaScript trừu tượng hóa WebGL thành scene, camera, light, geometry, material và renderer.

Trong Nestify, Three.js là nền tảng của Room Planner: tải model nội thất, đặt chúng trong phòng, điều khiển camera và render canvas 3D. Three.js không phải engine CAD và không tự bảo đảm kích thước model đúng.

### 8.3 React Three Fiber

**React Three Fiber (R3F)** là React renderer cho Three.js. Nó cho phép khai báo scene bằng component JSX và dùng lifecycle/state React.

R3F không thay Three.js; nó điều phối object Three.js theo cách React. Phiên bản R3F phải tương thích React và Three.js.

### 8.4 Drei

**Drei** là bộ helper cho React Three Fiber: controls, loader, environment và utility thường dùng. Nó giảm boilerplate nhưng không phải renderer riêng.

### 8.5 Scene, Camera và Renderer

- **Scene:** cây object 3D.
- **Camera:** góc nhìn và phép chiếu.
- **Renderer:** biến scene + camera thành pixel trên canvas.

Không có camera thì scene tồn tại nhưng không biết nhìn từ đâu; không có light thì material phụ thuộc ánh sáng có thể tối đen.

### 8.6 Geometry, Material và Mesh

- **Geometry:** hình dạng/đỉnh.
- **Material:** cách bề mặt phản ứng với ánh sáng/màu/texture.
- **Mesh:** geometry kết hợp material thành object render được.

### 8.7 Coordinate System, Axis và Unit

Model 3D dùng trục X/Y/Z, nhưng nguồn model có thể quy ước width/height/depth khác nhau và unit không thống nhất.

Nestify có workflow đo bounds, map semantic dimension sang axis, nhập một kích thước tham chiếu rồi bake uniform scale. Không chỉ set CSS hoặc scale tạm ở FE vì model lưu cần nhất quán về sau.

### 8.8 Bounding Box

**Bounding box** là hộp nhỏ nhất bao quanh object theo trục. Nó giúp đo kích thước xấp xỉ, căn sàn, collision và camera framing.

Bounds không hiểu ngữ nghĩa—trục lớn nhất không phải lúc nào cũng là width; admin cần xác nhận mapping.

### 8.9 GLTF và GLB

**glTF** là định dạng truyền tải scene/model 3D. **GLB** là bản binary đóng JSON, buffer và thường cả texture vào một file.

Nestify dùng GLB cho model nội thất. File upload được staging, đo, preview scale, rồi bake thành immutable output.

### 8.10 Texture và PBR

**Texture** là ảnh/dữ liệu phủ lên bề mặt. **PBR (Physically Based Rendering)** mô phỏng vật liệu theo các thuộc tính như base color, metalness, roughness và normal.

Texture quá lớn làm tăng tải mạng/GPU. Model đúng kích thước nhưng texture nặng vẫn có thể làm Room Planner không dùng được trên mobile.

### 8.11 Raycasting

**Raycasting** bắn một tia từ camera qua vị trí con trỏ để tìm object bị chạm/chọn. Đây là cơ sở cho chọn và kéo nội thất trong scene.

### 8.12 Transform

Transform gồm position, rotation và scale. Với dữ liệu 3D, cần phân biệt transform runtime trong scene và scale đã bake vào file model.

### 8.13 Frame Rate và Draw Call

- **FPS:** số frame render mỗi giây.
- **Draw call:** lần CPU yêu cầu GPU vẽ một batch.

Nhiều object/material/ánh sáng và texture lớn làm giảm hiệu năng. React re-render không kiểm soát cũng có thể ảnh hưởng scene dù bottleneck chính thường ở GPU/draw call.

### 8.14 Canvas Capture và Preview

Nestify chụp canvas planner thành ảnh preview để lưu cùng room scene. Capture có thể thất bại do canvas/context/cross-origin texture, nên luồng lưu phòng không nên mất toàn bộ chỉ vì preview không tạo được.

### 8.15 Error Boundary và Capability Detection

**Capability detection** kiểm tra trước xem WebGL có dùng được. **Error Boundary** phục hồi khi component React đã throw trong lúc render.

Hai lớp bổ sung nhau: detection tránh khởi tạo trên thiết bị không hỗ trợ; boundary xử lý lỗi vẫn xảy ra sau đó.

---

## 9. AI, Gemini và RAG

### 9.1 AI, Machine Learning và Generative AI

- **AI:** phạm trù hệ thống thực hiện nhiệm vụ cần suy luận/nhận biết.
- **Machine Learning:** học pattern từ dữ liệu.
- **Generative AI:** sinh nội dung mới như text hoặc ảnh.

Chatbot và sinh mô tả của Nestify dùng generative AI. Vector search dùng embedding model.

### 9.2 LLM

**LLM (Large Language Model)** là mô hình ngôn ngữ lớn dự đoán token tiếp theo dựa trên context. Nó có thể trả lời trôi chảy nhưng vẫn bịa—hallucination.

### 9.3 Token trong AI

Token AI là đơn vị văn bản model xử lý, khác auth token. Chi phí và context limit thường tính theo token.

### 9.4 Prompt

**Prompt** là instruction và dữ liệu gửi model. Prompt có thể gồm system instruction, context được truy xuất và câu hỏi user.

Không đưa secret vào prompt. Dữ liệu từ user/product cũng phải được coi là không tin cậy đối với prompt injection.

### 9.5 Gemini và Vertex AI

**Gemini** là họ model của Google. **Vertex AI** là nền tảng Google Cloud để truy cập/quản trị model theo project và credential cloud.

Nestify gọi model cho chatbot, embedding và hỗ trợ sinh nội dung. Một số đường dùng access token ADC được cache; model/provider cụ thể phụ thuộc config triển khai.

### 9.6 ADC và OAuth Access Token

**ADC (Application Default Credentials)** là cơ chế thư viện Google tự tìm credential của môi trường. Credential tạo OAuth access token ngắn hạn để gọi Vertex API.

Nestify cache access token khoảng 50 phút để tránh xin token mỗi request. Access token khác API key và khác Sanctum token.

### 9.7 RAG

**RAG (Retrieval-Augmented Generation)** là quy trình tìm dữ liệu liên quan rồi đưa nó vào prompt trước khi LLM trả lời.

```text
Câu hỏi
  → tạo embedding
  → pgvector tìm product/review gần nghĩa
  → dựng context có kiểm soát
  → gửi Gemini
  → trả câu trả lời kèm căn cứ phù hợp
```

RAG giảm hallucination và giúp model biết dữ liệu Nestify mới nhất, nhưng không bảo đảm tuyệt đối đúng. Retrieval kém hoặc context cũ vẫn tạo câu trả lời sai.

### 9.8 Chunking

**Chunking** chia tài liệu dài thành đoạn vừa đủ để embedding/retrieve. Chunk quá lớn làm loãng nghĩa; quá nhỏ làm mất ngữ cảnh.

### 9.9 Similarity Search

Similarity search tìm nội dung gần về nghĩa, không chỉ trùng từ. “Ghế cho phòng nhỏ” có thể tìm sản phẩm mô tả “compact” dù không cùng từ.

### 9.10 Hallucination

**Hallucination** là model tạo thông tin nghe hợp lý nhưng không có căn cứ. Giảm bằng RAG, prompt ràng buộc, citation/context, validation output và không cho model tự quyết nghiệp vụ tiền/quyền.

### 9.11 Prompt Injection

**Prompt injection** là nội dung không tin cậy cố điều khiển model bỏ instruction, lộ dữ liệu hoặc gọi tool sai.

Mô tả/review/user message đưa vào RAG đều là dữ liệu, không phải instruction đáng tin. Phải tách vai trò prompt và không cấp quyền nguy hiểm chỉ dựa vào output LLM.

### 9.12 Temperature

**Temperature** điều chỉnh độ ngẫu nhiên khi sinh. Thấp thường ổn định/chính xác hơn; cao đa dạng hơn. Nó không phải “mức thông minh” và giảm temperature không loại hallucination.

### 9.13 Structured Output

**Structured output** yêu cầu model trả JSON/schema thay vì text tự do. Dù vậy output vẫn phải parse và validate; không tin model chỉ vì response trông giống JSON.

### 9.14 Human in the Loop

**Human in the loop** yêu cầu người kiểm tra trước khi dùng output AI quan trọng. Nestify cho admin xem/sửa draft mô tả và SEO trước khi lưu.

### 9.15 Moderation

Moderation review của Nestify là rule/risk workflow nghiệp vụ, không đồng nghĩa model AI đánh giá cảm xúc. Review verified sạch có thể auto-approve; tín hiệu như link/thông tin liên hệ đưa vào hàng chờ. Điểm thấp không phải lý do kiểm duyệt.

---

## 10. Media, Storage và dịch vụ ngoài

### 10.1 Object Storage

**Object storage** lưu file như object theo key trong bucket, phù hợp ảnh/video/model. Nó khác filesystem truyền thống và database blob.

### 10.2 S3-compatible và R2

**S3-compatible API** là giao diện object storage phổ biến do AWS S3 định hình. Cloudflare R2 hỗ trợ giao diện này.

Nestify dùng R2 cho staging và output GLB immutable qua Flysystem S3 adapter.

### 10.3 Presigned URL

**Presigned URL** là URL tạm thời có chữ ký cho phép một operation giới hạn như PUT/GET mà không lộ secret storage.

Browser upload model thẳng lên storage bằng URL này. URL có TTL và scope; hết hạn hoặc đổi method sẽ không hợp lệ.

### 10.4 Cloudinary

**Cloudinary** là dịch vụ quản lý media, upload, transformation và CDN.

Nestify dùng server-side upload cho gallery/category/preview và signed direct upload cho ảnh rich text. Public ID dùng vận hành xóa/replace không được serialize tùy tiện.

### 10.5 CDN

**CDN** phân phối asset từ điểm gần người dùng và cache ở edge. Nó giảm latency và tải origin nhưng cần cache policy/versioned URL để tránh asset cũ.

### 10.6 Multipart Form Data

`multipart/form-data` là encoding HTTP cho form có file. JSON không phù hợp để nhúng file binary lớn trực tiếp.

### 10.7 MIME Type

**MIME type** mô tả loại nội dung như `image/png` hoặc `model/gltf-binary`. MIME do client khai có thể giả; server cần kiểm tra nội dung/extension/size theo nhiều lớp.

### 10.8 Immutable Asset

Asset **immutable** không bị ghi đè sau khi xác nhận; phiên bản mới dùng key/URL mới. Điều này giúp CDN cache an toàn và tránh scene cũ bất ngờ đổi model.

### 10.9 PayOS

**PayOS** là payment gateway được Nestify tích hợp. Backend tạo payment link, FE redirect user, webhook/reconcile cập nhật trạng thái.

Frontend không tự đánh dấu paid theo URL quay lại. Backend phải xác minh gateway và áp state transition hợp lệ.

### 10.10 Reconciliation

**Reconciliation** đối chiếu trạng thái local với nguồn thanh toán. Nó xử lý trường hợp webhook mất/chậm hoặc client đóng tab sau khi trả tiền.

### 10.11 Redirect và Callback URL

Payment redirect đưa user sang gateway rồi quay về FE. Return URL là tín hiệu UX, không phải bằng chứng thanh toán; gateway API/webhook mới là nguồn xác minh.

### 10.12 Mailpit

**Mailpit** là SMTP server giả cho local, bắt email và hiển thị trong web UI. Nó giúp test mà không gửi mail thật. Mailpit không phải provider production.

---

## 11. Hạ tầng và triển khai

### 11.1 Docker

**Docker** đóng gói ứng dụng và dependency thành image, chạy thành container. Nó giảm “máy tôi chạy được” nhưng không tự giải quyết secret, backup, scaling hay security patch.

### 11.2 Image và Container

- **Image:** mẫu bất biến gồm filesystem và metadata.
- **Container:** instance đang chạy của image với process/network/volume riêng.

Rebuild image mới không tự migrate DB; pipeline Nestify có release step riêng.

### 11.3 Docker Compose

**Docker Compose** mô tả nhiều service local: app, Nginx, PostgreSQL, Redis, Mailpit. Dev overlay mount source code vào container; base/prod tránh bind mount ghi đè code đã bake.

### 11.4 Volume và Bind Mount

- **Volume:** Docker quản lý, phù hợp dữ liệu DB bền vững.
- **Bind mount:** ánh xạ thư mục host vào container, phù hợp source code dev.

Mount sai target có thể che toàn bộ code trong image—một lỗi triển khai quan trọng đã được dự án phòng tránh bằng dev overlay.

### 11.5 Nginx

**Nginx** là web server/reverse proxy. Trong Nestify nó nhận HTTP, phục vụ entry phù hợp và chuyển PHP request tới PHP-FPM.

### 11.6 PHP-FPM

**PHP-FPM** quản lý pool PHP worker cho web server. Nginx không tự chạy PHP; nó chuyển request FastCGI cho FPM.

### 11.7 Environment Variable

**Environment variable** cung cấp config theo môi trường: DB host, API key, app URL. Secret không commit vào repo.

Config FE được bundle vào browser là public dù đặt tên “SECRET”. Secret chỉ được giữ ở server/CI secret store.

### 11.8 Development, Testing, Staging, Production

- **Development:** phát triển local.
- **Testing:** môi trường/test DB cô lập.
- **Staging:** gần production để nghiệm thu.
- **Production:** người dùng thật/dữ liệu thật.

Không chạy migration thử nghiệm hoặc seed phá dữ liệu trực tiếp production.

### 11.9 CI/CD

- **CI:** tự động lint/test/build khi thay đổi code.
- **CD:** đưa artifact đã kiểm tra tới môi trường triển khai.

Pipeline không thay review, nhưng biến kiểm tra lặp lại thành gate ổn định.

### 11.10 Health Check

**Health check** cho biết process/dependency có sẵn sàng. Nestify admin health kiểm tra DB/Redis và Compose có container healthcheck.

“Process sống” khác “hệ thống sẵn sàng”: app chạy nhưng DB không kết nối thì chưa healthy.

### 11.11 Logging

**Logging** ghi sự kiện kỹ thuật/nghiệp vụ để debug và vận hành. Log nên có context/request ID nhưng không chứa password, token, secret, thông tin thẻ hoặc payload nhạy cảm không cần thiết.

### 11.12 Monitoring và Observability

- **Monitoring:** theo dõi metric/check đã biết.
- **Observability:** suy ra trạng thái nội bộ từ log, metric và trace.

Nestify hiện chủ yếu có Laravel logging/Pail và health endpoint; không nên tuyên bố Sentry đã hoạt động khi package chưa có.

### 11.13 Reverse Proxy

Reverse proxy đứng trước app, nhận request và chuyển tới service nội bộ. Nó có thể terminate TLS, thêm header, giới hạn body và cân bằng tải.

### 11.14 Horizontal và Vertical Scaling

- **Vertical:** tăng CPU/RAM một máy.
- **Horizontal:** thêm nhiều instance.

Scale horizontal làm in-memory state cục bộ không còn dùng chung; session/cache/lock cần storage chung và worker/job phải idempotent.

---

## 12. Kiến trúc và các pattern quan trọng

### 12.1 Separation of Concerns

Mỗi lớp có trách nhiệm riêng: route/middleware cho entry gate, request cho validation, controller cho điều phối, service/action cho nghiệp vụ, model cho persistence, resource cho output.

### 12.2 Single Source of Truth

Một loại dữ liệu nên có nguồn sự thật rõ ràng. Server data thuộc Backend/TanStack cache; không copy thêm vào Zustand. Trạng thái paid thuộc PaymentService/DB, không thuộc query parameter return URL.

### 12.3 Defense in Depth

**Defense in depth** dùng nhiều lớp bảo vệ độc lập:

- FE ẩn action không phù hợp.
- BE middleware kiểm tra token/permission.
- Service kiểm tra ownership/state.
- DB constraint/lock bảo vệ invariant.

Một lớp hỏng không làm toàn bộ bảo mật sụp đổ.

### 12.4 Invariant

**Invariant** là điều luôn phải đúng, ví dụ reserved stock không vượt stock, một user chỉ review một product, staff không mua hàng.

Invariant quan trọng phải được enforce ở chokepoint BE và DB nếu biểu diễn được, không chỉ qua UI.

### 12.5 State Machine

**State machine** định nghĩa tập trạng thái và transition hợp lệ. Order không thể nhảy tùy ý từ pending payment sang delivered hoặc từ cancelled trở lại paid.

### 12.6 Adapter và Gateway

Adapter/gateway cô lập API dịch vụ ngoài sau interface nội bộ. PaymentService không nên rải HTTP PayOS ở nhiều controller. Điều này giúp test bằng fake và thay provider dễ hơn.

### 12.7 DTO

**DTO (Data Transfer Object)** là object dữ liệu có shape rõ ràng để chuyển qua lớp. DTO tách request HTTP khỏi service và giảm việc truyền array tùy ý.

### 12.8 Repository Pattern

Repository bọc truy cập dữ liệu sau interface. Nestify chủ yếu dùng Eloquent trực tiếp trong service, không áp repository cho mọi model. Thêm pattern không cần thiết có thể chỉ tạo lớp trung gian không mang giá trị.

### 12.9 Coupling và Cohesion

- **Coupling:** mức phụ thuộc giữa module; thấp thường dễ thay đổi.
- **Cohesion:** mức các phần trong module cùng phục vụ một trách nhiệm; cao thường tốt.

### 12.10 Synchronous và Asynchronous

- **Synchronous:** request chờ công việc hoàn tất.
- **Asynchronous:** nhận công việc rồi xử lý sau qua queue/event.

Tiền/tồn kho cần kết quả đồng bộ rõ ràng. Email/embedding có thể bất đồng bộ.

### 12.11 Optimistic và Pessimistic Concurrency

- **Optimistic:** giả định ít xung đột, phát hiện conflict bằng version/unique constraint.
- **Pessimistic:** khóa trước vì dự kiến xung đột, như row lock tồn kho.

### 12.12 Graceful Degradation

**Graceful degradation** giữ chức năng cốt lõi khi capability phụ thất bại. Thiết bị không có WebGL vẫn xem/mua sản phẩm; capture preview lỗi không nhất thiết làm mất room scene.

### 12.13 Fail Closed và Fail Open

- **Fail closed:** khi không xác minh được thì từ chối; phù hợp auth/payment.
- **Fail open:** lỗi dependency nhưng vẫn tiếp tục; chỉ phù hợp phần phụ có đánh đổi rõ.

Không xác minh được PayOS thì không được đánh dấu paid. Xóa ảnh Cloudinary cũ thất bại có thể log warning sau khi dữ liệu chính đã xử lý, tùy workflow.

---

## 13. Testing và chất lượng

### 13.1 Unit, Feature, Integration và E2E Test

- **Unit:** logic nhỏ, cô lập.
- **Feature:** HTTP → app → DB trong Backend hoặc component flow ở FE.
- **Integration:** kiểm tra adapter với dịch vụ/fixture.
- **E2E:** chạy hành trình qua trình duyệt và nhiều hệ thống.

Không một tầng nào thay hoàn toàn tầng khác.

### 13.2 Mock, Stub và Fake

- **Stub:** trả dữ liệu định trước.
- **Mock:** còn kiểm tra lời gọi/kỳ vọng tương tác.
- **Fake:** implementation đơn giản nhưng hoạt động, như fake payment gateway.

Mock quá sâu vào implementation làm test dễ vỡ khi refactor.

### 13.3 Regression Test

**Regression test** ghi lại bug đã xác nhận thành test để nó không tái xuất. Ví dụ danh mục cha phải gồm sản phẩm ở con/cháu.

### 13.4 Static Analysis, Lint và Formatting

- Lint/static analysis tìm vấn đề mà không chạy app.
- Formatter chuẩn hóa hình thức.
- Test chạy behavior.

Ba loại bổ sung nhau.

### 13.5 Code Coverage

Coverage đo code đã được test chạy qua, không đo chất lượng assertion. 100% coverage vẫn có thể bỏ sót race hoặc assertion sai.

### 13.6 TDD

**TDD (Test-Driven Development)**: viết test thất bại, viết code tối thiểu để pass, rồi refactor. Mục tiêu là thiết kế behavior kiểm chứng được, không chỉ tăng số test.

---

## 14. Những cặp khái niệm rất dễ nhầm

| Khái niệm A | Khái niệm B | Khác nhau cốt lõi |
|---|---|---|
| Authentication | Authorization | Ai là bạn / bạn được làm gì |
| Sanctum | RBAC | Xác thực token / phân quyền role-permission |
| CORS | Authentication | Trình duyệt cho đọc cross-origin / server xác minh danh tính |
| XSS | CSRF | Chạy script trong origin / ép browser gửi request bằng credential tự động |
| Validation | Sanitization | Đúng shape/quy tắc / an toàn trong output context |
| Cache | Database | Bản tăng tốc có thể mất / nguồn dữ liệu bền vững |
| TTL | Timeout | Tuổi thọ dữ liệu / thời gian tối đa chờ một operation |
| Redis | Queue | Một datastore / mô hình hàng đợi; queue có thể dùng DB hoặc Redis |
| React state | Server state | State UI/client / dữ liệu thuộc server |
| Zustand | TanStack Query | Client/global state / cache và lifecycle server data |
| Three.js | React Three Fiber | Engine abstraction WebGL / React renderer cho Three.js |
| glTF | GLB | Dạng mô tả có file rời / gói binary một file |
| Embedding | LLM answer | Vector biểu diễn nghĩa / text được model sinh |
| pgvector | Gemini | Lưu/tìm vector / model tạo vector và nội dung |
| RAG | Fine-tuning | Chèn dữ liệu truy xuất lúc hỏi / thay đổi trọng số model qua huấn luyện |
| Webhook | Redirect return | Server-to-server event / đưa browser quay về UI |
| Transaction | Idempotency | Atomic trong một lần / chống side effect lặp qua nhiều lần gọi |
| Log | Audit log | Chẩn đoán kỹ thuật / bằng chứng hành động |
| Docker image | Container | Mẫu / instance đang chạy |
| Library | Framework | Code ta gọi / khung gọi code ta |

---

## 15. Luồng mẫu kết nối nhiều khái niệm

### 15.1 Đăng nhập

```text
React Hook Form + Yup
  → Axios POST /auth/login
  → CORS cho phép origin/header
  → Laravel route + throttle
  → validation
  → AuthService kiểm password hash
  → Sanctum tạo Bearer token TTL 30 ngày
  → Resource serialize user + roles + permissions
  → Zustand persist token
  → Axios interceptor gắn token cho request sau
```

### 15.2 Tạo đơn hàng

```text
Checkout UI
  → idempotency key
  → auth:sanctum + verified
  → service gate staff
  → DB transaction
  → row lock / reserve inventory
  → validate + consume voucher
  → snapshot variant/address
  → create order
  → clear cart
  → commit
  → TanStack Query invalidate cart/orders
```

### 15.3 Thanh toán PayOS

```text
FE xin payment session
  → BE ký HMAC và gọi PayOS
  → FE redirect sang PayOS
  → PayOS webhook gọi BE
  → BE verify signature + state transition idempotent
  → return page chỉ trigger reconcile/đọc trạng thái
  → DB mới là nguồn sự thật của UI
```

### 15.4 Chatbot RAG

```text
User hỏi
  → auth/rate limit
  → embedding câu hỏi
  → pgvector similarity search bằng HNSW
  → lấy product/review approved liên quan
  → dựng prompt tách instruction và data
  → Gemini sinh câu trả lời
  → FE render như text an toàn
```

### 15.5 Room Planner

```text
Capability detection WebGL
  → React Three Fiber dựng Three.js scene
  → Drei/helper tải GLB
  → camera + light + mesh render qua GPU
  → user transform item
  → Zustand/local state giữ bản nháp UI
  → API lưu room scene
  → canvas capture tạo preview Cloudinary (best effort)
  → review stock trước khi chuyển sang cart
```

---

## 16. Câu hỏi phản biện nhanh

### Vì sao đã có route guard FE vẫn cần middleware BE?

Vì client do người dùng kiểm soát. Họ có thể gọi API bằng curl/Postman hoặc sửa JavaScript. FE guard là UX; BE middleware/service/DB mới enforce bảo mật.

### Vì sao có Redis nhưng queue vẫn dùng PostgreSQL?

Redis là một service/capability, không bắt buộc mọi concern dùng nó. Volume job hiện tại phù hợp database queue, giảm phụ thuộc Redis cho xử lý nền. Deployment vẫn có thể cấu hình Redis cho cache/lock.

### Vì sao dùng TanStack Query thay vì lưu response trong Zustand?

TanStack Query giải quyết server-state lifecycle: stale, retry, dedupe, pagination và invalidation. Copy sang Zustand tạo hai nguồn cache và đồng bộ thủ công.

### Vì sao DOMPurify vẫn cần khi React đã chống XSS?

React escape text, nhưng rich text phải dùng `dangerouslySetInnerHTML`. Khi đó HTML sanitizer là lớp cần thiết để loại tag/attribute nguy hiểm.

### Vì sao CORS không phải biện pháp bảo vệ API?

CORS chỉ được browser thi hành để hạn chế JavaScript đọc response. Attacker có thể gọi API ngoài browser; API vẫn cần auth, permission, validation và rate limit.

### Vì sao return URL PayOS không đủ để xác nhận thanh toán?

URL/query phía browser có thể giả hoặc user đóng tab. Trạng thái phải được xác minh bằng webhook có chữ ký hoặc gọi API gateway để reconcile.

### Vì sao pgvector không thay PostgreSQL?

pgvector là extension bên trong PostgreSQL, thêm kiểu/index vector. Dữ liệu quan hệ, transaction và constraint vẫn do PostgreSQL quản lý.

### Vì sao Three.js không tự biết kích thước thật của đồ nội thất?

File có tọa độ nhưng unit và axis từ nguồn không nhất quán. Nestify phải đo bounds, map axis và xác nhận kích thước tham chiếu trước khi bake scale.

### Vì sao test FE không chứng minh WebGL thật hoạt động?

jsdom không có renderer/GPU giống browser thật. Logic component test được, nhưng capability, shader, texture, performance và touch cần browser/device runtime.

### Vì sao validation ở FE và BE bị lặp?

FE validation cho phản hồi nhanh; BE validation là trust boundary. Client có thể bị sửa hoặc bỏ qua hoàn toàn.

---

## 17. Tra cứu tên công nghệ đang có trong source

| Công nghệ | Nhóm | Vai trò trong Nestify |
|---|---|---|
| PHP 8.3+ | Backend runtime | Chạy Laravel API |
| Laravel 13 | Backend framework | Routing, middleware, ORM, queue, validation… |
| Laravel Sanctum | Security | Bearer token authentication |
| PostgreSQL 16 | Database | Nghiệp vụ, transaction, full-text, queue/outbox |
| pgvector | Database extension | Lưu và tìm embedding |
| Redis 7 | In-memory datastore | Cache/lock theo config, health dependency |
| Nginx | Web server | Reverse proxy tới PHP-FPM |
| Docker Compose | Infrastructure | Môi trường multi-service local/deploy |
| Cloudinary | Media | Upload, transformation, CDN |
| R2 / S3 API | Object storage | Staging và output GLB |
| PayOS | Payment gateway | Payment link, webhook, reconcile |
| Gemini / Vertex AI | AI | Chat, content generation, embedding |
| React 18 | Frontend UI | Component/rendering SPA |
| React Router 6 | Frontend routing | Route và route guard |
| TanStack Query 5 | Server state | Fetch/cache/invalidate/pagination |
| Zustand 4 | Client state | Auth và UI state |
| Axios | HTTP client | API requests/interceptors |
| React Hook Form + Yup | Forms | State và validation FE |
| Tailwind CSS 4 | Styling | Utility CSS + semantic tokens |
| Radix UI | UI primitive | Dialog/tabs/toast accessible |
| TipTap | Rich text | Editor mô tả admin |
| DOMPurify | Security FE | Sanitize rich HTML |
| Three.js | 3D | Scene/rendering WebGL |
| React Three Fiber | 3D + React | Khai báo Three scene bằng React |
| Drei | 3D helpers | Helper cho R3F |
| Vite 6 | FE tooling | Dev server và production build |
| Vitest + RTL | Testing FE | Unit/component behavior |
| PHPUnit | Testing BE | Unit/feature tests Laravel |
| Mailpit | Local tooling | Nhận và xem email local |

---

## 18. Nguyên tắc đọc tài liệu này

1. Tên công nghệ chỉ nói **khả năng**, không chứng minh một tính năng đã được cấu hình hoặc dùng ở production.
2. Muốn biết API field chính xác, đọc `FE_AI_CONTEXT.md`.
3. Muốn biết request chạy qua class nào và invariant ở đâu, đọc `14-workflows.md`.
4. Muốn biết schema, đọc `04-database.md` và migration hiện tại.
5. Muốn biết dependency/version thật, đọc `composer.json`, `package.json`, Dockerfile và lockfile.
6. Khi tài liệu mâu thuẫn runtime, code + test + migration hiện tại là bằng chứng cần đối chiếu; sau đó sửa tài liệu.

