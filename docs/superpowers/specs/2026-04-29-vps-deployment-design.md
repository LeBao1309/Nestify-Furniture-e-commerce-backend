# VPS Deployment Design

> **Status:** Approved
> **Date:** 2026-04-29
> **Author:** LeQuangGiaBao

---

## Context

Laravel 13 (PHP 8.3) backend cho Nestify Furniture E-Commerce. Frontend là React SPA deploy trên Vercel (repo riêng). Backend cần deploy lên VPS.

**Giai đoạn 1 (MVP):** GCP e2-medium, Ubuntu 22.04 LTS, hết hạn 26/7/2026, IP-based (chưa có domain).
**Giai đoạn 2 (khi bắt đầu bảo vệ):** Migrate sang Azure VM — không thay đổi app code, chỉ đổi SSH target trong GitHub Secrets.

---

## Architecture

```
GitHub repo (branch: production)
        │  push
        ▼
GitHub Actions
  ├─ [Job 1] test     → Pest tests (Postgres + Redis service containers)
  ├─ [Job 2] build    → docker build → ghcr.io/<owner>/nestify-app:<sha>
  └─ [Job 3] deploy   → SSH vào VPS → pull image → migrate → restart

GCP e2-medium (Ubuntu 22.04)  /opt/nestify/
  ├─ docker-compose.yml          (base)
  ├─ docker-compose.prod.yml     (prod override)
  ├─ .env                        (secrets, chmod 600)
  └─ storage/                    (Laravel storage, persistent)

Services:
  nginx:80 → app (PHP-FPM 8.3) → db (Postgres 16+pgvector)
                                → redis (Redis 7)
  queue worker  (same image as app)
  scheduler     (same image as app)
```

---

## Files to Create

| File | Purpose |
|------|---------|
| `docker/php/Dockerfile.prod` | Production image — bakes source code, no dev deps |
| `docker-compose.prod.yml` | Prod override — no bind mount, no exposed DB/Redis ports |
| `docker/nginx/prod.conf` | Nginx HTTP config, CORS for Vercel, gzip |
| `.github/workflows/deploy.yml` | CI/CD pipeline: test → build → deploy |
| `scripts/deploy.sh` | Deploy script executed on VPS via SSH |
| `scripts/setup-vps.sh` | One-time VPS bootstrap (Docker, firewall, directories) |
| `.env.production.example` | Env template without secrets |

---

## CI/CD Pipeline Detail

**Trigger:** push to branch `production`

### Job 1 — test
- Service containers: `pgvector/pgvector:pg16`, `redis:7-alpine`
- Steps: `composer install`, `php artisan migrate --env=testing`, `php artisan test`
- Failure blocks build and deploy

### Job 2 — build
- `docker build -f docker/php/Dockerfile.prod`
- Tags: `ghcr.io/<owner>/nestify-app:<git-sha>` and `:latest`
- Push to ghcr.io using built-in `GITHUB_TOKEN`

### Job 3 — deploy
- SSH into VPS using `GCP_SSH_HOST`, `GCP_SSH_USER`, `GCP_SSH_KEY` secrets
- Runs `scripts/deploy.sh IMAGE_TAG=<git-sha>` remotely
- Deploy script sequence:
  1. `docker compose pull app queue scheduler`
  2. `docker compose up -d --no-deps app queue scheduler`
  3. `docker compose exec -T app php artisan migrate --force`
  4. `docker compose exec -T app php artisan config:cache`
  5. `docker compose exec -T app php artisan route:cache`
  6. `docker compose exec -T app php artisan queue:restart`

**Estimated duration:** 5–8 minutes per deploy.

---

## Production Dockerfile (`Dockerfile.prod`)

Extends base dev Dockerfile with:
- `COPY . /var/www` — bakes source code into image
- `composer install --no-dev --optimize-autoloader`
- `php artisan optimize` — preload config/routes/views
- `chown -R www-data:www-data storage bootstrap/cache`
- No source bind mount at runtime

---

## Docker Compose Prod Override

Key differences from `docker-compose.yml`:
- `app`, `queue`, `scheduler` pull from `ghcr.io` (not local build)
- `APP_ENV=production`, `APP_DEBUG=false`
- `storage/` uses named volume (persistent across deploys)
- `db` and `redis` ports NOT exposed to host (internal network only)
- `nginx` exposes `80:80` only
- All services: `restart: unless-stopped`
- `scheduler` service: `command: ["sh", "-c", "while true; do php artisan schedule:run; sleep 60; done"]`
- `queue` service: `command: ["php", "artisan", "queue:work", "--sleep=3", "--tries=3", "--max-time=3600"]`

---

## Nginx Config (`prod.conf`)

- Listen port 80 (HTTP only until domain + TLS ready)
- `fastcgi_pass app:9000`
- CORS headers whitelisting Vercel frontend URL (`FRONTEND_URL` env)
- Gzip compression enabled
- Static files (public/) served directly by nginx
- **TLS path:** when domain ready, add server block 443 + SSL cert — no app changes required

---

## GitHub Secrets Required

| Secret | Value |
|--------|-------|
| `GCP_SSH_HOST` | VM public IP |
| `GCP_SSH_USER` | SSH username (e.g. `ubuntu`) |
| `GCP_SSH_KEY` | SSH private key (PEM format) |

`GITHUB_TOKEN` is built-in — no additional setup for ghcr.io.

---

## VPS One-Time Setup (`setup-vps.sh`)

1. `apt update && apt upgrade`
2. Install Docker Engine + Docker Compose plugin
3. Add user to `docker` group
4. Create `/opt/nestify/` directory structure
5. UFW firewall: allow 22, 80, 443 — deny everything else
6. Copy `docker-compose.yml`, `docker-compose.prod.yml`, `docker/` to VM
7. Create `.env` from `.env.production.example` — fill secrets manually
8. Pull images + `docker compose up -d`
9. Run initial migrations

---

## Onboarding Flow

```
1. Create GCP VM (e2-medium, Ubuntu 22.04)
2. Generate SSH key pair
   → public key: add to VM authorized_keys
   → private key: add to GitHub Secrets as GCP_SSH_KEY
3. SSH into VM → run scripts/setup-vps.sh
4. Fill in /opt/nestify/.env with real secrets
5. Create branch `production` on GitHub
6. Push code → GitHub Actions auto-runs → deploys to VM
7. (Future) Buy domain → update nginx conf → certbot/Caddy
```

---

## Migration to Azure (Post-Defense)

Steps required:
1. Provision Azure VM (Ubuntu 22.04, B2s+)
2. Run `setup-vps.sh` on new VM
3. Restore DB from `pg_dump` backup
4. Update GitHub Secrets: `GCP_SSH_HOST` → Azure VM IP, `GCP_SSH_USER` → new user, `GCP_SSH_KEY` → new key
5. Push to `production` → CI/CD targets Azure VM automatically
6. Decommission GCP VM

No code changes required for migration.

---

## Out of Scope

- TLS/HTTPS (added when domain available)
- Staging environment
- Blue-green deployment
- Azure Key Vault (added after Azure migration)
- CDN (Cloudflare — future)
