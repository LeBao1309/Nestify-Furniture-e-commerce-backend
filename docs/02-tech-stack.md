# 02 — Tech Stack

> **Status:** Initial design reference.
> **Last updated:** 2026-04

---

## Tổng quan stack

| Layer | Công nghệ | Lý do |
|---|---|---|
| Frontend | React SPA (repo riêng, deploy Vercel) | Tách UI khỏi BE, scale riêng |
| Backend | Laravel 13 (PHP 8.3) | Mature ecosystem, team đã quen |
| Database | PostgreSQL 16 + pgvector | Full-text native + vector search 1 database |
| Cache / Session | Redis 7 | In-memory store chuẩn |
| Queue | Database driver (PostgreSQL) | `SKIP LOCKED` đã đủ, bớt failure point |
| Email (local) | Mailpit | Fake SMTP, UI web để đọc mail |
| Email (prod) | Resend / MailerSend | Chưa chốt cuối cùng |
| Media storage | Cloudinary | CDN + image optimization + video + `.glb` |
| AI embedding | OpenAI `text-embedding-ada-002` | 1536 dimensions, chi phí hợp lý |
| AI chat | OpenAI `gpt-4o-mini` | Cost/quality tốt cho RAG |
| Infra local | Docker Compose | Reproducible dev environment |
| Infra prod | Azure VM (Ubuntu 22.04) + Docker | Chưa scope chi tiết |

---

## Quyết định quan trọng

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

### Cloudinary Direct-to-Cloud Upload

Không upload file qua Laravel server. Flow:

1. Client request signed URL từ Laravel.
2. Client upload thẳng lên Cloudinary bằng signed URL.
3. Cloudinary webhook → Laravel xác nhận upload thành công, lưu URL vào DB.

Lý do:
- Laravel không bị đóng vai trò proxy upload → không tốn bandwidth và memory.
- File `.glb` (3D model) có thể lớn — streaming qua Laravel vừa chậm vừa lãng phí.
- Cloudinary handle image optimization, video transcoding, CDN delivery miễn phí.

---

## Dependencies chính

### PHP packages (composer)

Core Laravel 13 + các package cần thiết. **Không cài trước** — chỉ cài khi task cụ thể yêu cầu:

| Package | Mục đích | Khi nào cài |
|---|---|---|
| `laravel/sanctum` | API token authentication | Setup auth |
| `laravel/pint` | Code style fixer | Dev setup |
| `pgvector/pgvector-php` | pgvector binding | Khi implement embedding |
| `openai-php/client` | OpenAI SDK | Khi implement chatbot |
| `cloudinary/cloudinary_php` | Cloudinary SDK | Khi implement media upload |
| `spatie/laravel-permission` | RBAC (tùy chọn) | Hỏi trước khi cài — có thể tự implement |

### Node packages

Không có — frontend tách repo riêng. Laravel không cần Vite vì chỉ là API server.

### System dependencies

Đã config trong Docker:
- PHP 8.3 FPM (Alpine)
- Extensions: `pdo_pgsql`, `pgsql`, `redis`, `zip`, `intl`, `mbstring`, `gd`, `bcmath`, `opcache`, `pcntl`
- Composer 2
- Nginx 1.27 Alpine
- PostgreSQL 16 (image `pgvector/pgvector:pg16`)
- Redis 7 Alpine
- Mailpit latest

---

## Versioning & compatibility

- PHP 8.3 — native enums, readonly properties, typed class constants.
- Laravel 11 — minimalist `bootstrap/app.php`, không còn `Kernel.php`, middleware config trong bootstrap.
- PostgreSQL 16 — `pgvector` HNSW index requires pgvector >= 0.5.0.

**Không downgrade** các version này mà không hỏi trước.

---

## Open questions

- **Payment gateway cụ thể** — ảnh hưởng đến library và webhook signature verification logic.
- **Resend vs MailerSend** cho production — cả 2 đều có Laravel driver, chọn cái nào cost tốt hơn.
- **Monitoring** — Sentry? Laravel Telescope? Chưa quyết.
- **Cache strategy cho product catalog** — full cache với TTL, hoặc tag-based invalidation khi admin update.
