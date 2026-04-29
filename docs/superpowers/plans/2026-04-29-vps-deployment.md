# VPS Deployment Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tạo toàn bộ infrastructure files để deploy Laravel 13 backend lên GCP e2-medium VPS qua GitHub Actions CI/CD với Docker Compose.

**Architecture:** Push lên branch `production` → GitHub Actions chạy 3 jobs (test → build → deploy) → SSH vào VPS → pull image từ ghcr.io → restart containers. Tất cả services (PHP-FPM, Nginx, PostgreSQL, Redis, queue, scheduler) chạy trong Docker Compose trên 1 VM.

**Tech Stack:** Docker Compose v2, PHP 8.3-FPM Alpine, Nginx 1.27 Alpine, PostgreSQL 16 + pgvector, Redis 7, GitHub Actions, ghcr.io, appleboy/ssh-action.

---

## Task 1: `.dockerignore`

**Files:**
- Create: `.dockerignore`

- [ ] **Step 1: Tạo `.dockerignore`**

```
vendor/
node_modules/
.git/
.github/
.env
.env.*
!.env.example
storage/logs/
storage/framework/cache/
storage/framework/sessions/
storage/framework/views/
bootstrap/cache/
*.log
docker-compose*.yml
docs/
tests/
.phpunit.result.cache
```

- [ ] **Step 2: Commit**

```bash
git add .dockerignore
git commit -m "chore: add .dockerignore for production builds"
```

---

## Task 2: PHP Production Config

**Files:**
- Create: `docker/php/php.prod.ini`

- [ ] **Step 1: Tạo `docker/php/php.prod.ini`**

```ini
; =============================================================
; PRODUCTION — PHP overrides
; =============================================================

upload_max_filesize = 64M
post_max_size = 72M
memory_limit = 256M
max_execution_time = 60

; OPcache — validate_timestamps=0 là điểm khác biệt quan trọng so với dev
opcache.enable = 1
opcache.validate_timestamps = 0
opcache.max_accelerated_files = 10000
opcache.memory_consumption = 128
opcache.interned_strings_buffer = 8
opcache.fast_shutdown = 1

; Không hiển thị lỗi trong production
display_errors = Off
display_startup_errors = Off
error_reporting = E_ALL & ~E_DEPRECATED & ~E_STRICT

date.timezone = Asia/Ho_Chi_Minh
```

- [ ] **Step 2: Commit**

```bash
git add docker/php/php.prod.ini
git commit -m "chore: add production PHP config (opcache, no display_errors)"
```

---

## Task 3: Production Dockerfile

**Files:**
- Create: `docker/php/Dockerfile.prod`

Dockerfile.prod bakes source code vào image, khác dev Dockerfile (không COPY code, dùng bind mount).

- [ ] **Step 1: Tạo `docker/php/Dockerfile.prod`**

```dockerfile
FROM php:8.3-fpm-alpine

# -------------------------------------------------------
# System dependencies
# -------------------------------------------------------
RUN apk add --no-cache \
    git \
    curl \
    zip \
    unzip \
    libpq-dev \
    libzip-dev \
    icu-dev \
    freetype-dev \
    libjpeg-turbo-dev \
    libpng-dev \
    libwebp-dev \
    oniguruma-dev \
    linux-headers \
    $PHPIZE_DEPS

# -------------------------------------------------------
# PHP extensions
# -------------------------------------------------------
RUN docker-php-ext-configure gd \
        --with-freetype \
        --with-jpeg \
        --with-webp \
    && docker-php-ext-install -j$(nproc) \
        pdo_pgsql \
        pgsql \
        zip \
        intl \
        mbstring \
        gd \
        bcmath \
        opcache \
        pcntl

RUN pecl install redis \
    && docker-php-ext-enable redis

# -------------------------------------------------------
# Composer
# -------------------------------------------------------
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# -------------------------------------------------------
# PHP prod config
# -------------------------------------------------------
COPY docker/php/php.prod.ini /usr/local/etc/php/conf.d/custom.ini

# -------------------------------------------------------
# Application
# -------------------------------------------------------
WORKDIR /var/www

COPY --chown=www-data:www-data . .

RUN composer install \
        --no-dev \
        --optimize-autoloader \
        --no-interaction \
        --no-progress \
    && chown -R www-data:www-data storage bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache

USER www-data
```

- [ ] **Step 2: Validate Dockerfile syntax với Docker Buildx**

```bash
docker build --check -f docker/php/Dockerfile.prod .
```

Expected output: `Check complete, no warnings.` (hoặc warnings về best practices, không phải errors). Nếu chưa có source code Laravel thì bước này sẽ fail ở `composer install` — bình thường, vì project chưa có `composer.json`. Bước validate chỉ kiểm tra Dockerfile syntax.

Nếu muốn validate syntax only (không cần source code):
```bash
docker run --rm -i hadolint/hadolint < docker/php/Dockerfile.prod
```

- [ ] **Step 3: Commit**

```bash
git add docker/php/Dockerfile.prod
git commit -m "chore: add production Dockerfile (bakes source, no-dev composer)"
```

---

## Task 4: Production Nginx Config

**Files:**
- Create: `docker/nginx/prod.conf`

Frontend deploy Vercel, CORS xử lý bởi Laravel middleware (không phải Nginx). Nginx chỉ proxy tất cả requests → PHP-FPM. Nginx container không cần mount `/var/www/public` vì hardcode `SCRIPT_FILENAME`.

- [ ] **Step 1: Tạo `docker/nginx/prod.conf`**

```nginx
# =============================================================
# PRODUCTION — Nginx → PHP-FPM
# Nginx không mount source code — hardcode SCRIPT_FILENAME
# =============================================================

server {
    listen 80;
    server_name _;

    charset utf-8;
    client_max_body_size 72M;

    # Gzip cho JSON API responses
    gzip on;
    gzip_types application/json application/javascript text/css text/plain;
    gzip_min_length 1024;
    gzip_vary on;

    # Security headers cơ bản
    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    # Block dotfiles
    location ~ /\. {
        deny all;
        access_log off;
        log_not_found off;
    }

    # Tất cả requests → Laravel index.php qua FastCGI
    location / {
        fastcgi_pass app:9000;
        fastcgi_param SCRIPT_FILENAME /var/www/public/index.php;
        fastcgi_param DOCUMENT_ROOT /var/www/public;
        include fastcgi_params;
        fastcgi_read_timeout 60s;
        fastcgi_buffers 16 16k;
        fastcgi_buffer_size 32k;
    }
}
```

- [ ] **Step 2: Validate Nginx config syntax**

```bash
docker run --rm \
  -v "$(pwd)/docker/nginx/prod.conf:/etc/nginx/conf.d/default.conf:ro" \
  nginx:1.27-alpine nginx -t
```

Expected output:
```
nginx: the configuration file /etc/nginx/nginx.conf syntax is ok
nginx: configuration file /etc/nginx/nginx.conf test is successful
```

- [ ] **Step 3: Commit**

```bash
git add docker/nginx/prod.conf
git commit -m "chore: add production Nginx config (all requests → PHP-FPM)"
```

---

## Task 5: Docker Compose Production Setup

**Files:**
- Modify: `docker-compose.yml` (bind db/redis ports to 127.0.0.1)
- Create: `docker-compose.prod.yml`

Lý do sửa `docker-compose.yml`: Docker bypass UFW. Nếu bind `5432:5432` → Docker expose ra 0.0.0.0 ngay cả khi UFW deny. Đổi sang `127.0.0.1:5432:5432` → chỉ accessible từ localhost, không ảnh hưởng local dev.

- [ ] **Step 1: Sửa `docker-compose.yml` — bind db/redis ports to 127.0.0.1**

Tìm trong `docker-compose.yml`:
```yaml
  db:
    ...
    ports:
      - "${DB_PORT:-5432}:5432"
```
Thay bằng:
```yaml
  db:
    ...
    ports:
      - "127.0.0.1:${DB_PORT:-5432}:5432"
```

Tìm:
```yaml
  redis:
    ...
    ports:
      - "${REDIS_PORT:-6379}:6379"
```
Thay bằng:
```yaml
  redis:
    ...
    ports:
      - "127.0.0.1:${REDIS_PORT:-6379}:6379"
```

- [ ] **Step 2: Verify local dev vẫn hoạt động sau khi sửa**

```bash
docker compose config
```

Expected: YAML output không có errors. Ports hiển thị `127.0.0.1:5432:5432` và `127.0.0.1:6379:6379`.

- [ ] **Step 3: Tạo `docker-compose.prod.yml`**

```yaml
# =============================================================
# PRODUCTION OVERRIDE
# Usage: docker compose -f docker-compose.yml -f docker-compose.prod.yml <command>
# Requires env vars: IMAGE_TAG, GHCR_OWNER (in /opt/nestify/.env)
# =============================================================

services:

  # ----- PHP-FPM (production image từ ghcr.io) -----
  app:
    image: ghcr.io/${GHCR_OWNER:-lequanggiabao}/nestify-app:${IMAGE_TAG:-latest}
    volumes:
      - nestify_storage:/var/www/storage
      - /opt/nestify/.env:/var/www/.env:ro
    environment:
      - COMPOSER_ALLOW_SUPERUSER=1

  # ----- Nginx (prod config, không mount source) -----
  nginx:
    ports:
      - "80:80"
    volumes:
      - ./docker/nginx/prod.conf:/etc/nginx/conf.d/default.conf:ro

  # ----- Mailpit: tắt trong production -----
  mailpit:
    profiles:
      - dev

  # ----- Queue Worker -----
  queue:
    image: ghcr.io/${GHCR_OWNER:-lequanggiabao}/nestify-app:${IMAGE_TAG:-latest}
    restart: unless-stopped
    command: ["php", "artisan", "queue:work", "--sleep=3", "--tries=3", "--max-time=3600"]
    depends_on:
      db:
        condition: service_healthy
      redis:
        condition: service_healthy
    volumes:
      - nestify_storage:/var/www/storage
      - /opt/nestify/.env:/var/www/.env:ro
    networks:
      - furniture_net

  # ----- Scheduler -----
  scheduler:
    image: ghcr.io/${GHCR_OWNER:-lequanggiabao}/nestify-app:${IMAGE_TAG:-latest}
    restart: unless-stopped
    command: ["sh", "-c", "while true; do php artisan schedule:run; sleep 60; done"]
    depends_on:
      - app
    volumes:
      - nestify_storage:/var/www/storage
      - /opt/nestify/.env:/var/www/.env:ro
    networks:
      - furniture_net

volumes:
  nestify_storage:
```

- [ ] **Step 4: Validate merged compose config**

Tạo file `.env.test-compose` tạm với các giá trị test:
```
IMAGE_TAG=test
GHCR_OWNER=lequanggiabao
DB_DATABASE=furniture
DB_USERNAME=furniture
DB_PASSWORD=secret
REDIS_PASSWORD=null
APP_PORT=8080
DB_PORT=5432
REDIS_PORT=6379
MAILPIT_UI_PORT=8025
MAILPIT_SMTP_PORT=1025
```

Chạy:
```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml --env-file .env.test-compose config
```

Expected: YAML output hợp lệ, `app` service có `image: ghcr.io/lequanggiabao/nestify-app:test`, không có `build:` key active, `mailpit` có profile `dev`.

Xóa file test sau khi validate:
```bash
rm .env.test-compose
```

- [ ] **Step 5: Commit**

```bash
git add docker-compose.yml docker-compose.prod.yml
git commit -m "chore: add docker-compose.prod.yml, bind db/redis ports to 127.0.0.1"
```

---

## Task 6: Production Environment Template

**Files:**
- Create: `.env.production.example`

- [ ] **Step 1: Tạo `.env.production.example`**

```bash
# =============================================================
# FURNITURE E-COMMERCE — PRODUCTION
# Copy file này sang /opt/nestify/.env trên VPS
# Điền tất cả giá trị trống trước khi chạy docker compose
# =============================================================

APP_NAME=Furniture
APP_ENV=production
APP_KEY=                     # chạy: php artisan key:generate --show
APP_DEBUG=false
APP_URL=http://YOUR_VPS_IP   # đổi thành domain khi có

# Frontend URL cho CORS (config/cors.php đọc biến này)
FRONTEND_URL=https://YOUR_APP.vercel.app

# ----- Logging -----
LOG_CHANNEL=stack
LOG_LEVEL=error

# ----- PostgreSQL -----
DB_CONNECTION=pgsql
DB_HOST=db
DB_PORT=5432
DB_DATABASE=furniture
DB_USERNAME=furniture
DB_PASSWORD=                 # mật khẩu mạnh, random

# ----- Redis -----
REDIS_HOST=redis
REDIS_PORT=6379
REDIS_PASSWORD=null
REDIS_CLIENT=phpredis

CACHE_STORE=redis
CACHE_PREFIX=furniture_cache_

# ----- Queue -----
QUEUE_CONNECTION=database

# ----- Session -----
SESSION_DRIVER=redis
SESSION_LIFETIME=120
SESSION_ENCRYPT=false

# ----- Mail -----
MAIL_MAILER=smtp
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="no-reply@yourdomain.com"
MAIL_FROM_NAME="${APP_NAME}"

# ----- Cloudinary -----
CLOUDINARY_CLOUD_NAME=
CLOUDINARY_API_KEY=
CLOUDINARY_API_SECRET=

# ----- OpenAI -----
OPENAI_API_KEY=
OPENAI_EMBEDDING_MODEL=text-embedding-3-small
OPENAI_DAILY_TOKEN_BUDGET=200000
OPENAI_CHAT_MODEL=gpt-4o-mini

# ----- Payment -----
PAYMENT_GATEWAYS=payos,stripe
PAYOS_CLIENT_ID=
PAYOS_API_KEY=
PAYOS_CHECKSUM_KEY=
STRIPE_PUBLIC_KEY=
STRIPE_SECRET_KEY=
STRIPE_WEBHOOK_SECRET=

# ----- Docker Compose (không phải Laravel config) -----
# GHCR_OWNER: GitHub username lowercase — dùng bởi docker-compose.prod.yml
GHCR_OWNER=lequanggiabao
# IMAGE_TAG: được deploy.sh override trước mỗi lần deploy
IMAGE_TAG=latest
```

- [ ] **Step 2: Commit**

```bash
git add .env.production.example
git commit -m "chore: add .env.production.example template"
```

---

## Task 7: VPS Scripts

**Files:**
- Create: `scripts/setup-vps.sh`
- Create: `scripts/deploy.sh`

- [ ] **Step 1: Tạo thư mục `scripts/`**

```bash
mkdir -p scripts
```

- [ ] **Step 2: Tạo `scripts/setup-vps.sh`**

```bash
#!/usr/bin/env bash
# =============================================================
# One-time VPS bootstrap for Nestify
# Chạy với: sudo bash scripts/setup-vps.sh
# Ubuntu 22.04 LTS
# =============================================================
set -euo pipefail

echo "=== [1/6] Update system ==="
apt-get update -y
apt-get upgrade -y

echo "=== [2/6] Install Docker Engine ==="
apt-get install -y ca-certificates curl gnupg
install -m 0755 -d /etc/apt/keyrings
curl -fsSL https://download.docker.com/linux/ubuntu/gpg \
  | gpg --dearmor -o /etc/apt/keyrings/docker.gpg
chmod a+r /etc/apt/keyrings/docker.gpg
echo \
  "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.gpg] \
  https://download.docker.com/linux/ubuntu \
  $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
  | tee /etc/apt/sources.list.d/docker.list > /dev/null
apt-get update -y
apt-get install -y \
  docker-ce \
  docker-ce-cli \
  containerd.io \
  docker-buildx-plugin \
  docker-compose-plugin

# Enable và start Docker
systemctl enable docker
systemctl start docker

echo "=== [3/6] Add user to docker group ==="
DEPLOY_USER="${SUDO_USER:-ubuntu}"
usermod -aG docker "$DEPLOY_USER"
echo "  User '$DEPLOY_USER' added to docker group."
echo "  NOTE: Logout/login hoặc chạy 'newgrp docker' để áp dụng."

echo "=== [4/6] Create project directories ==="
mkdir -p /opt/nestify/scripts
mkdir -p /opt/nestify/docker/nginx
mkdir -p /opt/nestify/docker/php
chown -R "$DEPLOY_USER:$DEPLOY_USER" /opt/nestify

echo "=== [5/6] Configure UFW firewall ==="
apt-get install -y ufw
ufw --force reset
ufw default deny incoming
ufw default allow outgoing
ufw allow 22/tcp   comment 'SSH'
ufw allow 80/tcp   comment 'HTTP'
ufw allow 443/tcp  comment 'HTTPS (future)'
ufw --force enable
echo "  UFW status:"
ufw status verbose

echo "=== [6/6] Done ==="
echo ""
echo "Next steps:"
echo "  1. Copy project files lên /opt/nestify/:"
echo "     scp -r docker docker-compose.yml docker-compose.prod.yml scripts user@IP:/opt/nestify/"
echo "  2. Tạo file .env:"
echo "     cp .env.production.example /opt/nestify/.env"
echo "     nano /opt/nestify/.env   # điền secrets"
echo "  3. Login lại (hoặc chạy: newgrp docker)"
echo "  4. First deploy:"
echo "     cd /opt/nestify"
echo "     docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d"
echo "     docker compose -f docker-compose.yml -f docker-compose.prod.yml exec app php artisan migrate --force"
echo "     docker compose -f docker-compose.yml -f docker-compose.prod.yml exec app php artisan key:generate --force"
```

- [ ] **Step 3: Tạo `scripts/deploy.sh`**

```bash
#!/usr/bin/env bash
# =============================================================
# Deploy script — chạy trên VPS qua SSH từ GitHub Actions
# Usage: bash /opt/nestify/scripts/deploy.sh <IMAGE_TAG>
# =============================================================
set -euo pipefail

IMAGE_TAG=${1:?Error: IMAGE_TAG required. Usage: deploy.sh <IMAGE_TAG>}
WORKDIR=/opt/nestify
COMPOSE_CMD="docker compose -f $WORKDIR/docker-compose.yml -f $WORKDIR/docker-compose.prod.yml"

echo "→ Starting deploy: $IMAGE_TAG"
cd "$WORKDIR"

# Export để docker compose đọc trong ${IMAGE_TAG:-latest}
export IMAGE_TAG

# [1] Pull image mới (chỉ app containers, không pull db/redis)
echo "→ [1/5] Pulling new image..."
$COMPOSE_CMD pull app queue scheduler

# [2] Restart app containers — db + redis giữ nguyên
echo "→ [2/5] Restarting app containers..."
$COMPOSE_CMD up -d --no-deps app queue scheduler

# [3] Đợi PHP-FPM khởi động
echo "→ [3/5] Waiting for app container..."
sleep 5

# [4] Database migrations
echo "→ [4/5] Running migrations..."
$COMPOSE_CMD exec -T app php artisan migrate --force

# [5] Cache config/routes + restart queue workers
echo "→ [5/5] Caching & restarting queue..."
$COMPOSE_CMD exec -T app php artisan config:cache
$COMPOSE_CMD exec -T app php artisan route:cache
$COMPOSE_CMD exec -T app php artisan queue:restart

echo "✓ Deploy complete: $IMAGE_TAG"
```

- [ ] **Step 4: Validate bash syntax**

```bash
bash -n scripts/setup-vps.sh && echo "setup-vps.sh: OK"
bash -n scripts/deploy.sh && echo "deploy.sh: OK"
```

Expected:
```
setup-vps.sh: OK
deploy.sh: OK
```

- [ ] **Step 5: Set executable permission**

```bash
chmod +x scripts/setup-vps.sh scripts/deploy.sh
```

- [ ] **Step 6: Commit**

```bash
git add scripts/setup-vps.sh scripts/deploy.sh
git commit -m "chore: add VPS setup and deploy scripts"
```

---

## Task 8: GitHub Actions CI/CD Workflow

**Files:**
- Create: `.github/workflows/deploy.yml`

**Note:** Job `test` yêu cầu Laravel source code (`composer.json`). Khi project scaffold chưa có source, job này sẽ fail. Đây là expected behavior — workflow sẽ pass hoàn toàn sau khi `composer.json` và migrations tồn tại.

- [ ] **Step 1: Tạo thư mục**

```bash
mkdir -p .github/workflows
```

- [ ] **Step 2: Tạo `.github/workflows/deploy.yml`**

```yaml
name: Deploy

on:
  push:
    branches: [production]

env:
  IMAGE: ghcr.io/lequanggiabao/nestify-app

jobs:

  # -------------------------------------------------------
  # Job 1: Run tests
  # -------------------------------------------------------
  test:
    name: Test
    runs-on: ubuntu-latest
    services:
      postgres:
        image: pgvector/pgvector:pg16
        env:
          POSTGRES_DB: furniture_test
          POSTGRES_USER: furniture
          POSTGRES_PASSWORD: secret
        ports: ['5432:5432']
        options: >-
          --health-cmd "pg_isready -U furniture -d furniture_test"
          --health-interval 5s
          --health-timeout 3s
          --health-retries 10
      redis:
        image: redis:7-alpine
        ports: ['6379:6379']
        options: >-
          --health-cmd "redis-cli ping"
          --health-interval 5s
          --health-timeout 3s
          --health-retries 5

    steps:
      - uses: actions/checkout@v4

      - name: Setup PHP 8.3
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'
          extensions: pdo_pgsql, redis, zip, intl, mbstring, gd, bcmath, opcache, pcntl
          coverage: none

      - name: Cache Composer packages
        uses: actions/cache@v4
        with:
          path: vendor
          key: composer-${{ hashFiles('**/composer.lock') }}
          restore-keys: composer-

      - name: Install dependencies
        run: composer install --no-interaction --prefer-dist --no-progress

      - name: Run migrations
        run: php artisan migrate --env=testing --force
        env:
          APP_KEY: base64:bmVzdGlmeS10ZXN0LWFwcC1rZXktMjAyNi0xMjM0NTY=
          DB_CONNECTION: pgsql
          DB_HOST: 127.0.0.1
          DB_PORT: 5432
          DB_DATABASE: furniture_test
          DB_USERNAME: furniture
          DB_PASSWORD: secret
          REDIS_HOST: 127.0.0.1
          REDIS_PORT: 6379
          CACHE_STORE: redis
          QUEUE_CONNECTION: sync
          SESSION_DRIVER: array

      - name: Run tests
        run: php artisan test
        env:
          APP_KEY: base64:bmVzdGlmeS10ZXN0LWFwcC1rZXktMjAyNi0xMjM0NTY=
          DB_CONNECTION: pgsql
          DB_HOST: 127.0.0.1
          DB_PORT: 5432
          DB_DATABASE: furniture_test
          DB_USERNAME: furniture
          DB_PASSWORD: secret
          REDIS_HOST: 127.0.0.1
          REDIS_PORT: 6379
          CACHE_STORE: redis
          QUEUE_CONNECTION: sync
          SESSION_DRIVER: array

  # -------------------------------------------------------
  # Job 2: Build and push Docker image to ghcr.io
  # -------------------------------------------------------
  build:
    name: Build
    needs: test
    runs-on: ubuntu-latest
    permissions:
      contents: read
      packages: write

    steps:
      - uses: actions/checkout@v4

      - name: Log in to GitHub Container Registry
        uses: docker/login-action@v3
        with:
          registry: ghcr.io
          username: ${{ github.actor }}
          password: ${{ secrets.GITHUB_TOKEN }}

      - name: Set up Docker Buildx
        uses: docker/setup-buildx-action@v3

      - name: Build and push image
        uses: docker/build-push-action@v5
        with:
          context: .
          file: docker/php/Dockerfile.prod
          push: true
          tags: |
            ${{ env.IMAGE }}:${{ github.sha }}
            ${{ env.IMAGE }}:latest
          cache-from: type=gha
          cache-to: type=gha,mode=max

  # -------------------------------------------------------
  # Job 3: Deploy to VPS via SSH
  # -------------------------------------------------------
  deploy:
    name: Deploy
    needs: build
    runs-on: ubuntu-latest

    steps:
      - name: Deploy to VPS
        uses: appleboy/ssh-action@v1
        with:
          host: ${{ secrets.GCP_SSH_HOST }}
          username: ${{ secrets.GCP_SSH_USER }}
          key: ${{ secrets.GCP_SSH_KEY }}
          script: bash /opt/nestify/scripts/deploy.sh ${{ github.sha }}
```

- [ ] **Step 3: Validate YAML syntax**

```bash
python3 -c "import yaml; yaml.safe_load(open('.github/workflows/deploy.yml'))" \
  && echo "YAML syntax: OK"
```

Nếu không có python3:
```bash
docker run --rm \
  -v "$(pwd)/.github/workflows/deploy.yml:/workflow.yml:ro" \
  python:3-alpine sh -c "pip install pyyaml -q && python -c \"import yaml; yaml.safe_load(open('/workflow.yml')); print('YAML OK')\""
```

Expected: `YAML syntax: OK`

- [ ] **Step 4: Commit**

```bash
git add .github/workflows/deploy.yml
git commit -m "ci: add GitHub Actions deploy workflow (test → build → SSH deploy)"
```

---

## Task 9: Create `production` Branch và Setup GitHub Secrets

- [ ] **Step 1: Tạo branch `production` từ `dev`**

```bash
git checkout -b production
git push -u origin production
```

- [ ] **Step 2: Setup GitHub Secrets**

Vào GitHub repo → Settings → Secrets and variables → Actions → New repository secret.

Tạo 3 secrets sau:

| Name | Value |
|------|-------|
| `GCP_SSH_HOST` | IP public của GCP VM (lấy từ Google Cloud Console) |
| `GCP_SSH_USER` | SSH username, thường là `ubuntu` hoặc tên account GCP |
| `GCP_SSH_KEY` | Toàn bộ nội dung file private key (PEM), bắt đầu bằng `-----BEGIN ...-----` |

Cách generate SSH key pair (chạy trên máy local, không phải VPS):
```bash
ssh-keygen -t ed25519 -C "nestify-github-actions" -f ~/.ssh/nestify_deploy
# Private key: ~/.ssh/nestify_deploy    → paste vào GCP_SSH_KEY secret
# Public key:  ~/.ssh/nestify_deploy.pub → thêm vào VPS ~/.ssh/authorized_keys
```

Để xem private key để copy:
```bash
cat ~/.ssh/nestify_deploy
```

- [ ] **Step 3: Merge `dev` → `production` để trigger first deploy**

```bash
git checkout production
git merge dev
git push origin production
```

- [ ] **Step 4: Verify GitHub Actions chạy**

Vào GitHub repo → Actions tab. Sẽ thấy workflow `Deploy` đang chạy.

Expected jobs:
- `Test` — pass (nếu đã có source code) hoặc fail tại `composer install` (nếu chưa có — expected)
- `Build` — chỉ chạy nếu `Test` pass
- `Deploy` — chỉ chạy nếu `Build` pass

- [ ] **Step 5: Quay về `dev`**

```bash
git checkout dev
```

---

## Notes cho khi có Laravel source code

Khi `composer.json` và migrations đã tồn tại, cần thêm 2 bước vào `.env.production.example`:
1. Sau lần deploy đầu tiên: chạy `php artisan key:generate --force` trong container nếu `APP_KEY` chưa có.
2. Stripe webhook: chạy `php artisan stripe:listen` hoặc setup webhook URL trong Stripe dashboard → `https://YOUR_DOMAIN/webhook/stripe`.

## Migration sang Azure (sau bảo vệ)

Chỉ cần update 3 GitHub Secrets:
- `GCP_SSH_HOST` → Azure VM IP
- `GCP_SSH_USER` → Azure VM username
- `GCP_SSH_KEY` → Azure VM SSH private key

Không cần thay đổi bất kỳ file nào trong repo.
