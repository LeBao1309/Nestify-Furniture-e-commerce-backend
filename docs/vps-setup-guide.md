# VPS Setup Guide — Nestify Backend

Hướng dẫn từng bước để deploy **Nestify** (Laravel 13 / PHP 8.3) lên GCP e2-medium.

> **Giai đoạn 1:** GCP e2-medium → hết hạn 26/7/2026
> **Giai đoạn 2:** Sau bảo vệ → đổi 3 GitHub Secrets là xong, không sửa code gì.

---

## Tổng quan kiến trúc

```
GitHub push → production branch
       │
       ▼
GitHub Actions (3 jobs)
  [1] test   — PHP 8.3 + PostgreSQL + Redis service containers
  [2] build  — docker buildx → push image lên ghcr.io
  [3] deploy — SSH vào VPS → chạy deploy.sh <sha>
       │
       ▼
VPS /opt/nestify/
  docker-compose.yml          ← base
  docker-compose.prod.yml     ← prod overlay
  docker/nginx/prod.conf
  docker/php/php.prod.ini
  .env                        ← KHÔNG commit, copy từ .env.production.example
  scripts/deploy.sh
       │
       ▼
Containers: app (PHP-FPM) · nginx · db (PostgreSQL+pgvector) · redis · queue · scheduler
```

---

## Phần A — Chuẩn bị trước khi có VPS

### A1. Generate SSH deploy key (1 lần duy nhất, chạy trên máy local)

```bash
ssh-keygen -t ed25519 -C "nestify-github-actions" -f ~/.ssh/nestify_deploy
```

Tạo ra 2 file:
- `~/.ssh/nestify_deploy` → private key (sẽ paste vào GitHub Secret)
- `~/.ssh/nestify_deploy.pub` → public key (sẽ thêm vào VPS)

Xem nội dung private key để copy sau:
```bash
cat ~/.ssh/nestify_deploy
```

### A2. Tạo branch production

```bash
git checkout -b production
git push -u origin production
git checkout dev
```

### A3. Thêm GitHub Secrets

Vào: **GitHub repo → Settings → Secrets and variables → Actions → New repository secret**

| Secret name | Giá trị |
|---|---|
| `GCP_SSH_HOST` | IP public của GCP VM (điền sau khi tạo VM) |
| `GCP_SSH_USER` | `ubuntu` (hoặc username GCP account) |
| `GCP_SSH_KEY` | Toàn bộ nội dung `~/.ssh/nestify_deploy` |

> Bước A3 cần hoàn thành trước khi trigger deploy lần đầu.

---

## Phần B — Setup VPS (chạy 1 lần)

### B1. Tạo GCP VM

Trong Google Cloud Console:
- **Machine type:** e2-medium (2 vCPU, 4 GB RAM)
- **OS:** Ubuntu 22.04 LTS
- **Boot disk:** 30 GB SSD
- **Firewall:** Allow HTTP (port 80), Allow HTTPS (port 443)
- **SSH:** Thêm public key `~/.ssh/nestify_deploy.pub` vào VM metadata

Lấy External IP sau khi VM tạo xong → điền vào GitHub Secret `GCP_SSH_HOST`.

### B2. Thêm public key vào VPS

```bash
ssh-copy-id -i ~/.ssh/nestify_deploy.pub ubuntu@YOUR_VPS_IP
```

Kiểm tra kết nối:
```bash
ssh -i ~/.ssh/nestify_deploy ubuntu@YOUR_VPS_IP
```

### B3. Copy project files lên VPS

Chạy từ thư mục gốc project trên máy local:

```bash
VPS=ubuntu@YOUR_VPS_IP

# Tạo thư mục trên VPS trước
ssh $VPS "mkdir -p /opt/nestify/docker/nginx /opt/nestify/docker/php /opt/nestify/scripts"

# Copy files cần thiết
scp docker-compose.yml docker-compose.prod.yml $VPS:/opt/nestify/
scp docker/nginx/prod.conf $VPS:/opt/nestify/docker/nginx/
scp docker/php/php.prod.ini $VPS:/opt/nestify/docker/php/
scp scripts/setup-vps.sh scripts/deploy.sh $VPS:/opt/nestify/scripts/
scp .env.production.example $VPS:/opt/nestify/
```

### B4. Chạy bootstrap script

SSH vào VPS:
```bash
ssh ubuntu@YOUR_VPS_IP
```

Chạy setup (cài Docker + UFW + tạo thư mục):
```bash
sudo bash /opt/nestify/scripts/setup-vps.sh
```

Script làm 6 việc:
1. Update Ubuntu packages
2. Cài Docker Engine (CE + Compose plugin)
3. Thêm user `ubuntu` vào group `docker`
4. Tạo thư mục `/opt/nestify/` với đúng permissions
5. Cấu hình UFW (chỉ mở port 22, 80, 443)
6. In hướng dẫn tiếp theo

Sau khi script chạy xong, **logout và login lại** để group `docker` có hiệu lực:
```bash
exit
ssh ubuntu@YOUR_VPS_IP
```

Kiểm tra Docker:
```bash
docker ps   # phải không báo lỗi permission
```

### B5. Tạo file .env trên VPS

```bash
cp /opt/nestify/.env.production.example /opt/nestify/.env
nano /opt/nestify/.env
```

Điền các giá trị bắt buộc:

```bash
# Bắt buộc điền
APP_KEY=           # chạy: php artisan key:generate --show  (xem bước B6)
APP_URL=http://YOUR_VPS_IP

DB_PASSWORD=       # đặt mật khẩu mạnh, ví dụ: openssl rand -base64 32

# Điền thông tin email (Mailgun/Gmail/SMTP khác)
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=

# Điền API keys đã có
CLOUDINARY_CLOUD_NAME=
CLOUDINARY_API_KEY=
CLOUDINARY_API_SECRET=
OPENAI_API_KEY=
PAYOS_CLIENT_ID=
PAYOS_API_KEY=
PAYOS_CHECKSUM_KEY=
STRIPE_SECRET_KEY=
STRIPE_WEBHOOK_SECRET=

# Giữ nguyên
GHCR_OWNER=lequanggiabao
IMAGE_TAG=latest
```

Phân quyền file:
```bash
chmod 600 /opt/nestify/.env
```

### B6. Generate APP_KEY

Cần chạy 1 lần để lấy key:
```bash
docker run --rm php:8.3-alpine php -r "echo 'base64:' . base64_encode(random_bytes(32)) . PHP_EOL;"
```

Copy output → paste vào `APP_KEY=` trong `/opt/nestify/.env`.

---

## Phần C — First Deploy

### C1. Login vào GitHub Container Registry trên VPS

```bash
# Thay YOUR_GITHUB_TOKEN bằng Personal Access Token có scope: read:packages
echo "YOUR_GITHUB_TOKEN" | docker login ghcr.io -u lequanggiabao --password-stdin
```

> Tạo GitHub PAT tại: **GitHub → Settings → Developer settings → Personal access tokens → Tokens (classic)** → scope `read:packages`.

### C2. Trigger deploy từ máy local

```bash
git checkout production
git merge dev
git push origin production
```

GitHub Actions sẽ tự động:
1. Chạy tests
2. Build Docker image → push lên `ghcr.io/lequanggiabao/nestify-app:<sha>`
3. SSH vào VPS → chạy `deploy.sh <sha>`

Theo dõi tại: **GitHub repo → Actions tab**.

### C3. Nếu muốn chạy first deploy thủ công (không qua GitHub Actions)

Trên VPS:
```bash
cd /opt/nestify

# Pull image (lần đầu có thể lâu)
IMAGE_TAG=latest docker compose -f docker-compose.yml -f docker-compose.prod.yml pull app

# Khởi động tất cả services
IMAGE_TAG=latest docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d

# Chờ DB healthy rồi chạy migrations
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec app php artisan migrate --force

# Cache + storage link
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec app php artisan config:cache
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec app php artisan route:cache
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec app php artisan storage:link --force
```

### C4. Kiểm tra hoạt động

```bash
# Tất cả containers phải Up
docker compose -f /opt/nestify/docker-compose.yml -f /opt/nestify/docker-compose.prod.yml ps

# Test API
curl http://YOUR_VPS_IP/api/health
# hoặc
curl -s http://YOUR_VPS_IP | head -5
```

---

## Phần D — Vận hành hàng ngày

### Xem logs

```bash
cd /opt/nestify

# Tất cả services
docker compose -f docker-compose.yml -f docker-compose.prod.yml logs -f

# Chỉ app (PHP errors)
docker compose -f docker-compose.yml -f docker-compose.prod.yml logs -f app

# Nginx access/error
docker compose -f docker-compose.yml -f docker-compose.prod.yml logs -f nginx

# Queue worker
docker compose -f docker-compose.yml -f docker-compose.prod.yml logs -f queue
```

### Chạy artisan commands

```bash
cd /opt/nestify
COMPOSE="docker compose -f docker-compose.yml -f docker-compose.prod.yml"

# Tinker
$COMPOSE exec app php artisan tinker

# Xem failed jobs
$COMPOSE exec app php artisan queue:failed

# Retry failed jobs
$COMPOSE exec app php artisan queue:retry all

# Clear cache
$COMPOSE exec app php artisan cache:clear
```

### Rollback

Nếu deploy mới lỗi, đổi lại `IMAGE_TAG` về SHA cũ:
```bash
cd /opt/nestify
OLD_SHA=abc1234   # SHA của image cũ muốn quay lại

IMAGE_TAG=$OLD_SHA docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --no-deps app queue scheduler nginx
```

### Restart từng service

```bash
cd /opt/nestify
docker compose -f docker-compose.yml -f docker-compose.prod.yml restart app
docker compose -f docker-compose.yml -f docker-compose.prod.yml restart nginx
```

---

## Phần E — Backup Database

Chạy thủ công:
```bash
cd /opt/nestify
docker compose -f docker-compose.yml -f docker-compose.prod.yml exec -T db \
  pg_dump -U furniture furniture | gzip > /opt/nestify/backups/furniture-$(date +%F).sql.gz
```

Tạo thư mục backup trước:
```bash
mkdir -p /opt/nestify/backups
```

---

## Phần F — Migrate sang Azure (sau bảo vệ)

Chỉ cần 3 bước:

### F1. Tạo Azure VM

- Ubuntu 22.04 LTS, B2s (2 vCPU, 4 GB RAM)
- Mở port 22, 80, 443

### F2. Setup VPS mới (lặp lại Phần B)

Chạy toàn bộ Phần A2 → B6 trên Azure VM.

### F3. Cập nhật GitHub Secrets

Vào **GitHub repo → Settings → Secrets and variables → Actions**, sửa 3 secrets:

| Secret | Giá trị mới |
|---|---|
| `GCP_SSH_HOST` | Azure VM IP |
| `GCP_SSH_USER` | Azure VM username |
| `GCP_SSH_KEY` | Azure VM SSH private key |

Push code là tự động deploy lên Azure.

---

## Troubleshooting

### Container không start

```bash
# Xem chi tiết lỗi
docker compose -f docker-compose.yml -f docker-compose.prod.yml logs app
docker compose -f docker-compose.yml -f docker-compose.prod.yml logs db
```

### Port 80 không accessible

```bash
# Kiểm tra nginx chạy chưa
docker compose -f docker-compose.yml -f docker-compose.prod.yml ps nginx

# Kiểm tra UFW
sudo ufw status

# Test nội bộ
curl http://localhost
```

### Database connection refused

```bash
# Kiểm tra db container healthy chưa
docker compose -f docker-compose.yml -f docker-compose.prod.yml ps db

# Xem .env có đúng không
grep DB_ /opt/nestify/.env
```

### Image pull failed (ghcr.io 401)

```bash
# Login lại ghcr.io
echo "YOUR_GITHUB_TOKEN" | docker login ghcr.io -u lequanggiabao --password-stdin
```

### Hết disk space

```bash
# Xem disk usage
df -h

# Xóa images cũ không dùng
docker image prune -a --filter "until=72h"
```
