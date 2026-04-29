# VPS Setup Guide — Nestify Backend

> Làm theo thứ tự từ trên xuống. Mỗi bước có ghi rõ chạy ở đâu.
> Những chỗ cần thay giá trị được đánh dấu `YOUR_...`.

---

## Giai đoạn 0 — Trước khi có VPS (chạy trên máy local)

### 0.1 · Tạo SSH deploy key

Mở Git Bash, chạy:

```bash
ssh-keygen -t ed25519 -C "nestify-deploy" -f ~/.ssh/nestify_deploy -N ""
```

Xem và copy **private key** (sẽ dùng ở bước 0.3):

```bash
cat ~/.ssh/nestify_deploy
```

Xem và copy **public key** (sẽ paste vào GCP ở bước 1.2):

```bash
cat ~/.ssh/nestify_deploy.pub
```

---

### 0.2 · Tạo branch production

```bash
git checkout -b production
git push -u origin production
git checkout dev
```

---

### 0.3 · Thêm GitHub Secrets

Vào: **GitHub repo → Settings → Secrets and variables → Actions → New repository secret**

Tạo 2 secret trước (secret thứ 3 — IP — điền sau khi có VPS):

**Secret 1:**
- Name: `GCP_SSH_USER`
- Value: `ubuntu`

**Secret 2:**
- Name: `GCP_SSH_KEY`
- Value: dán toàn bộ nội dung `~/.ssh/nestify_deploy` (bắt đầu bằng `-----BEGIN OPENSSH PRIVATE KEY-----`)

---

### 0.4 · Tạo GitHub Personal Access Token (để pull image từ ghcr.io)

Vào: **GitHub → Settings → Developer settings → Personal access tokens → Tokens (classic) → Generate new token (classic)**

- Note: `nestify-ghcr-read`
- Expiration: No expiration (hoặc 1 năm)
- Scope: tích **`read:packages`**

Nhấn Generate → **Copy token ngay** (chỉ hiện 1 lần), lưu lại để dùng ở bước 3.5.

---

## Giai đoạn 1 — Tạo VPS trên GCP

### 1.1 · Tạo VM instance

Vào **Google Cloud Console → Compute Engine → VM instances → CREATE INSTANCE**

Điền như sau:

| Trường | Giá trị |
|---|---|
| Name | `nestify-prod` |
| Region | `asia-southeast1` (Singapore) |
| Zone | `asia-southeast1-b` |
| Machine type | `e2-medium` |
| Boot disk OS | Ubuntu 22.04 LTS |
| Boot disk size | `30 GB` (SSD) |
| Firewall | Tích **Allow HTTP traffic** và **Allow HTTPS traffic** |

Nhấn **CREATE**.

---

### 1.2 · Thêm SSH public key vào VM

Sau khi VM tạo xong, vào **VM instance → Edit → SSH Keys → Add item**

Dán nội dung `~/.ssh/nestify_deploy.pub` (dạng `ssh-ed25519 AAAA... nestify-deploy`) vào ô → nhấn Save.

---

### 1.3 · Lấy External IP

Trong danh sách VM instances, cột **External IP** → copy IP (ví dụ `34.x.x.x`).

---

### 1.4 · Thêm GitHub Secret còn lại

Vào lại **GitHub repo → Settings → Secrets and variables → Actions → New repository secret**

**Secret 3:**
- Name: `GCP_SSH_HOST`
- Value: IP vừa copy (ví dụ `34.x.x.x`)

---

### 1.5 · Kiểm tra SSH kết nối được

```bash
ssh -i ~/.ssh/nestify_deploy ubuntu@YOUR_VPS_IP
```

Nếu vào được → gõ `exit` để thoát ra. Tiếp tục bước tiếp theo.

---

## Giai đoạn 2 — Copy project files lên VPS (chạy trên máy local)

Thay `YOUR_VPS_IP` bằng IP thực:

```bash
VPS="ubuntu@YOUR_VPS_IP"
```

Tạo thư mục cần thiết trên VPS:

```bash
ssh -i ~/.ssh/nestify_deploy $VPS \
  "mkdir -p /opt/nestify/docker/nginx /opt/nestify/docker/php /opt/nestify/scripts /opt/nestify/backups"
```

Copy files (chạy từ thư mục gốc project `BE_Nestify/`):

```bash
scp -i ~/.ssh/nestify_deploy \
  docker-compose.yml \
  docker-compose.prod.yml \
  .env.production.example \
  $VPS:/opt/nestify/

scp -i ~/.ssh/nestify_deploy \
  docker/nginx/prod.conf \
  $VPS:/opt/nestify/docker/nginx/

scp -i ~/.ssh/nestify_deploy \
  docker/php/php.prod.ini \
  $VPS:/opt/nestify/docker/php/

scp -i ~/.ssh/nestify_deploy \
  scripts/setup-vps.sh \
  scripts/deploy.sh \
  $VPS:/opt/nestify/scripts/
```

---

## Giai đoạn 3 — Setup VPS (SSH vào VPS, chạy từng lệnh)

SSH vào VPS:

```bash
ssh -i ~/.ssh/nestify_deploy ubuntu@YOUR_VPS_IP
```

> Từ bước 3.1 đến hết Giai đoạn 3: tất cả lệnh chạy BÊN TRONG VPS.

---

### 3.1 · Chạy bootstrap script

```bash
sudo bash /opt/nestify/scripts/setup-vps.sh
```

Đợi script chạy xong (2–5 phút, cài Docker + UFW).

---

### 3.2 · Logout và login lại để docker group có hiệu lực

```bash
exit
```

```bash
ssh -i ~/.ssh/nestify_deploy ubuntu@YOUR_VPS_IP
```

Kiểm tra Docker hoạt động (không báo lỗi permission):

```bash
docker ps
```

Output mong đợi: `CONTAINER ID   IMAGE   COMMAND   ...` (dòng header, không có lỗi).

---

### 3.3 · Tạo file .env

```bash
cp /opt/nestify/.env.production.example /opt/nestify/.env
nano /opt/nestify/.env
```

Trong nano, điền các giá trị sau (dùng mũi tên di chuyển, `Ctrl+O` để save, `Ctrl+X` để thoát):

```
APP_KEY=           ← để trống, sẽ điền ở bước 3.4
APP_URL=http://YOUR_VPS_IP

DB_PASSWORD=       ← tự đặt mật khẩu mạnh (ví dụ: P@ssw0rd_nestify_2026)

FRONTEND_URL=https://YOUR_APP.vercel.app   ← URL frontend Vercel của bạn

MAIL_HOST=         ← điền nếu có, để trống nếu chưa cần
MAIL_USERNAME=
MAIL_PASSWORD=

CLOUDINARY_CLOUD_NAME=    ← điền từ Cloudinary dashboard
CLOUDINARY_API_KEY=
CLOUDINARY_API_SECRET=

OPENAI_API_KEY=    ← điền nếu đã có

PAYOS_CLIENT_ID=
PAYOS_API_KEY=
PAYOS_CHECKSUM_KEY=

STRIPE_PUBLIC_KEY=
STRIPE_SECRET_KEY=
STRIPE_WEBHOOK_SECRET=
```

Những giá trị còn lại giữ nguyên mặc định.

Phân quyền file:

```bash
chmod 600 /opt/nestify/.env
```

---

### 3.4 · Generate APP_KEY và điền vào .env

```bash
docker run --rm php:8.3-alpine php -r \
  "echo 'base64:' . base64_encode(random_bytes(32)) . PHP_EOL;"
```

Copy output (dạng `base64:xxxxxx...`), rồi điền vào .env:

```bash
nano /opt/nestify/.env
```

Tìm dòng `APP_KEY=` → paste giá trị vừa copy → `Ctrl+O` → `Ctrl+X`.

Kiểm tra APP_KEY đã có:

```bash
grep APP_KEY /opt/nestify/.env
```

Output phải có dạng: `APP_KEY=base64:xxxxxxxx...`

---

### 3.5 · Login vào GitHub Container Registry

Thay `YOUR_GITHUB_TOKEN` bằng token tạo ở bước 0.4:

```bash
echo "YOUR_GITHUB_TOKEN" | docker login ghcr.io -u lequanggiabao --password-stdin
```

Output mong đợi: `Login Succeeded`

---

## Giai đoạn 4 — First Deploy

### 4.1 · Pull image lần đầu (VPS)

Vẫn đang ở trong VPS:

```bash
cd /opt/nestify

IMAGE_TAG=latest \
  docker compose -f docker-compose.yml -f docker-compose.prod.yml pull app
```

> Lần đầu kéo image ~300–500 MB, đợi vài phút.

---

### 4.2 · Khởi động tất cả containers

```bash
IMAGE_TAG=latest \
  docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d
```

Đợi 10 giây rồi kiểm tra:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml ps
```

Output mong đợi — tất cả services phải `Up` hoặc `healthy`:

```
NAME                 STATUS
furniture_app        Up (healthy)
furniture_nginx      Up
furniture_db         Up (healthy)
furniture_redis      Up (healthy)
```

Nếu có service `Exit` → xem log: `docker compose -f docker-compose.yml -f docker-compose.prod.yml logs <tên_service>`

---

### 4.3 · Chạy migrations lần đầu

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  exec app php artisan migrate --force
```

---

### 4.4 · Cache config + tạo storage symlink

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  exec app php artisan config:cache

docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  exec app php artisan route:cache

docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  exec app php artisan storage:link --force
```

---

### 4.5 · Kiểm tra API hoạt động

Từ **máy local**, chạy:

```bash
curl http://YOUR_VPS_IP/api/health
```

Hoặc mở trình duyệt vào `http://YOUR_VPS_IP`.

Nếu trả về JSON (kể cả 404) → Nginx + PHP-FPM đang chạy đúng.

---

## Giai đoạn 5 — Kích hoạt CI/CD tự động

Từ bây giờ, mỗi lần muốn deploy chỉ cần chạy trên **máy local**:

```bash
git checkout production
git merge dev
git push origin production
git checkout dev
```

GitHub Actions sẽ tự động: test → build image → push ghcr.io → SSH vào VPS → deploy.

Theo dõi tại: **GitHub repo → Actions tab**.

---

## Lệnh hay dùng khi vận hành (chạy trên VPS)

```bash
cd /opt/nestify
COMPOSE="docker compose -f docker-compose.yml -f docker-compose.prod.yml"

# Xem trạng thái containers
$COMPOSE ps

# Xem logs realtime
$COMPOSE logs -f app
$COMPOSE logs -f nginx
$COMPOSE logs -f queue

# Chạy artisan command
$COMPOSE exec app php artisan <command>

# Restart service
$COMPOSE restart app
$COMPOSE restart nginx

# Rollback về SHA cũ
IMAGE_TAG=<OLD_SHA> $COMPOSE up -d --no-deps app queue scheduler nginx

# Backup database thủ công
$COMPOSE exec -T db pg_dump -U furniture furniture \
  | gzip > /opt/nestify/backups/backup-$(date +%F-%H%M).sql.gz
```

---

## Giai đoạn 6 — Migrate sang Azure (sau bảo vệ)

Chỉ 3 việc:

**6.1** Tạo Azure VM (Ubuntu 22.04, B2s, mở port 22/80/443).

**6.2** Lặp lại Giai đoạn 0.1 → Giai đoạn 4 trên Azure VM mới.

**6.3** Vào **GitHub repo → Settings → Secrets → Actions**, cập nhật 3 secrets:

| Secret | Giá trị mới |
|---|---|
| `GCP_SSH_HOST` | Azure VM IP |
| `GCP_SSH_USER` | Azure VM username |
| `GCP_SSH_KEY` | Azure VM SSH private key |

Push code → tự động deploy lên Azure.

---

## Troubleshooting nhanh

| Triệu chứng | Lệnh kiểm tra | Fix |
|---|---|---|
| `docker ps` báo permission | `groups` xem có `docker` chưa | `newgrp docker` hoặc logout/login lại |
| Container `Exit 1` | `$COMPOSE logs <service>` | Xem log, thường do .env sai |
| Port 80 không mở | `sudo ufw status` | `sudo ufw allow 80/tcp` |
| `ghcr.io` pull failed 401 | — | Lặp lại bước 3.5 |
| `APP_KEY` trống → 500 error | `grep APP_KEY /opt/nestify/.env` | Lặp lại bước 3.4 |
| DB connection refused | `$COMPOSE logs db` | Đợi db healthy, kiểm tra `DB_PASSWORD` trong .env |
