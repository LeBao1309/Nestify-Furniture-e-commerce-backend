# 10 — Deployment & Migration Runbook

> **Status:** Hiện trạng thực tế (production đang chạy). Đây là doc vận hành —
> deploy + chạy migration lên server.
> **Last updated:** 2026-07-09
>
> **Setup lần đầu (VPS, GHCR, secrets, SSH key)** không lặp lại ở đây — xem
> [`../deploy-step.md`](../deploy-step.md) mục 1–5. Doc này lo phần **deploy
> thường lệ** và **release có migration**.
>
> **Cảnh báo reconciliation 2026-07-17:** policy vận hành hiện yêu cầu user tự chạy migration production,
> nhưng `docker/entrypoint.sh` (app PHP-FPM) **và** `scripts/deploy.sh` bước 4 đều đang tự chạy
> `migrate --force`. Đây là mismatch giữa policy và automation, không được xem là an toàn chỉ bằng sửa doc.
> Trước deploy production tiếp theo cần human xác nhận/disable cả hai điểm auto-migrate.

---

## 1. Hiện trạng hạ tầng (nguồn sự thật)

| Hạng mục | Giá trị thực tế |
|---|---|
| Cloud | **GCP Compute Engine** (1 VM, `e2-medium`, `asia-southeast1-a`) |
| OS | Ubuntu/Debian Trixie |
| Chạy app | Docker Compose (`docker-compose.yml` + `docker-compose.prod.yml`) tại `/opt/nestify` |
| Registry | **GHCR** — `ghcr.io/lebao1309/nestify-app` (owner phải lowercase) |
| Trigger deploy | Push/merge vào branch **`production`** → GitHub Actions |
| DB | **PostgreSQL 16 + pgvector** (`pgvector/pgvector:pg16`), self-hosted trong container `db` |
| Cache/session/queue-counter | Redis 7 (`redis:7-alpine`) |
| Reverse proxy | nginx (port 80; TLS/DNS chưa làm — xem `deploy-step.md` §9) |

Stack service (từ `docker-compose.prod.yml`):

| Container | Vai trò |
|---|---|
| `app` | PHP-FPM 8.4 (code baked vào image, KHÔNG mount `./src` ở prod) |
| `nginx` | Reverse proxy → PHP-FPM |
| `db` | PostgreSQL 16 + pgvector (volume riêng, KHÔNG bị deploy đụng) |
| `redis` | Cache + session + daily token counter |
| `queue` | `php artisan queue:work` |
| `scheduler` | vòng lặp `php artisan schedule:run` mỗi 60s |

---

> **`.env` production:** file điền-sẵn (có secret live) nằm ở **workspace root**
> `../../PROD-ENV-nestify.md` — nơi KHÔNG phải git repo nên không commit được. Nó
> chứa sẵn lệnh `cat > /opt/nestify/.env <<'EOF' …` để dán 1 phát lên VPS. **Tuyệt
> đối không copy secret thật vào bất kỳ file nào trong repo này.** Cấu trúc biến +
> giải thích: `../deploy-step.md` §4.3.

---

## 2. Deploy thường lệ (không có migration mới)

```bash
git checkout production
git merge dev            # hoặc merge nhánh feature đã review
git push origin production
```

Push xong, theo dõi ở **GitHub repo → Actions**. Pipeline (`.github/workflows/deploy.yml`) chạy 3 job tuần tự:

1. **test** — Postgres + Redis ephemeral, `migrate --env=testing --force`, `php artisan test`. **Fail test = không build, không deploy.**
2. **build** — build `docker/php/Dockerfile.prod`, push GHCR 2 tag `:<sha>` + `:latest`.
3. **deploy** — SSH vào VPS, chạy `bash /opt/nestify/scripts/deploy.sh <sha>`.

`deploy.sh` làm 6 bước (KHÔNG downtime db/redis):

| Bước | Hành động |
|---|---|
| [1/6] | `pull` image mới cho `app queue scheduler nginx` (KHÔNG pull db/redis) |
| [2/6] | `up -d --no-deps --no-build` các container app (db/redis giữ nguyên) |
| [3/6] | chờ tối đa 60s cho `app` phản hồi `php artisan --version` |
| **[4/6]** | **`php artisan migrate --force --no-interaction` ← migration chạy TỰ ĐỘNG ở đây** |
| [5/6] | `config:cache`, `route:cache`, `event:cache`, `storage:link --force`, `queue:restart` |
| [6/6] | dọn image cũ, giữ 5 image gần nhất |

> **Không làm theo automation này cho production cho tới khi reconciled.** Code hiện tự chạy migration
> hai lần tiềm năng (entrypoint rồi deploy step), trái policy “user tự chạy migration prod”.

---

## 3. Runbook: deploy một RELEASE CÓ MIGRATION

Dùng khi release chứa migration đổi schema (như batch sắp tới ở §4). Làm theo thứ tự.

### 3.1 Trước khi push (local)

- [ ] **Review từng migration** trong `src/database/migrations/` chưa deploy: có idempotent không? có `MODIFY`/`UNSIGNED` (cú pháp MySQL) lọt vào không? — Postgres sẽ nổ. (Đây chính là bug đã bắt được ở batch này, xem §4.)
- [ ] **Chạy full test BE** dưới sqlite Docker cho xanh (lệnh ở `docs/07-testing.md`). CI cũng chặn, nhưng bắt sớm ở local đỡ tốn vòng pipeline.
- [ ] Migration đổi cột theo kiểu **expand-contract** (§5): release này chỉ *thêm* (nullable) hoặc *backfill*, chưa drop cột mà code cũ còn đọc.

### 3.2 Backup DB (BẮT BUỘC với release đổi schema)

SSH vào VPS bằng key deploy, rồi:

```bash
cd /opt/nestify
# đọc user/db từ .env (tránh hardcode tên custom)
export $(grep -E '^(DB_USERNAME|DB_DATABASE)=' .env | xargs)
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec -T db \
  pg_dump -U "$DB_USERNAME" -Fc "$DB_DATABASE" \
  > ~/nestify-backup-$(date +%F-%H%M).dump
ls -lh ~/nestify-backup-*.dump      # xác nhận file có dung lượng > 0
```

Giữ file `.dump` này cho tới khi xác minh release ổn (§3.4). Đây là đường lùi nếu migration làm hỏng dữ liệu.

### 3.3 Deploy

```bash
git checkout production && git merge dev && git push origin production
```

Sau khi human đã vô hiệu hóa hai điểm auto-migrate, user chạy migration thủ công theo §3.5 và xem log:
- Log `→ [4/6] Running migrations...` phải kết thúc bằng danh sách `Migrating/Migrated` **không có dòng lỗi**.
- Nếu bước [4/6] fail: pipeline dừng, app đã restart bằng image mới nhưng schema chưa xong → **xử lý ngay theo §6 (rollback)**.

### 3.4 Xác minh sau deploy

```bash
# trên VPS
cd /opt/nestify
CC="docker compose -f docker-compose.yml -f docker-compose.prod.yml"
$CC exec -T app php artisan migrate:status | tail -20   # tất cả [Ran]
$CC ps                                                  # app/queue/scheduler/nginx Up
$CC logs --tail=50 app                                  # không có stacktrace
```

- [ ] `migrate:status`: các migration của release ở trạng thái **Ran**.
- [ ] Smoke test qua FE/đường public: trang admin ảnh, gán ảnh sản phẩm, category, giỏ hàng từ Room Planner (các luồng batch này đụng tới).
- [ ] Xong & ổn định → có thể xoá file backup cũ.

### 3.5 (Tuỳ chọn) chạy migration THỦ CÔNG thay vì tự động

Nếu muốn kiểm soát chặt (deploy code trước, xem xét, rồi mới migrate), tạm thời bỏ bước [4/6] khỏi lần deploy đó rồi tự chạy:

```bash
cd /opt/nestify
CC="docker compose -f docker-compose.yml -f docker-compose.prod.yml"
$CC exec -T app php artisan migrate --force --no-interaction --pretend  # xem SQL trước, KHÔNG ghi
$CC exec -T app php artisan migrate --force --no-interaction            # chạy thật
```

`--pretend` in ra SQL sẽ chạy mà không đụng DB — cách an toàn để soi trước một release đổi schema lớn.

---

## 4. Batch migration sắp tới (release hiện tại)

5 migration chưa deploy, chạy **theo thứ tự tên file**. Tất cả là additive/backfill — an toàn expand-contract với dữ liệu đang có.

| # | File | Làm gì | An toàn dữ liệu |
|---|---|---|---|
| 1 | `2026_07_08_000000_add_variant_id_to_product_media_table` | Thêm cột `variant_id` nullable vào `product_media` (ảnh theo từng biến thể). | NULL = ảnh dùng chung mọi biến thể → **mọi row cũ vẫn hợp lệ**. `nullOnDelete` (xoá biến thể → ảnh về dùng-chung, không mất ảnh). |
| 2 | `2026_07_08_000001_add_room_scene_id_to_cart_items_table` | Thêm `room_scene_id` nullable vào `cart_items` (item đến từ Room Planner). | NULL = item ngoài ngữ cảnh phòng (mặc định hôm nay). `nullOnDelete`. |
| 3 | `2026_07_09_000000_create_media_assets_table` | Tạo bảng `media_assets` (asset ảnh tái dùng — Media Library). | Bảng mới, không đụng dữ liệu cũ. |
| 4 | `2026_07_09_000001_add_media_asset_id_to_product_media_and_categories` | Thêm FK `media_asset_id` **nullable** vào `product_media` (restrictOnDelete) + `categories` (nullOnDelete). | Nullable ở bước này → chưa ràng buộc row cũ; #5 mới backfill + siết. |
| 5 | `2026_07_09_000002_backfill_media_assets` | **Data migration:** mỗi row `product_media`/`categories` có ảnh → tạo `media_assets` tương ứng, gán `media_asset_id`; rồi **drop** cột `cloudinary_id/url/type/alt_text` khỏi `product_media` và siết `media_asset_id` NOT NULL. | Có guard `whereNull('media_asset_id')` → **chạy lại được** (idempotent phần backfill). Đây là migration nặng nhất — backup ở §3.2 chính là để phòng nó. |

### ⚠️ Bug đã bắt & vá trong batch này

Migration #5 ban đầu siết NOT NULL bằng:

```php
DB::statement('ALTER TABLE product_media MODIFY media_asset_id BIGINT UNSIGNED NOT NULL');
```

`MODIFY` và `UNSIGNED` là **cú pháp MySQL** — Postgres (prod) không có → migration sẽ **nổ syntax error giữa chừng** ở bước [4/6], để lại schema nửa vời. **Đã vá** thành nhánh theo driver:

```php
$driver = DB::getDriverName();
if ($driver === 'pgsql') {
    DB::statement('ALTER TABLE product_media ALTER COLUMN media_asset_id SET NOT NULL');
} elseif ($driver === 'mysql' || $driver === 'mariadb') {
    DB::statement('ALTER TABLE product_media MODIFY media_asset_id BIGINT UNSIGNED NOT NULL');
}
// sqlite (test): bỏ qua — không ALTER cột tại chỗ được
```

> **Bài học chung:** mọi `DB::statement()` DDL thô trong migration phải đúng
> phương ngữ Postgres cho prod. Đừng tin cú pháp MySQL mặc định. Ưu tiên dùng
> Schema builder của Laravel; khi buộc phải raw thì branch theo `getDriverName()`.

Sau deploy, kiểm nhanh migration #5 đã hoàn tất đúng:

```bash
CC="docker compose -f docker-compose.yml -f docker-compose.prod.yml"
# cột cũ đã bị drop, media_asset_id NOT NULL:
$CC exec -T db psql -U "$DB_USERNAME" -d "$DB_DATABASE" -c "\d product_media"
```

---

## 5. Quy tắc migration an toàn (expand-contract)

Vì migration chạy **không người canh** ngay sau khi image mới lên (bước [2/6] restart app *trước* [4/6] migrate), schema và code phải tương thích cả hai chiều trong khoảnh khắc chuyển giao:

- **Chỉ thêm, đừng đổi/xoá trong 1 release.** Muốn đổi/xoá cột → tách 2 release:
  1. Release N: thêm cột mới (nullable) + code ghi cả 2 (dual-write).
  2. Release N+1: đọc từ cột mới, rồi mới drop cột cũ.
- **Migration forward-only.** `down()` có thể có để test local, nhưng prod **không rollback bằng `migrate:rollback`** — đường lùi là restore backup (§6).
- **Idempotent.** Data-backfill phải lọc row chưa xử lý (`whereNull(...)`) để chạy lại được nếu đứt giữa chừng.
- **Cột NOT NULL thêm mới** phải có default hoặc được backfill trong cùng migration trước khi siết — nếu không, code cũ (đang chạy ở khe [2/6]→[4/6]) insert sẽ lỗi.

---

## 6. Rollback

**Code (không đụng schema):** trỏ lại image tag cũ và deploy lại.

```bash
cd /opt/nestify
CC="docker compose -f docker-compose.yml -f docker-compose.prod.yml"
export IMAGE_TAG=<sha-cũ-đã-chạy-ổn>     # xem GHCR hoặc lịch sử Actions
$CC pull app queue scheduler nginx
$CC up -d --no-deps --no-build app queue scheduler nginx
$CC exec -T app php artisan config:cache && $CC exec -T app php artisan queue:restart
```

**Schema hỏng (migration nửa vời / mất dữ liệu):** restore từ backup §3.2.

```bash
cd /opt/nestify
CC="docker compose -f docker-compose.yml -f docker-compose.prod.yml"
export $(grep -E '^(DB_USERNAME|DB_DATABASE)=' .env | xargs)
# CẢNH BÁO: xoá sạch DB hiện tại rồi nạp lại từ dump. Chỉ làm khi chắc chắn.
$CC exec -T db dropdb -U "$DB_USERNAME" "$DB_DATABASE"
$CC exec -T db createdb -U "$DB_USERNAME" "$DB_DATABASE"
$CC exec -T db pg_restore -U "$DB_USERNAME" -d "$DB_DATABASE" < ~/nestify-backup-<timestamp>.dump
```

Sau restore: deploy lại image tag cũ (tương thích với schema cũ), rồi mới điều tra migration lỗi ở local.

---

## 7. Backup định kỳ (khuyến nghị, chưa tự động hoá)

Thêm cron trên host (VM) cho backup hằng đêm:

```cron
0 19 * * * cd /opt/nestify && export $(grep -E '^(DB_USERNAME|DB_DATABASE)=' .env | xargs) && \
  docker compose -f docker-compose.yml -f docker-compose.prod.yml exec -T db \
  pg_dump -U "$DB_USERNAME" -Fc "$DB_DATABASE" | gzip \
  > /opt/nestify/backups/db-$(date +\%F).dump.gz
```

> `19:00 UTC ≈ 02:00 giờ VN`. Giữ 7 bản ngày + 4 bản tuần; dọn bằng `find ... -mtime +7 -delete`.
> Đẩy lên GCS (`gsutil cp`) khi có bucket — hiện tại backup nằm ngay trên VM là single-point-of-failure.

---

## 8. TLS / DNS

Chưa làm — API hiện chỉ truy cập qua IP ngoài của VM (`APP_URL=http://<VM_EXTERNAL_IP>`). Quy trình bật domain + HTTPS: xem `deploy-step.md` §9.

---

## Liên quan
- One-time setup (VPS/GHCR/secret/SSH): [`../deploy-step.md`](../deploy-step.md)
- Chạy test BE trước khi deploy: [`07-testing.md`](07-testing.md)
- Code-path từng feature (gồm Media Library, per-variant image, planner→cart): [`14-workflows.md`](14-workflows.md)
- Quyết định hạ tầng còn treo (staging, blue-green, CDN): [`decisions-pending.md`](decisions-pending.md)
</content>
</invoke>
