# Kịch bản bảo vệ đồ án Nestify — 6 thành viên

> Bản làm việc dựa trên tài liệu hiện hành ngày 26/07/2026.  
> Concept xuyên suốt: **Từ một căn phòng chưa chắc chắn đến một quyết định có cơ sở.**

---

## 1. Mục tiêu của bài trình bày

Bài bảo vệ không được vận hành như sáu báo cáo cá nhân ghép lại. Cả sáu thành viên cùng kể một câu chuyện:

> Một khách hàng có căn phòng cần hoàn thiện nhưng chưa biết món đồ nào phù hợp. Nestify giúp người đó khám phá sản phẩm, hiểu lựa chọn, thử nội thất trong không gian 3D, rồi đi qua giỏ hàng và checkout với ít bất định hơn.

Trong câu chuyện này:

- **Khách hàng là nhân vật chính.**
- **Room Planner và AI Chatbot là công cụ**, không phải nhân vật chính.
- Use case giải thích **ai tham gia hành trình**.
- ERD giải thích **hệ thống phải ghi nhớ điều gì**.
- Demo chứng minh **hành trình thực sự chạy được**.
- Các quyết định kỹ thuật giải thích **vì sao hệ thống không chỉ đúng ở giao diện**.
- Bài học cuối cùng cho thấy **mỗi thành viên đã thay đổi cách suy nghĩ như thế nào**.

Thông điệp mở và kết phải nhất quán:

> Nestify không chỉ giúp khách nhìn thấy sản phẩm; Nestify giúp khách nhìn thấy trước lựa chọn của mình.

---

## 2. Phân vai trực tiếp cho 6 thành viên

Tên bốn thành viên frontend chưa có trong tài liệu hiện tại, vì vậy tạm dùng đúng nhãn **FE1–FE4**. Khi có tên thật, chỉ thay nhãn ở cột “Người trình bày”, không đổi miền phụ trách.

| Thứ tự | Người trình bày                    | Vai trò chính theo tài liệu | Phần sở hữu trong câu chuyện |
|---:|------------------------------------|---|---|
| 1 | **FE1 — Võ Thành Công**            | Catalog, trang chủ, danh mục, chi tiết sản phẩm, biến thể, recently viewed và gợi ý | Mở câu chuyện; vấn đề người dùng; giới thiệu dự án; Guest/Customer Use Case; demo khám phá sản phẩm |
| 2 | **Huỳnh Văn Tài — BE2**            | Auth/account, catalog, cart/voucher, wishlist, review, personalization, admin CRUD, khóa tài khoản và audit | Giải thích Use Case phía hệ thống; trình bày ERD phần người dùng–catalog–giỏ; giải thích variant và dữ liệu demo |
| 3 | **FE4 — Trần Đặng Chính Phước**    | Admin, product/variant/media, user/role, review moderation, a11y/responsive/performance/testing | Demo admin chuẩn bị product, option, variant, media/model; nối dữ liệu quản trị với storefront |
| 4 | **FE3 — Lê Thành Vinh**            | Auth/account, AI Chat, Room Planner, `lib/`, store, route, hạ tầng dùng chung | Đưa khách từ “biết sản phẩm” sang “thử sản phẩm”; demo chatbot và Room Planner |
| 5 | **Lê Quang Gia Bảo — BE1 chủ lực** | Order, PayOS/webhook/reconcile, refund, tồn kho, chống oversell, RBAC, AI/RAG, Room → cart/order bridge | Cao trào kỹ thuật: ERD order/payment/room/RAG; transaction, inventory, idempotency, phân quyền và ranh giới hệ thống |
| 6 | **FE2 — Lê Kiến Tấn**              | Cart, wishlist, checkout, order, review | Demo giỏ–checkout–order; tổng kết hành trình; điều phối bài học của sáu thành viên và kết bài |

### Vì sao thứ tự này hợp lý

Thứ tự không chạy theo “frontend trước, backend sau”. Nó chạy theo trải nghiệm:

```text
FE1: Nhìn thấy khả năng
  ↓
Tài/BE2: Dữ liệu nào làm khả năng đó trở thành sản phẩm có thể bán?
  ↓
FE4: Admin đã chuẩn bị dữ liệu ấy như thế nào?
  ↓
FE3: Người dùng thử và hiểu lựa chọn ra sao?
  ↓
Bảo/BE1: Hệ thống bảo vệ quyết định và giao dịch như thế nào?
  ↓
FE2: Quyết định trở thành giỏ hàng, đơn hàng và kết quả cuối cùng
```

Mỗi lần đổi người phải là một lần **chuyển chương**, không nói “phần em hết, mời bạn tiếp theo”.

### Bản đồ tra cứu ba tài liệu

`KICH-BAN...` quyết định **nói và demo theo thứ tự nào**. Khi cần giải thích sâu, mở đúng mã hành trình trong
[FE workflow](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md) để theo luồng
`Page → Hook → API → Cache/Store`, rồi mở [BE workflow](14-workflows.md)
để theo luồng `Route → Controller → Service/Action → DB invariant`.

| Mã | Hành trình trình bày | Chương kịch bản | FE workflow | BE workflow | Người nối chính |
|---|---|---|---|---|---|
| `J1` | Xác thực và phân quyền | Chương 2, 4B | [FE §1, §10–§11](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#1-tài-khoản--xác-thực) | [BE §1, §12, §13b](14-workflows.md#1-tài-khoản--xác-thực--chi-tiết) | Tài/BE2 ↔ FE3/FE4 |
| `J2` | Khám phá catalog và variant | Chương 2, 4A | [FE §2–§3](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#2-catalog-trang-chủ--danh-mục--breadcrumb--chi-tiết) | [BE §2](14-workflows.md#2-catalog-duyệt-sản-phẩm--chi-tiết-từng-operation) | Tài/BE2 ↔ FE1 |
| `J3` | Recently viewed và gợi ý | Chương 4A | [FE §9b](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#9b-personalization-cá-nhân-hoá--recently-viewed--suggestions) | [BE §10b](14-workflows.md#10b-personalization--recently-viewed-tính-năng-cá-nhân-hoá) | Tài/BE2 ↔ FE1 |
| `J4` | AI Chatbot RAG | Chương 4B, 5 | [FE §9](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#9-ai-chatbot-rag--phía-fe) | [BE §10](14-workflows.md#10-ai-chatbot-rag-tính-năng-phân-biệt-2) | Bảo/BE1 ↔ FE3 |
| `J5` | Room Planner và scene → cart | Chương 3, 4B, 5 | [FE §10b](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#10b-thiết-kế-phòng-3d-room-planner--chức-năng-nâng-cao) | [BE §9](14-workflows.md#9-3d-room-planner-be-persistenceorder-bridge--chi-tiết-từng-operation) | Bảo/BE1 ↔ FE3/FE4 |
| `J6` | Admin chuẩn bị product/variant/media/model | Chương 3 | [FE §10, §10c](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#10-khu-vực-admin-back-office) | [BE §10d–§10e, §11.11–§11.12](14-workflows.md#10d-media-library-thư-viện-ảnh-dùng-chung--đã-build-2026-07-08) | Tài/BE2 ↔ FE4 |
| `J7` | Giỏ hàng và voucher | Chương 2, 6 | [FE §4](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#4-giỏ-hàng--voucher) | [BE §3](14-workflows.md#3-giỏ-hàng--voucher) | Tài/BE2 ↔ FE2 |
| `J8` | Checkout và tạo đơn | Chương 5–6 | [FE §6.1–§6.2](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#6-thanh-toán-checkout--trang-trả-về) | [BE §4.1](14-workflows.md#41-create-order) | Bảo/BE1 ↔ FE2 |
| `J9` | PayOS, return và reconcile | Chương 5–6 | [FE §6.3–§6.5](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#63-tạo-payment-session--post-ordersidpayment-session) | [BE §5](14-workflows.md#5-thanh-toán-payos--callback) | Bảo/BE1 ↔ FE2 |
| `J10` | Order detail, hủy và tồn kho | Chương 5–6 | [FE §7](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#7-đơn-hàng-lịch-sử--chi-tiết) | [BE §4b, §13](14-workflows.md#4b-khách-tự-hủy-đơn-trước-khi-giao-orderservicecancelid-user-reason) | Bảo/BE1 ↔ FE2 |
| `J11` | Review và moderation | Chương 2, hậu demo | [FE §8](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#8-đánh-giá-review) | [BE §8](14-workflows.md#8-review--moderation) | Tài/BE2 ↔ FE2/FE4 |
| `J12` | Admin, RBAC và audit | Chương 2–3 | [FE §10–§10a](../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md#10-khu-vực-admin-back-office) | [BE §11–§12, §14](14-workflows.md#11-khu-vực-admin) | Tài/BE2 phụ trách Admin–audit; Bảo/BE1 phụ trách RBAC ↔ FE4 |

> **Cách dùng khi tập:** bắt đầu tại chương trong cột 3; nếu Hội đồng hỏi “FE làm gì?” mở cột 4; nếu hỏi
> “ai enforce và chống race ở đâu?” mở cột 5. Mã `Jx` giữ nguyên dù số mục trong từng tài liệu thay đổi.

---

## 3. Nhân vật và tình huống demo

Nhân vật giả định: **An**, một customer vừa hoàn thiện căn hộ.

Nhu cầu:

- An cần chọn nội thất nhưng chưa chắc kích thước, màu và cách bố trí.
- An muốn xem thông tin trước khi thử.
- An muốn thử đúng biến thể trong phòng.
- An chỉ mua khi đã nhìn thấy lựa chọn đủ rõ.

Sản phẩm chính:

### `sofa-vom-may` — Sofa Vòm Mây

- Ba variant màu:
  - Xám sương — 12.900.000đ — tồn kho 8.
  - Nâu hạt dẻ — 13.500.000đ — tồn kho 5.
  - Xanh rêu — 14.200.000đ — tồn kho 3.
- Đây là sản phẩm chính để chứng minh:
  - option `color`;
  - giá và tồn kho theo variant;
  - màu được chọn phải gắn với đúng variant;
  - một variant đã chuẩn bị model có thể được đưa vào Room Planner.

Sản phẩm phụ dùng để chứng minh cấu trúc dữ liệu:

- `ban-an-dong-noi`: hai màu × hai kích thước = bốn tổ hợp variant.
- `giuong-moc-tinh-lang`: option nghiệp vụ kích thước nhưng type kỹ thuật là `text`.
- `ke-man-hinh-bac-ha`: product vẫn `active`, variant active nhưng `stock_quantity = 0`.

Không cần demo cả 40 sản phẩm. Bộ dữ liệu 40 sản phẩm có nhiệm vụ tạo độ phủ:

- 10 category con;
- khoảng giá thấp đến cao;
- 35 sản phẩm có một variant tiêu chuẩn;
- năm sản phẩm có cấu hình option đặc biệt;
- hai sản phẩm hết hàng;
- màu, kích thước và ma trận hai chiều;
- đủ dữ liệu để thử search, filter, sort và trạng thái stock.

---

## 4. Cấu trúc thời lượng đề xuất

Khung dưới đây là bản **25 phút**. Nếu Hội đồng quy định thời lượng khác, co giãn phần demo và chiều sâu kỹ thuật, không cắt mở bài hoặc kết bài.

| Chương | Người nói | Nội dung | Thời lượng |
|---|---|---|---:|
| 1. Căn phòng chưa có câu trả lời | FE1 | Mở chuyện, vấn đề, giới thiệu dự án và nhóm | 2:30 |
| 2. Ai tham gia và hệ thống ghi nhớ gì? | Tài/BE2 | Use Case và ERD lõi người dùng–catalog–cart | 3:30 |
| 3. Một khả năng được chuẩn bị | FE4 | Demo admin product–option–variant–media/model | 3:00 |
| 4. Từ khám phá đến thử nghiệm | FE1 → FE3 | Demo storefront, chatbot và Room Planner | 6:00 |
| 5. Quyết định được bảo vệ | Bảo/BE1 | ERD sâu và quyết định kỹ thuật BE | 4:30 |
| 6. Từ căn phòng đến đơn hàng | FE2 | Demo cart–checkout–order | 3:00 |
| 7. Sáu bài học và kết | Cả nhóm, FE2 điều phối | Mỗi người một bài học, khép câu chuyện | 2:30 |

Mục tiêu thực tế khi tập: hoàn tất trong **23–24 phút**, giữ 1–2 phút dự phòng cho mạng chậm, chuyển tài khoản hoặc thao tác sai.

---

# 5. Kịch bản chi tiết

## Chương 1 — Căn phòng chưa có câu trả lời

### Người nói: FE1

### Slide 1 — Chỉ có căn phòng và một câu hỏi

Không đặt logo công nghệ, sơ đồ hay danh sách chức năng ở slide đầu.

Lời nói gợi ý:

> Kính thưa Hội đồng, đây là căn phòng mới của An. An có thể tìm thấy hàng nghìn sản phẩm nội thất trên mạng, nhưng vẫn chưa trả lời được ba câu hỏi rất đơn giản: món đồ có vừa không, có hợp không, và mình có đang chọn sai không?

> Với nội thất, khó khăn không nằm ở việc thiếu sản phẩm. Khó khăn nằm ở sự bất định trước một quyết định có giá trị lớn và khó đảo ngược.

### Slide 2 — Nestify giải quyết điều gì?

Hiện ba dòng:

```text
Khám phá → Thử trong không gian → Quyết định có cơ sở
```

Lời nói:

> Nestify là website thương mại điện tử nội thất, nhưng điểm nhóm muốn giải quyết không chỉ là đưa sản phẩm lên mạng. Hệ thống giúp người dùng khám phá, thử nghiệm và nhìn thấy trước lựa chọn trong không gian của mình.

Không nói “Nestify chắc chắn giảm tỷ lệ đổi trả” nếu nhóm không có dữ liệu đo lường thực tế. Có thể nói:

> Nestify được thiết kế với mục tiêu giảm sự không chắc chắn có thể dẫn đến lựa chọn không phù hợp.

### Slide 3 — Sáu người, một hành trình

Chiếu đúng một bảng:

| Thành viên | Track | Trách nhiệm end-to-end |
|---|---|---|
| FE1 | Khám phá storefront | Catalog, product, variant, personalization |
| Huỳnh Văn Tài | BE2 | Auth, catalog, cart/voucher, CRUD, audit |
| FE4 | Quản trị & chất lượng | Admin, media, product/variant, test |
| FE3 | Tài khoản & nền tảng | Auth, AI Chat, Room Planner, platform |
| Lê Quang Gia Bảo | BE1 chủ lực | Order, payment, inventory, RBAC, RAG |
| FE2 | Phễu mua hàng | Cart, wishlist, checkout, order, review |

Lời nói:

> Nhóm gồm sáu thành viên, hai backend và bốn frontend. Công việc được chia theo miền nghiệp vụ end-to-end. Trong phần trình bày, mỗi người không báo cáo một mảnh rời mà tiếp tục đúng một giai đoạn trong hành trình của An.

### Chuyển sang Tài/BE2

> Để An đi qua hành trình này, trước hết cần xác định ai được làm gì và hệ thống phải lưu những dữ liệu nào. Tài sẽ trình bày hai góc nhìn đó qua Use Case và ERD.

---

## Chương 2 — Ai tham gia và hệ thống ghi nhớ điều gì?

### Người nói: Huỳnh Văn Tài — BE2

## Slide 4 — Use Case theo ba vai trò

Không đọc từng use case. Tô lần lượt ba actor.

### Guest: khám phá nhưng chưa giao dịch

- Xem danh mục, listing và chi tiết sản phẩm.
- Search, filter, sort.
- Đọc review đã duyệt.
- Xem scene public bằng share token.

### Customer: biến khả năng thành lựa chọn

- Auth, địa chỉ, wishlist, cart và voucher.
- Tạo/lưu/chia sẻ scene.
- Dùng AI Chatbot khi đã xác thực email.
- Checkout, PayOS/COD, xem và hủy đơn theo trạng thái hợp lệ.
- Review khi order thuộc customer, đã `delivered`, có variant của product đó và customer chưa review product này trước đó.

### Admin/staff: chuẩn bị và vận hành dữ liệu

- Quản lý category, product, variant, media và model.
- Quản lý order, voucher, user, role và review.
- Theo dõi audit theo permission.

Điểm bắt buộc nói:

> Frontend có thể ẩn nút hoặc chặn route để cải thiện trải nghiệm, nhưng quyền thật do Sanctum và permission middleware ở backend thực thi. Đặc biệt, chỉ customer được mua; tài khoản staff không được đi qua luồng mua hàng.

## Slide 5 — ERD không phải 27 bảng rời

Chiếu ERD tổng quan, nhưng chỉ tô ba dải dữ liệu:

```text
Identity
users → addresses → roles/permissions

Possibility
categories → products → product_variants → media/model

Commitment
carts → cart_items → orders → order_items → payments
```

Thêm nhánh:

```text
room_scenes → room_scene_items → product_variants
reviews/products → outbox_events → embeddings
```

### Cách giải thích product và variant

> Product mô tả một dòng sản phẩm. Product variant mới là đơn vị bán thực tế vì mỗi màu hoặc kích thước có thể có SKU, giá, tồn kho và model 3D riêng.

Không nói ảnh luôn luôn thuộc variant. Media attachment có thể:

- `variant_id = null`: ảnh dùng chung cho product;
- `variant_id != null`: ảnh gắn với một variant cụ thể.

### Cách liên hệ bộ dữ liệu demo

> Bộ demo có 40 product nhưng không phải 40 cấu trúc giống nhau. Sofa Vòm Mây có ba variant màu. Bàn Ăn Đồng Nội có bốn tổ hợp màu–kích thước. Giường Mộc Tĩnh Lặng dùng option kỹ thuật `text` cho nhãn kích thước. Hai sản phẩm hết hàng vẫn active, chỉ có tồn kho bằng 0.

### ERD cart và order

> Cart giữ `unit_price_snapshot` khi item được thêm. Theo cơ chế hiện hành, subtotal tạo order dùng snapshot này; nếu giá variant thay đổi, giao diện cảnh báo “Giá thay đổi” nhưng không tự thay snapshot thành giá hiện tại.

> Khi đặt hàng, order tiếp tục lưu variant snapshot và address snapshot để lịch sử không thay đổi nếu shop sửa variant hoặc customer sửa địa chỉ về sau.

### Không đi sâu quá phần của BE1

Tài chỉ giới thiệu rằng order/payment/inventory là miền tiếp theo. Không giải thích webhook, atomic reserve hoặc reconcile ở đây.

### Chuyển sang FE4

> ERD cho thấy một sản phẩm bán được cần nhiều lớp dữ liệu hơn tên và giá. FE4 sẽ chứng minh cách phía quản trị chuẩn bị đúng cấu trúc đó trước khi customer nhìn thấy sản phẩm.

---

## Chương 3 — Một khả năng được chuẩn bị

### Người nói: FE4

## Slide 6 — Admin không chỉ nhập một card sản phẩm

### Demo 1: mở `Sofa Vòm Mây`

Ưu tiên mở dữ liệu đã tạo sẵn, không nhập một product từ đầu trong buổi bảo vệ.

Trình tự:

1. Mở product edit.
2. Chỉ nhanh 8 field ở bước tạo product:
   - name;
   - slug;
   - category;
   - status;
   - description;
   - meta title;
   - focus keyword;
   - meta description.
3. Mở tab biến thể.
4. Chỉ option `Màu sắc`, type `color`.
5. Chỉ ba variant và giá/tồn kho tương ứng.
6. Mở media để cho thấy asset dùng chung hoặc media gắn variant.

Lời nói:

> Product được tạo trước bằng tám field. Sau khi lưu, trang edit mới mở phần variant và hình ảnh. SKU có thể để trống để backend tự sinh duy nhất.

> Giá và tồn kho không nằm ở product mà nằm ở variant. Vì vậy màu Xám sương và Xanh rêu không chỉ khác cách hiển thị; chúng là hai đơn vị bán khác nhau.

### Demo 2: mở `Bàn Ăn Đồng Nội`

Chỉ ma trận:

- `Màu sắc`: `color`.
- `Kích thước`: `text`.
- Bốn combination.

Lời nói:

> Frontend có thể sinh ma trận để phản hồi sớm, nhưng backend vẫn kiểm coverage option, value hợp lệ, ownership và tính duy nhất của tổ hợp. Không dựa vào UI để bảo vệ tính toàn vẹn dữ liệu.

### Demo 3: chỉ trạng thái model 3D đã xác nhận

Chỉ làm nếu đã chuẩn bị model thật cho ít nhất một variant.

Nói đúng workflow:

```text
Upload GLB vào staging
→ backend đo bounds
→ admin map trục và nhập một kích thước tham chiếu
→ tính hệ số uniform
→ admin kiểm tra và xác nhận
→ backend bake, đo lại và lưu asset immutable
```

Điểm bắt buộc:

- Client check `.glb` chỉ là UX.
- Admin phải xác nhận kích thước.
- Customer không được scale model.
- Bộ dữ liệu 40 sản phẩm **không bao gồm model 3D**.

Không được nói:

- “Upload ảnh/model bằng URL giả”.
- “Model tự động biết kích thước thật mà không cần admin xác nhận”.
- “Mỗi ảnh bắt buộc gắn một variant”.

### Chuyển ngược về FE1

> Sau khi admin chuẩn hóa sản phẩm thành dữ liệu có thể bán, An mới nhìn thấy những khả năng đó ở storefront. FE1 sẽ tiếp tục từ đúng sản phẩm vừa được chuẩn bị.

---

## Chương 4A — An khám phá

### Người nói: FE1

## Slide 7 và demo storefront

Trình tự demo:

1. Vào danh mục Ghế sofa.
2. Search `Vòm`.
3. Mở `Sofa Vòm Mây`.
4. Chọn lần lượt ba màu.
5. Cho thấy giá và available stock đổi theo variant.
6. Nếu cần chứng minh hết hàng, mở `Kệ Màn Hình Bắc Hà`.

Lời nói:

> Catalog dùng cursor pagination. Filter, sort hoặc search thay đổi query key nên danh sách được tải lại theo điều kiện mới.

> Ở Product Detail, người dùng phải chọn đủ option để resolve đúng variant. Nút mua dựa trên `available_stock` của variant, không dựa trên một con số tồn kho chung ở product.

> Với sản phẩm hết hàng, product vẫn có thể active và được xem. Giao diện chỉ khóa hành động mua ở variant không còn available stock.

Nếu demo recently viewed:

> Khi customer đã đăng nhập và xác thực xem sản phẩm, frontend gửi sự kiện xem theo kiểu fire-and-forget. Danh sách gần đây chỉ trả product active và loại trùng theo lần xem mới nhất.

Không nói:

- Catalog hiện có filter đầy đủ mọi thuộc tính trong báo cáo cũ nếu UI thực tế chưa phơi chúng.
- `stock_quantity` là con số quyết định mua được; con số đúng là `available_stock = stock_quantity - reserved_quantity`.

### Chuyển sang FE3

> An đã tìm thấy một sofa đáng cân nhắc. Nhưng biết tên, giá và màu vẫn chưa trả lời được câu hỏi quan trọng nhất: món đồ này có thực sự phù hợp với căn phòng không? FE3 sẽ đưa An từ khám phá sang thử nghiệm.

---

## Chương 4B — An tìm hiểu và thử nghiệm

### Người nói: FE3

## Slide 8 — AI Chatbot là bước tìm hiểu, không phải người quyết định thay khách

Điều kiện trước demo:

- Dùng customer đã xác thực email.
- Product active và review approved cần thiết đã được index.
- Chạy đồng bộ embedding trước buổi bảo vệ.
- Chuẩn bị một câu có context và một câu cố ý không có context.

### Demo câu có context

Ví dụ:

> “Sofa Vòm Mây dài bao nhiêu và phù hợp với loại phòng nào?”

Kỳ vọng từ mô tả hiện có:

- dài khoảng 210 cm;
- phù hợp làm chỗ ngồi chính cho phòng khách gia đình.

Chỉ source link trả về.

Lời nói:

> Mỗi câu hỏi được gửi độc lập. Chat history ở frontend chỉ tồn tại trong phiên và không được gửi lại như conversation context. Backend embed câu hỏi, tìm tối đa năm context có cosine distance dưới ngưỡng 0,4 rồi mới gọi LLM tổng hợp.

### Demo câu không có context

Không nên phụ thuộc live AI nếu thời gian ngắn; có thể trình bày ảnh dự phòng.

Lời nói:

> Nếu không tìm được context đạt ngưỡng, hệ thống trả “Tôi không có thông tin này” và không gọi LLM. Đây là ranh giới chống bịa, không phải chatbot biết mọi thứ.

Không nói:

- Chatbot nhớ hội thoại.
- Chatbot tự lấy toàn bộ Internet.
- Chatbot chắc chắn so sánh đúng hai sản phẩm nếu dữ liệu của cả hai chưa được index.
- “AI dùng review thực tế” nếu demo database chưa có review approved đã index.

## Slide 9 — Room Planner: thử, thấy, chỉnh và thấy lại

Trình tự demo:

1. Mở Room Planner trên thiết bị có WebGL.
2. Tạo hoặc mở room kích thước đã chuẩn bị.
3. Thêm đúng variant `Sofa Vòm Mây`.
4. Di chuyển sofa.
5. Xoay sofa trên mặt sàn theo bước 15°, sau đó căn gần tường để kiểm tra footprint và khoảng trống.
6. Đưa sofa sát tường để cho thấy clamp.
7. Thêm món thứ hai nếu model ổn định.
8. Tạo overlap để chỉ cảnh báo, sau đó sửa lại.
9. Lưu scene.
10. Share hoặc mở public view nếu còn thời gian.
11. Add room to cart.

Lời nói chính xác:

> Phòng dùng X là chiều rộng, Z là chiều sâu và Y hướng lên. Nội thất chỉ xoay quanh trục Y nên luôn đứng trên mặt sàn. Khi kéo hoặc xoay, frontend ép Y về 0, tính footprint sau xoay và clamp tâm vật thể theo biên phòng.

> Overlap được phát hiện bằng SAT giữa các hình chữ nhật đã xoay, nhưng hiện tại chỉ cảnh báo. Nó không chặn kéo, lưu scene hoặc thêm vào giỏ.

> Customer không có scale gizmo. Frontend bỏ mọi patch scale và backend chỉ chấp nhận scale xấp xỉ 1. Kích thước bán hàng như “160×200” cũng không đồng nghĩa với kích thước đã bake của file GLB.

> Add room to cart thêm một đơn vị cho mỗi placement, merge theo variant và trả về các item thiếu stock. Luồng frontend chính không tạo đơn trực tiếp; customer vẫn đi qua cart và checkout thông thường.

### Các giới hạn phải chủ động thừa nhận nếu bị hỏi

- UI giới hạn phòng 2–30 m, cao 2–5 m; backend hiện chấp nhận biên rộng hơn.
- Bounds, Y=0, rotation clamp và overlap chủ yếu là client-side; direct API có thể lưu vị trí ngoài phòng.
- Món lớn hơn phòng không tự thu nhỏ.
- Model legacy/chưa confirm có thể dùng footprint tạm hoặc bounds thô.
- Preview upload là best-effort; scene vẫn có thể lưu nếu preview lỗi.
- Public share read-only; token ổn định khi share lại.

### Chuyển sang Bảo/BE1

> Đến đây An đã tạo được một căn phòng và đưa các lựa chọn vào giỏ. Nhưng từ khoảnh khắc nhấn đặt hàng, vấn đề không còn chỉ là trải nghiệm. Hệ thống phải chống tạo đơn trùng, tranh chấp tồn kho và callback thanh toán lặp. Bảo sẽ trình bày lớp bảo vệ phía sau quyết định đó.

---

## Chương 5 — Quyết định được bảo vệ

### Người nói: Lê Quang Gia Bảo — BE1 chủ lực

## Slide 10 — ERD phần cam kết

Tô các cụm:

```text
carts + cart_items
        ↓
orders + order_items
        ↓
payments

product_variants
stock_quantity + reserved_quantity
```

Lời nói:

> Giỏ hàng chưa giữ chỗ tồn kho. Hệ thống kiểm lại kho khi tạo order. Với mỗi variant, stock vật lý và số lượng đang giữ chỗ là hai con số khác nhau.

## Slide 11 — Vòng đời tồn kho

Chiếu:

```text
available = stock_quantity - reserved_quantity

PayOS:
create order → Reserve
paid        → Commit
cancel/30'  → Release

COD:
create order → Reserve → Commit ngay

Đã commit rồi hủy/full refund:
→ Restock
```

Giải thích:

- `ReserveInventory`: tăng reserved với guard atomic trong cùng câu `UPDATE`.
- `CommitInventory`: trừ stock và reserved.
- `ReleaseInventory`: chỉ nhả reserved.
- `RestockInventory`: cộng lại stock vật lý.

Câu trọng tâm:

> Chống oversell không dựa vào việc frontend vừa nhìn thấy còn hàng. Điều kiện `stock_quantity - reserved_quantity >= quantity` nằm ngay trong `WHERE` của câu UPDATE. Hai request tranh món cuối chỉ một request có thể thắng.

## Slide 12 — Một lần nhấn, một đơn hàng

Lời nói:

> Frontend tạo `Idempotency-Key`, giữ key khi retry hoặc khi response bị mất. Backend lock theo user, lưu key cùng fingerprint và có unique index trên user–key. Cùng key và cùng fingerprint sẽ replay order cũ; dùng lại key cho payload khác trả 409.

> Transaction tạo order bao gồm reserve inventory, consume voucher, tạo snapshot, tạo order và xóa cart. Nếu một bước lỗi, toàn bộ DB transaction rollback.

Không nói payment session nằm trong transaction tạo order. Với PayOS:

1. Tạo order `pending_payment` trước.
2. Sau đó mới tạo payment session.
3. Session lỗi thì giữ order ID và retry session, không tạo lại order.

## Slide 13 — Webhook và reconcile

> Webhook PayOS là luồng chính. Reconcile là fallback khi webhook chậm hoặc mất. Cả hai đi qua cùng `recordTransaction`, dùng unique gateway transaction và chỉ commit inventory khi order thực sự chuyển từ `pending_payment` sang `paid`.

> Trang return không tin trạng thái trên query string của trình duyệt. Nó gửi order ID về backend để reconcile, poll mỗi ba giây và có giới hạn số lần.

### Nói ngắn về RAG nếu cần nối lại chatbot

> Khi product hoặc review approved thay đổi, observer ghi outbox event. Scheduler xử lý embedding bất đồng bộ, tối đa ba lần thử. Cách này tách việc lưu dữ liệu nghiệp vụ khỏi phụ thuộc Vertex và cho phép retry an toàn.

Không nói:

- Budget AI đo bằng token; hiện tại budget đếm request.
- Backend nhớ hội thoại.
- Refund PayOS đã hoàn toàn tự động; tài liệu hiện tại mô tả refund admin là ghi nhận thủ công và có phần cần phối hợp hoàn tiền.
- Mọi constraint Room Planner đều được backend kiểm.

### Chuyển sang FE2

> Những cơ chế vừa rồi không thay thế trải nghiệm của customer; chúng làm cho nút “Đặt hàng” có thể được tin cậy. FE2 sẽ hoàn tất hành trình của An từ giỏ hàng đến đơn hàng.

---

## Chương 6 — Từ căn phòng đến đơn hàng

### Người nói: FE2

## Slide 14 — Cart không phải nơi giữ hàng

Demo:

1. Mở cart sau thao tác add room to cart.
2. Xác nhận đúng variant và số lượng.
3. Chỉ giá snapshot.
4. Thử voucher đã chuẩn bị nếu ổn định.

Lời nói:

> Add-room-to-cart có thể merge các placement cùng variant. Cart phản chiếu dữ liệu server nhưng chưa reserve tồn kho. Voucher ở đây chỉ là preview; lượt dùng được consume atomically khi tạo order.

> Giá item dùng `unit_price_snapshot` từ lúc thêm vào cart. Nếu giá variant hiện tại thay đổi, giao diện cảnh báo nhưng subtotal order hiện hành vẫn tính từ snapshot của cart.

## Slide 15 — Checkout

Demo một trong hai phương án:

### Phương án A — PayOS

1. Chọn địa chỉ.
2. Chọn PayOS.
3. Tạo order.
4. Mở payment session.
5. Nếu không thực hiện thanh toán thật, dừng ở trạng thái pending và trình bày return/reconcile bằng dữ liệu chuẩn bị.

### Phương án B — COD

1. Chọn địa chỉ.
2. Chọn COD.
3. Tạo order.
4. Mở Order Detail với trạng thái `processing`.

Không nên vừa demo PayOS thật vừa phụ thuộc mạng mà không có fallback. Có thể demo COD live và dùng video/ảnh cho PayOS return.

### Order Detail

Chỉ:

- variant snapshot;
- address snapshot;
- trạng thái;
- hành động hợp lệ theo state.

Lời nói:

> Customer có thể hủy ở `pending_payment`, `paid` hoặc `processing`; hệ thống chặn từ `shipped`. Đơn PayOS `pending_payment` có thể tạo lại payment session mà không tạo order mới.

### Nối lại câu chuyện

> Ở đầu hành trình, An chỉ có một căn phòng trống và một lựa chọn chưa rõ ràng. Đến đây, sản phẩm trong đơn không phải món đồ được thêm ngẫu nhiên từ catalog; nó là đúng variant An đã tìm hiểu và thử trong scene.

---

# 6. Phần kết — Sáu bài học, không phải sáu lời cảm ơn

## Người điều phối: FE2

Mỗi thành viên có tối đa 15–20 giây. Công thức bắt buộc:

```text
Trước đây tôi nghĩ...
Trong dự án tôi gặp...
Sau dự án tôi hiểu...
```

Không dùng sáu biến thể của câu “em học được teamwork”.

## FE1 — Bài học về thiết kế từ quyết định của người dùng

> Trước đây em thường bắt đầu một storefront từ danh sách sản phẩm và nút mua. Khi làm Nestify, em hiểu rằng catalog, product detail và personalization phải phục vụ từng mức độ cam kết khác nhau. Bài học của em là bắt đầu từ câu hỏi người dùng cần trả lời, không bắt đầu từ component cần xây.

## Tài/BE2 — Bài học về dữ liệu có cấu trúc

> Trước đây em nhìn product như một bản ghi có tên, giá và tồn kho. Khi làm catalog và cart, em hiểu đơn vị bán thật là variant, còn option, media và snapshot giải quyết các vấn đề khác nhau. Bài học của em là mô hình dữ liệu đúng giúp giảm rất nhiều xử lý vá ở các chức năng phía sau.

## FE4 — Bài học về UI quản trị và enforcement

> Trước đây em nghĩ việc ẩn nút hoặc validation ở form đã đủ bảo vệ dữ liệu. Qua admin product, variant matrix và RBAC, em hiểu frontend chỉ tạo phản hồi sớm; backend mới là ranh giới bảo mật và toàn vẹn. Bài học của em là phải phân biệt rõ UX guard và security invariant.

## FE3 — Bài học về ranh giới của tính năng nâng cao

> Khi làm Room Planner và AI Chat, em học được rằng một tính năng ấn tượng vẫn cần công khai giới hạn. Overlap hiện chỉ cảnh báo, chatbot không nhớ hội thoại và model phải được xác nhận kích thước. Bài học của em là sản phẩm đáng tin không phải sản phẩm tuyên bố nhiều nhất, mà là sản phẩm nói đúng điều nó bảo đảm.

## Bảo/BE1 — Bài học về concurrency và idempotency

> Trước đây em có thể kiểm tra tồn kho bằng cách đọc rồi mới cập nhật. Qua order, payment và webhook, em hiểu cách đó không an toàn khi có request đồng thời. Bài học của em là invariant quan trọng phải được bảo vệ tại database boundary bằng atomic update, transaction và idempotency.

## FE2 — Bài học về trạng thái giao dịch

> Khi làm checkout, em hiểu một lần bấm nút có thể tạo ra nhiều trạng thái: order đã tạo nhưng payment session lỗi, webhook chậm hoặc response bị mất. Bài học của em là giao diện giao dịch phải được thiết kế để phục hồi đúng trạng thái, không mặc định mọi request đều thành công trọn vẹn.

## Slide cuối

Hiển thị lại scene đã hoàn thiện, không hiển thị thêm danh sách công nghệ.

Lời kết của FE2:

> Nestify bắt đầu từ một câu hỏi: “Món đồ này có thực sự phù hợp với không gian của mình không?”

> Qua hành trình khám phá, tìm hiểu, thử nghiệm và đặt hàng, hệ thống không quyết định thay khách hàng. Nestify cung cấp dữ liệu và công cụ để khách hàng tự đưa ra một quyết định có cơ sở.

> Với nhóm, giá trị lớn nhất của đồ án không nằm ở số lượng màn hình đã hoàn thành, mà ở việc sáu thành viên đã kết nối trải nghiệm, dữ liệu và nghiệp vụ thành một hệ thống chung.

Dòng cuối trên slide:

> **Từ “liệu có phù hợp?” đến “đây là lựa chọn của tôi.”**

---

# 7. Checklist chuẩn bị demo

## 7.1 Dữ liệu catalog

- [ ] Đã nhập đủ category cần dùng trong demo.
- [ ] `Sofa Vòm Mây` có đúng ba variant màu, giá và stock.
- [ ] `Bàn Ăn Đồng Nội` có đúng bốn tổ hợp, không duplicate signature.
- [ ] `Kệ Màn Hình Bắc Hà` active, variant active, stock bằng 0.
- [ ] `min_price` đã đồng bộ từ active variant.
- [ ] SKU trống đã được backend sinh duy nhất.
- [ ] Ảnh thật đã attach từ Media Library; không dùng URL giả.
- [ ] Không có `cloudinary_id` trong bất kỳ response dùng khi demo.

## 7.2 Model 3D và Room Planner

- [ ] Có ít nhất một hoặc hai variant được upload–measure–confirm.
- [ ] Model đã kiểm tra trực quan về tỷ lệ, material và texture.
- [ ] Không dùng model legacy chưa `model_scaled_at` cho cao trào demo.
- [ ] Thiết bị demo có WebGL và đã thử trình duyệt đúng phiên bản.
- [ ] Đã thử drag, rotate, clamp, overlap notice, save và add-to-cart.
- [ ] Có scene lưu sẵn để phục hồi nếu thao tác live lỗi.
- [ ] Có ảnh/video dự phòng cho public share và Room Planner.

## 7.3 AI Chatbot

- [ ] Customer demo đã xác thực email.
- [ ] Product cần hỏi đang active.
- [ ] Đã chạy `ai:embeddings-sync`.
- [ ] Không còn outbox event failed liên quan dữ liệu demo.
- [ ] Câu hỏi có context đã thử trước.
- [ ] Câu hỏi không có context đã thử trước.
- [ ] Có ảnh/video câu trả lời dự phòng.
- [ ] Không trình diễn như một hội thoại nhiều lượt có trí nhớ.

## 7.4 Cart, order và payment

- [ ] Customer demo không phải staff.
- [ ] Có địa chỉ mặc định hợp lệ.
- [ ] Variant còn đủ `available_stock`.
- [ ] Voucher demo còn hiệu lực và còn lượt.
- [ ] Đã quyết định demo COD live hay PayOS live.
- [ ] Nếu PayOS live: webhook, credential và return URL đã kiểm tra production.
- [ ] Có order pending/paid/processing chuẩn bị sẵn để mở khi cần.
- [ ] Không tạo order thử quá nhiều làm lệch stock/voucher trước buổi bảo vệ.

## 7.5 Tài khoản và quyền

- [ ] Một customer verified cho storefront.
- [ ] Một staff có đúng permission cần cho admin demo.
- [ ] Không dùng staff để thử mua.
- [ ] FE role preview không được giới thiệu như impersonation thật.

---

# 8. Phương án dự phòng khi demo lỗi

## AI hoặc mạng chậm

Nói:

> Đây là phụ thuộc runtime bên ngoài. Nhóm xin chuyển sang kết quả đã ghi nhận trước và tiếp tục giải thích pipeline đang xử lý thao tác này.

Sau đó mở video/ảnh, không đứng chờ vô hạn.

## Model không tải

Nói đúng cơ chế:

> Hệ thống có fallback placeholder khi model thiếu URL hoặc tải lỗi. Tuy nhiên placeholder chỉ dùng footprint ước lượng, nên nhóm xin dùng scene đã lưu/video dự phòng để không trình bày sai tỷ lệ.

## PayOS không phản hồi

> Order đã được tạo trước. Lỗi mở session không được xử lý bằng cách tạo order lần hai; giao diện giữ order ID và cho retry riêng payment session.

Sau đó mở order đã chuẩn bị.

## Dữ liệu stock đã thay đổi

Không chỉnh trực tiếp database trong buổi bảo vệ. Dùng product/variant dự phòng hoặc giải thích lỗi `INSUFFICIENT_STOCK` chính là kết quả backend kiểm lại stock tại lúc tạo order.

---

# 9. Những phát biểu cấm dùng

| Không nói | Phát biểu đúng |
|---|---|
| Room Planner tự động chuyển thẳng thành đơn ở luồng demo chính | FE hiện add scene vào cart rồi checkout thông thường; BE vẫn có operation convert-to-order nhưng không phải luồng FE chính |
| Overlap bị hệ thống chặn | Overlap chỉ cảnh báo, không chặn kéo, save hoặc cart |
| Backend kiểm toàn bộ model nằm trong phòng | Bounds/Y/clamp/overlap hiện chủ yếu là client-side; backend chỉ validate numeric transform và scale xấp xỉ 1 |
| Customer được tự scale nội thất | Customer bị cấm arbitrary scale ở cả FE và BE |
| Bộ 40 sản phẩm đã bao gồm model 3D | Model nằm ngoài bộ data, phải chuẩn bị riêng cho từng variant cần demo |
| Cart giữ hàng | Cart chỉ validate; order creation mới reserve |
| Giá checkout luôn đọc giá variant hiện tại | Order hiện tính từ `unit_price_snapshot` trong cart |
| `stock_quantity > 0` nghĩa là mua được | Phải xét `available_stock = stock_quantity - reserved_quantity` |
| Chatbot nhớ hội thoại | Backend stateless; mỗi request chỉ có một message, history FE chỉ để hiển thị trong phiên |
| Chatbot không biết thì vẫn cố trả lời | Không có context đạt ngưỡng thì không gọi LLM |
| AI budget đếm token | Budget hiện đếm request |
| Frontend RBAC bảo mật API | FE chỉ là UX guard; backend permission middleware mới enforce |
| FE role preview là impersonation | Preview chỉ đổi permission dùng để render, không đổi token hoặc danh tính thật |
| Refund PayOS hoàn toàn tự động | Refund admin hiện có phần ghi nhận/điều phối thủ công theo workflow |
| Build thành công đồng nghĩa production đúng | Cần test runtime, đúng production branch, deployment ready và SPA rewrite |
| Product delete là hard delete | UI/flow hiện trình bày là archive |

---

# 10. Nguồn tài liệu dùng để đối chiếu

Ưu tiên theo vai trò:

1. `../../Nestify-Furniture-e-commerce-frontend/docs/CURRENT-STATE-MECHANISMS.md` — runtime canonical phía frontend.
2. `14-workflows.md` — workflow và phân công backend.
3. `../../Nestify-Furniture-e-commerce-frontend/docs/FE-TEAM-WORKFLOW.md` — workflow và bốn track frontend.
4. `16-demo-products-manual-entry.md` — dataset 40 product, variant và checklist storefront.
5. `use-cases-and-erd.md` — Use Case và ERD theo module.
6. `defense-question-bank.md` — câu hỏi phản biện và bằng chứng code.
7. `../../Nestify-Furniture-e-commerce-frontend/docs/nestify/00_Brand_Context.md`.
8. `../../Nestify-Furniture-e-commerce-frontend/docs/nestify/01_Brand_Constitution.md`.
9. `../../Nestify-Furniture-e-commerce-frontend/docs/nestify/02_Story_Bible.md`.

Khi tài liệu lịch sử/spec cũ mâu thuẫn với runtime canonical hoặc code hiện hành, không dùng claim cũ trong bài bảo vệ.
