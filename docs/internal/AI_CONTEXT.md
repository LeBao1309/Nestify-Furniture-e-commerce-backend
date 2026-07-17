# Internal — AI Context (đọc trước khi làm việc trên repo này)

> **Đây là gì:** bộ nhớ nội bộ cho các phiên AI sau. Gom tinh túy từ các doc
> process/audit đã xoá (`AUDIT_PLAN`, `PROJECT_VERIFICATION_PLAN`,
> `BE_REVIEW_NOTES`, `BROKEN_FEATURE_SWEEP`) thành 1 file high-signal.
> **KHÔNG dành cho teammate học hệ thống** — phần đó xem [`../14-workflows.md`](../14-workflows.md).
> **Last updated:** 2026-06-19.

---

## 0. Quy ước làm việc (bắt buộc nhớ)

- **KHÔNG commit gì cho tới khi người dùng yêu cầu rõ ràng.** (ràng buộc đứng vững xuyên suốt)
- VITE_* env là **public** (đóng vào bundle FE). Secret BE chỉ nằm trong `/opt/nestify/.env` trên prod.
- UI tiếng Việt 100%. FE plain JS (không TS).
- Trước khi sửa test cho "xanh", hỏi: test này **thật** hay **lừa** (xem §2)?

## 1. Trạng thái dự án (snapshot 2026-06-19)

- BE Laravel 13 + Postgres 16 (pgvector) + Redis + Sanctum, Docker. **394 test pass** (chạy với db+redis; sqlite-only → 389 pass/3 skip + 2 health fail do thiếu redis).
- FE Vite+React 18, TanStack Query v5, Zustand, Tailwind v4. **207 test pass**, lint sạch.
- AI = **Vertex AI**: `gemini-embedding-001` (1536) + `gemini-2.0-flash`, gọi qua `VertexClient` với OAuth/ADC (`google/auth`), config ở `config/services.php`.
- Payment = **PayOS** (đã bỏ Stripe 2026-06-18; chỉ 1 cổng).
- Module **AI Chatbot UI** và **Room Planner UI** đều đã có; Room Planner BE chỉ enforce identity scale, còn bounds/collision là client-only.

## 2. Bài học cốt lõi: "test xanh ≠ chức năng chạy"

Nhiều bug "hỏng hoàn toàn" từng lọt prod dù suite xanh. 5 anti-pattern test-lừa:

| # | Anti-pattern | Ví dụ thật |
|---|---|---|
| A1 | Không có test cho endpoint | register/login/reset-password từng 0 feature test → bug 500 lọt |
| A2 | Fixture quá dễ, bỏ qua guard | `UserFactory` từng mặc định `email_verified_at=now()` → che gate verify |
| A3 | Mock chính thứ đang test | RBAC test tự `Gate::define()`; refund test bind gateway giả → che `refund=false` |
| A4 | Assert trên stub | `Notification::assertSentTo()` xanh dù `toMail` là `'TODO'` |
| A5 | Test code chết | unit test 1 Action không nối vào workflow nào |

**Ground-truth của 1 test "thật":** đi qua **HTTP route thật → Postgres thật → fixture như user thật** (chưa verify, token thật, catalog có data) → assert **DB state + side-effect thật**. Mock **chỉ** ở ranh giới ngoài (PayOS/Gemini/Cloudinary/SMTP) và phải **fail khi đáng fail**, không stub luôn-thành-công.

Guardrail đã/nên có: `NoStubCodeTest` (fail nếu code chứa `TODO: implement`...); `UserFactory` mặc định **chưa verify** → test cần verified phải `->verified()`.

## 3. Lệnh chạy test (Docker)

Tạo file tạm `docker-compose.test.tmp.yml`:
```yaml
services:
  app:
    volumes:
      - ./src:/var/www
```
- **sqlite nhanh (no-deps):**
  `sg docker -c "docker compose -f docker-compose.yml -f docker-compose.test.tmp.yml run --rm --no-deps --entrypoint php app artisan test [--filter=X]"`
- **đầy đủ (pgsql+redis):** `up -d db redis` rồi thêm `-e DB_CONNECTION=pgsql -e DB_HOST=db -e DB_DATABASE=furniture -e DB_USERNAME=furniture -e DB_PASSWORD=secret -e CACHE_STORE=redis -e REDIS_HOST=redis`. Tests RetrieveContext (pgvector) chỉ chạy thật trên pgsql, sqlite thì `markTestSkipped`.
- Pint: `... --entrypoint ./vendor/bin/pint app <files>`.
- **Dọn sau khi xong:** `stop db redis` + `rm docker-compose.test.tmp.yml`.
- 422 render dạng `{error:{code:'VALIDATION_FAILED', message, details:{fields}}}` → assert `assertJsonPath('error.code','VALIDATION_FAILED')`, KHÔNG dùng `assertJsonValidationErrors`.

## 4. Việc đã sửa (session audit, để khỏi đào lại)

- **Refund** → recorded refund (không gọi gateway): partial = ghi tiền; full = huỷ đơn + restock + nhả voucher. Gỡ `refund()` khỏi contract + PayOsGateway.
- **Transactional emails** → xây lại từ stub: `OrderConfirmed`/`PaymentFailed`/`Restock` notifications + listeners đăng ký trong `AppServiceProvider` (`OrderPaid`/`PaymentFailed`/`VariantRestocked`). `handleCallback` dispatch event SAU commit.
- **Profile edit** (BE+FE): `PATCH /auth/profile`.
- **Admin Dashboard** (BE+FE): `GET /admin/dashboard` (perm `view_dashboard`).
- **RetrieveContext** có test thật pgsql-gated (`RetrieveContextTest`).
- **Cloudinary webhook** no-op + `config/openai.php` dead → đã xoá.
- **F1** `OrderPlaced` event chết → gỡ. **F2** `AdminProductController` thêm `show()`, Category `->except(['show'])`. **F3** `AdminProductEditPage` fetch fallback khi deep-link.
- **chatAI FE:** `ChatbotService::buildSources` thêm `product_slug` để FE link `/p/:slug`.

## 5. Nợ kiến trúc còn MỞ (chưa sửa — convention violations)

Từ audit docs-vs-code, vẫn vi phạm `03-architecture.md`:
- **Service gọi Service:** `OrderService → CartService`; `RoomSceneService → CartService + OrderService`. Convention nói tách Action chung. → cân nhắc `GetUserCart`/`ClearCart`/`BuildOrderFromItems`.
- **Controller query Eloquent trực tiếp:** `Admin/ProductController::index`, `Admin/OrderController::index` (nên đẩy vào Service).
- **Policy định nghĩa nhưng KHÔNG dùng `$this->authorize()`:** ownership check làm ad-hoc qua query scoping (`$user->roomScenes()->find()`...). Hoặc wire Policy, hoặc cập nhật doc nhận pattern query-scoping.
- **`Admin/CategoryController` validate inline** thay vì FormRequest.

> Quyết định khi đụng tới các vùng này; đừng "sửa thầm" trừ khi task yêu cầu.

## 6. Gap đã hoãn có chủ đích (không phải bug)

- **Room geometry gap:** BE đủ route (`room-scenes`, share, add-to-cart, convert-to-order) nhưng không bounds/Y/rotation/collision-check khi save.
- **`POST /media/sign`:** BE có endpoint ký Cloudinary direct-upload (đúng thiết kế docs 02/08) nhưng FE upload server-side qua `POST /admin/products/{id}/media`. Divergence, cả 2 path chạy.
- Enhancement tương lai: email "đã nhận đơn" (OrderPlaced cũ), token-aware chunking + recency rerank cho RAG, global token-cost budget.
