# 05 — Setup

> **Status:** Initial design reference.
> **Last updated:** 2026-04
> **Target:** Local development only. Production setup chưa scope.

---

## Prerequisites

- Docker Desktop hoặc Docker Engine + Docker Compose V2.
- Git.
- `make` (GNU Make).

**Không cần** cài PHP, Composer, PostgreSQL, Redis trên host — mọi thứ chạy trong container.

---

## Setup từ zero

### Bước 1 — Clone repo

```bash
git clone <repo-url> nestify
cd nestify
```

### Bước 2 — Tạo Laravel project skeleton (nếu chưa có)

Nếu repo đã có Laravel source code → skip bước này.

Nếu repo chỉ có config + docs (fresh scaffold), tạo Laravel skeleton trước:

```bash
# Chạy composer trong container tạm thời
docker run --rm -v $(pwd):/app -w /app composer:2 \
    create-project laravel/laravel:^13.0 tmp-laravel

# Move Laravel files lên root, giữ lại config/docs đã có
mv tmp-laravel/* tmp-laravel/.* . 2>/dev/null || true
rm -rf tmp-laravel
```

### Bước 3 — Chạy scaffold script tạo cấu trúc thư mục

```bash
chmod +x scaffold.sh
./scaffold.sh .
```

Script tạo các folder `app/Services/`, `app/Actions/`, `app/DTOs/`, etc., và placeholder files.

### Bước 4 — Config environment

```bash
cp .env.example .env
```

Mở `.env`, điền các secret:

- `CLOUDINARY_CLOUD_NAME`, `CLOUDINARY_API_KEY`, `CLOUDINARY_API_SECRET` — lấy từ Cloudinary dashboard.
- `GEMINI_API_KEY` — Google Cloud Console → bật "Generative Language API" → Credentials → API key (hoặc aistudio.google.com).
- `PAYMENT_GATEWAY_*` — skip nếu chưa chốt gateway.

Các giá trị còn lại (DB, Redis, Mail) đã có default phù hợp cho Docker Compose.

### Bước 5 — Build và start containers

```bash
make build       # Build PHP-FPM image
make up          # Start tất cả containers
```

Kiểm tra container đã healthy:

```bash
docker compose ps
```

Expected output: `app`, `nginx`, `db`, `redis`, `mailpit` đều `running` hoặc `healthy`.

### Bước 6 — Install Composer dependencies

```bash
docker compose exec app composer install
```

### Bước 7 — Generate app key

```bash
docker compose exec app php artisan key:generate
```

### Bước 8 — Enable pgvector extension

Migration đầu tiên phải tạo extension:

```php
// database/migrations/0001_01_01_000000_enable_vector_extension.php
public function up(): void
{
    DB::statement('CREATE EXTENSION IF NOT EXISTS vector');
}
```

Extension name là `vector` (không phải `pgvector` — đó là tên image). Image `pgvector/pgvector:pg16` đã ship extension sẵn, chỉ cần `CREATE EXTENSION`.

### Bước 9 — Chạy migrations

```bash
make migrate
```

Hoặc chạy fresh (drop all + migrate + seed):

```bash
make fresh
```

### Bước 10 — Verify

```bash
curl http://localhost:8080/api/health
# hoặc mở browser: http://localhost:8080
```

Mailpit UI: http://localhost:8025

---

## Daily workflow

```bash
make up              # Start containers
make logs            # Tail logs
make shell           # Bash trong app container
make migrate         # Chạy migration mới
make queue           # Start queue worker
make test            # Chạy test suite
make down            # Stop containers
```

Xem `Makefile` để biết full danh sách commands.

---

## Common tasks

### Tạo migration

```bash
docker compose exec app php artisan make:migration create_products_table
```

Sửa file trong `database/migrations/`, sau đó `make migrate`.

### Tạo model + migration + factory

```bash
docker compose exec app php artisan make:model Product -mf
```

### Tạo FormRequest

```bash
docker compose exec app php artisan make:request Product/CreateProductRequest
```

Lưu ý subfolder `Product/` sẽ được Laravel tạo tự động — match convention trong [`03-architecture.md`](03-architecture.md).

### Chạy scheduler manually

```bash
make schedule
```

Trong production, cron gọi `php artisan schedule:run` mỗi phút.

### Connect vào PostgreSQL

```bash
make db-shell
# hoặc: docker compose exec db psql -U furniture -d furniture
```

Kiểm tra pgvector:

```sql
SELECT extname, extversion FROM pg_extension WHERE extname = 'vector';
```

### Connect vào Redis

```bash
make redis-shell
```

---

## Troubleshooting

### Port conflict (8080, 5432, 6379 đã bị chiếm)

Edit `.env`:

```bash
APP_PORT=8081
DB_PORT=5433
REDIS_PORT=6380
```

Chạy `make down && make up`.

### Permission denied khi ghi vào `storage/` hoặc `bootstrap/cache/`

Trong container, user `www-data` cần quyền ghi. Từ host:

```bash
chmod -R 775 storage bootstrap/cache
```

### Container `db` không healthy

Check log: `docker compose logs db`.

Nếu volume bị corrupt: `docker compose down -v && make up` (⚠️ xóa toàn bộ data local).

### pgvector extension không tồn tại

Image phải là `pgvector/pgvector:pg16`, không phải `postgres:16`. Check `docker-compose.yml`.

### `opcache.validate_timestamps = 0` làm code không reload

File `docker/php/php.ini` phải có `opcache.validate_timestamps = 1` cho dev.

### Windows-specific

Docker Desktop on Windows yêu cầu WSL2 backend. Nếu thấy slow file I/O:

- Clone repo **vào WSL2 filesystem** (`\\wsl$\Ubuntu\home\<user>\projects\...`), không phải `C:\` drive qua mount.
- Config line endings: `git config --global core.autocrlf input` — tránh CRLF lẫn vào Bash script / `.env`.
- PowerShell path casing: Docker Compose trên Windows case-insensitive; giữ lowercase paths nhất quán để khớp Linux container.
- Nếu `scaffold.sh` không execute: `chmod +x scaffold.sh` bên trong container, hoặc chạy `bash scaffold.sh .` từ host.

---

## Seed data cho development

Seeder order:

1. `RolePermissionSeeder` — tạo roles + permissions baseline.
2. `CategorySeeder` — 2-level category tree (~10 lá, ~3 gốc).
3. `ProductSeeder` — **~200 products, ~500 variants** (đủ để smoke-test faceted filter + pagination).
4. `UserSeeder` — 1 admin + ~10 customers với mixed addresses.
5. `ReviewSeeder` (optional) — vài review approved/pending để test moderation + RAG pipeline.

```bash
make seed
```

---

## Khi cần reset hoàn toàn

```bash
docker compose down -v       # Stop + xóa volumes (data mất)
docker compose rm -f
make build
make up
make install
make fresh                   # Drop + migrate + seed
```

---

## Open questions

Đã close: seed volume (~200 products). Còn open: test DB strategy — xem [`07-testing.md`](07-testing.md) cho quyết định (separate `furniture_test` DB).
