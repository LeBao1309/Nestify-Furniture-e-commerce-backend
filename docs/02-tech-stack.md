# 02 — Tech Stack

> **Status:** Initial design reference.
> **Last updated:** 2026-04

---

## Tổng quan stack

| Layer | Công nghệ | Lý do |
|---|---|---|
| Frontend | React SPA (repo riêng, deploy Vercel) | Tách UI khỏi BE, scale riêng |
| Backend | Laravel 13 (PHP 8.3+, PHP 8.4 recommended) | Mature ecosystem; minimal breaking changes from v12 |
| Database | PostgreSQL 16 + pgvector | Full-text native + vector search 1 database |
| Cache / Session | Redis 7 | In-memory store chuẩn |
| Queue | Database driver (PostgreSQL) | `SKIP LOCKED` đã đủ, bớt failure point |
| Email (local) | Mailpit | Fake SMTP, UI web để đọc mail |
| Email (prod) | Resend / MailerSend | Chưa chốt cuối cùng |
| Media storage | Cloudinary + S3-compatible R2 | Cloudinary cho image/video/scene preview; R2 staging + immutable GLB đã bake |
| AI embedding | Google Gemini `gemini-embedding-001` | `outputDimensionality=1536` (khớp cột `vector(1536)`) |
| AI chat | Google Gemini `gemini-2.0-flash` | Cost/quality tốt cho RAG; gọi qua `generativelanguage.googleapis.com` |
| Infra local | Docker Compose | Reproducible dev environment |
| Infra prod | Azure VM (Ubuntu 22.04) + Docker | Chưa scope chi tiết |
| Monitoring (errors) | Laravel logging | Sentry chưa được cài trong code hiện tại |
| Monitoring (dev) | Laravel Pail | Real-time log tail during local dev |

---

## Quyết định quan trọng

### Vì sao PostgreSQL (không phải MySQL)

Chọn Postgres làm CSDL quan hệ vì đồ án **thực sự khai thác** các tính năng native mà MySQL hoặc không có, hoặc yếu hơn — nhờ đó **không phải thêm service phụ**:

- **JSONB + GIN index** → faceted filter (`products.attributes`) và biến thể Shopify-style (`products.variant_options`, `product_variants.attributes`) linh hoạt, không cần bảng EAV. MySQL có kiểu `JSON` nhưng operator/indexing kém hơn (không có GIN tương đương).
- **Full-text native `tsvector`/`tsquery`** (cột `search_vector` + GIN) → tìm kiếm sản phẩm không cần Elasticsearch.
- **`pgvector` (HNSW)** → vector similarity cho RAG ngay trong cùng DB (MySQL không có).
- **`SELECT … FOR UPDATE SKIP LOCKED`** → queue/outbox tin cậy, không oversell; Postgres hỗ trợ trưởng thành (MySQL chỉ có từ 8.0).
- **Kiểu/tiện ích native:** `INET` (audit log), generated column (`search_vector`), partial index (outbox `status IN ('pending','failed')`), CHECK constraint (`reserved <= stock`).

**Trade-off:** team phải quen Postgres (vận hành, cú pháp) thay vì MySQL phổ biến hơn — chấp nhận được vì các tính năng trên gộp 3 nhu cầu (relational + full-text + vector) vào 1 DB (xem mục dưới).

> **Phản biện — lưu ý khi test:** jsonb của Postgres **không bảo toàn thứ tự key** trong object (chuẩn hoá lại) → so sánh dữ liệu jsonb trong test phải `assertEquals`, không `assertSame` (xem `14-workflows.md` §2).

### PostgreSQL với pgvector thay vì tách Elasticsearch + Pinecone

**Không dùng** Elasticsearch (full-text) + Pinecone (vector) + PostgreSQL (relational) riêng.

**Dùng** PostgreSQL 16 cho cả 3: relational data, full-text qua `tsvector`, vector similarity qua `pgvector` extension.

Lý do:
- Project scope không cần scale hàng triệu vector — `pgvector` + HNSW index đủ cho <1M rows.
- Bớt 2 service → bớt operational complexity.
- Một transaction cover cả relational + vector update khi cần.
- Team nắm 1 database thay vì 3.

**Trade-off chấp nhận:** nếu sau này vector table vượt 5M rows, có thể cần migrate sang Pinecone/Qdrant. Hiện tại chưa lo.

### Queue = database driver, không phải Redis

Laravel queue driver `database` dùng `SELECT FOR UPDATE SKIP LOCKED` trên PostgreSQL.

Lý do:
- Redis đã dùng cho cache + session — nếu Redis down, queue vẫn hoạt động.
- Bớt 1 failure point.
- Job volume dự kiến không lớn (embedding sync, email, release reservation). Dưới 1000 job/phút thì database driver đủ nhanh.
- Nếu tương lai cần scale queue throughput → switch sang Redis driver là config change, không phải rewrite.

### Outbox Pattern thay vì Debezium/Kafka

Khi product/review thay đổi → cần sync vector embedding.

**Không dùng** Debezium stream → Kafka → consumer.

**Dùng** Outbox: Observer Laravel ghi event vào `outbox_events` table → Scheduler polling mỗi phút → worker xử lý.

Lý do:
- Scale hiện tại không justify Kafka infrastructure.
- Polling 1 phút là latency chấp nhận được cho vector update.
- Zero extra infrastructure — outbox chỉ là 1 table PostgreSQL.
- Partial index trên `status IN ('pending', 'failed')` → query nhanh kể cả khi table có triệu dòng processed.

### Cloudinary — upload media (thực trạng)

Có **hai đường** upload, không phải toàn bộ direct-upload:

1. **Server-side (ảnh/video sản phẩm, ảnh danh mục):** FE gửi multipart tới `POST /admin/products/{id}/media` (hoặc `POST /admin/uploads`); `MediaService` kiểm tra mime + dung lượng rồi đẩy lên Cloudinary và lưu URL vào DB ngay trong request. Không có webhook Cloudinary (đã gỡ).
2. **Direct-to-Cloudinary (ảnh trong rich-text mô tả):** FE lấy chữ ký từ `POST /media/sign` rồi upload thẳng lên Cloudinary — file không qua Laravel (xem [`13-fe-rich-text-editor.md`](13-fe-rich-text-editor.md)).

3. **GLB qua R2:** admin lấy presigned staging URL, browser `PUT` thẳng lên R2, sau đó BE download/measure bằng Node, preview trục-kích thước, bake uniform scale và ghi immutable object. `model_3d_url` là URL output đã xác nhận, không còn chỉ là text admin dán.

Đánh đổi:
- Đường direct-upload (rich-text): Laravel không làm proxy → tiết kiệm bandwidth/memory, Cloudinary lo optimization/transcoding/CDN.
- Đường server-side (gallery): kiểm soát được mime/dung lượng phía backend trước khi lưu, đổi lại file đi qua server. Đây là divergence so với thiết kế ban đầu "toàn bộ direct-upload" (đã ghi nhận ở [`decisions-pending.md`](decisions-pending.md) / `internal/AI_CONTEXT.md`).

---

## Dependencies chính

### PHP packages (composer)

Core Laravel 13 + các package cần thiết. **Không cài trước** — chỉ cài khi task cụ thể yêu cầu:

| Package | Mục đích | Khi nào cài |
|---|---|---|
| `laravel/sanctum` | API token authentication | Setup auth |
| `laravel/pint` | Code style fixer | Dev setup |
| `pgvector/pgvector-php` | pgvector binding | Khi implement embedding |
| (không SDK) | Gemini gọi trực tiếp qua Laravel `Http` client | Chatbot + embedding |
| `cloudinary/cloudinary_php` | Cloudinary SDK | Khi implement media upload |
| `spatie/laravel-permission` | RBAC (tùy chọn) | Hỏi trước khi cài — có thể tự implement |

### Node runtime

Frontend tách repo và Laravel không build Vite, nhưng **container PHP vẫn cần Node.js**: `GlbScaleProcessor` chạy script `.mjs` để parse, đo và bake GLB (timeout 120 giây). Thiếu Node làm luồng confirm model thất bại dù API khác vẫn chạy.

### System dependencies

Đã config trong Docker:
- PHP 8.4 FPM (Alpine)
- Extensions: `pdo_pgsql`, `pgsql`, `redis`, `zip`, `intl`, `mbstring`, `gd`, `bcmath`, `opcache`, `pcntl`
- Composer 2
- Nginx 1.27 Alpine
- PostgreSQL 16 (image `pgvector/pgvector:pg16`)
- Redis 7 Alpine
- Mailpit latest

---

## Versioning & compatibility

- **PHP 8.3+** — minimum required by Laravel 13. PHP 8.4 recommended cho property hooks + perf.
- **Laravel 13** — minimal breaking changes từ v12. Chú ý: `VerifyCsrfToken` rename thành `PreventRequestForgery` (không ảnh hưởng stateless API nhưng ghi nhớ cho future web routes).
- **PHPUnit 12** — test runner hiện được khai báo trực tiếp; suite dùng class-based PHPUnit/Laravel tests.
  `composer.json` hiện không cài Pest (xem `07-testing.md`).
- **PostgreSQL 16** — `pgvector` HNSW index requires `vector` extension >= 0.5.0 (image `pgvector/pgvector:pg16` ship sẵn).

**Không downgrade** các version này mà không hỏi trước.

---

## Open questions

Đã close: Payment gateway = PayOS (Stripe đã gỡ). Sentry từng được chọn trong design nhưng chưa implement; xem `09-observability.md`. Còn open: mail provider, cache strategy — xem [`decisions-pending.md`](decisions-pending.md).
