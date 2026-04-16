# 10 — Deployment

> **Status:** Reference for MVP target. Scale plan noted inline.
> **Last updated:** 2026-04-16

---

## Target environment

- **Cloud:** Azure.
- **VM:** Ubuntu 22.04 LTS, size B2s or larger (2 vCPU, 4 GB RAM) for MVP.
- **Topology:** single VM running all services as Docker containers. Scale out when CPU > 70% sustained.

---

## Production stack (Docker Compose)

File: `docker-compose.prod.yml` (override, not replacement, of dev `docker-compose.yml`).

Services:

| Container | Image | Purpose |
|---|---|---|
| `app` | built from `docker/php/Dockerfile` | PHP-FPM 8.3/8.4 |
| `nginx` | `nginx:1.27-alpine` | Reverse proxy → PHP-FPM, TLS termination |
| `db` | `pgvector/pgvector:pg16` | PostgreSQL 16 + pgvector |
| `redis` | `redis:7-alpine` | Cache + session + daily token counter |
| `queue` | same image as `app`, CMD = `php artisan queue:work` | Background jobs |
| `scheduler` | same image as `app`, CMD = `while true; do php artisan schedule:run; sleep 60; done` | Cron |

### Prod-specific overrides

```yaml
# docker-compose.prod.yml (excerpt)
services:
  app:
    environment:
      APP_ENV: production
      APP_DEBUG: "false"
    volumes:
      # NO source mount; code baked into image
      - ./storage:/var/www/storage
    restart: unless-stopped

  nginx:
    ports:
      - "80:80"
      - "443:443"
    volumes:
      - ./docker/nginx/prod.conf:/etc/nginx/conf.d/default.conf:ro
      - /etc/letsencrypt:/etc/letsencrypt:ro
```

Disable dev conveniences:
- `opcache.validate_timestamps=0`
- No source-code bind mount (app code lives inside the image).
- No exposed DB port to host (only internal network).

---

## TLS

**Caddy recommended** (auto-HTTPS, simpler than certbot).

Replace `nginx` service with:

```yaml
caddy:
  image: caddy:2-alpine
  ports:
    - "80:80"
    - "443:443"
  volumes:
    - ./docker/caddy/Caddyfile:/etc/caddy/Caddyfile
    - caddy_data:/data
    - caddy_config:/config
```

`Caddyfile`:

```
api.nestify.vn {
    reverse_proxy app:9000 {
        transport fastcgi {
            root /var/www/public
        }
    }
}
```

If stuck with nginx: run `certbot` on host, mount `/etc/letsencrypt` into nginx container.

---

## Secrets management

- Secrets stored in **Azure Key Vault** (`nestify-prod-kv`).
- Boot-time init script on VM reads Key Vault → writes `.env` (chmod 600).
- Example `fetch-secrets.sh`:

```bash
#!/usr/bin/env bash
set -euo pipefail

VAULT=nestify-prod-kv
ENV_FILE=/opt/nestify/.env

umask 077
{
  for key in APP_KEY DB_PASSWORD OPENAI_API_KEY PAYOS_API_KEY PAYOS_CHECKSUM_KEY \
             STRIPE_SECRET_KEY STRIPE_WEBHOOK_SECRET CLOUDINARY_API_SECRET SENTRY_LARAVEL_DSN; do
    value=$(az keyvault secret show --vault-name "$VAULT" --name "$key" --query value -o tsv)
    echo "${key}=${value}"
  done
  # non-secret config
  cat /opt/nestify/.env.public
} > "$ENV_FILE"
```

Run via systemd unit `nestify-env-refresh.service` before `docker compose up`.

**Never** bake secrets into the image.

---

## Database hosting

### MVP

Self-hosted Postgres in Docker container on the VM. Cost-save for graduation project scale.

### Scale plan

Migrate to **Azure Database for PostgreSQL Flexible Server** before:

- Data > 50 GB
- Connection count > 80% of local pool
- Recovery time after VM failure unacceptable

Flexible Server supports pgvector natively (PG 16).

---

## Backup

### MVP

- Nightly `pg_dump --format=c --blobs` → Azure Blob Storage (`nestifyprodbackups/db/YYYY-MM-DD.dump`).
- Retention: 7 daily, 4 weekly.
- Cron on host:

```cron
0 2 * * * docker compose exec -T db pg_dump -U furniture furniture \
    | gzip | az storage blob upload --data @- \
    --account-name nestifyprodbackups --container-name db \
    --name "db-$(date +\%F).sql.gz"
```

### Managed (future)

PITR (point-in-time recovery) via WAL archive + daily base backup. Azure Flexible Server handles this automatically.

### Restore drill

Run **quarterly**: restore latest dump to a scratch DB, verify row counts, run a query for known-good order. Document runbook in `docs/runbooks/restore.md` (TBD, create on first drill).

---

## Deploy flow

### Version tagging

Git tags `vYYYY.MM.DD-N` (e.g., `v2026.04.20-1`). Annotated tags only:

```bash
git tag -a v2026.04.20-1 -m "Release: orders + payment"
git push origin v2026.04.20-1
```

### GitHub Actions

File: `.github/workflows/deploy.yml` (create when ready to automate):

```yaml
name: deploy
on:
  workflow_dispatch:    # MVP: manual trigger
    inputs:
      ref:
        description: 'Tag or SHA'
        required: true

jobs:
  test:
    runs-on: ubuntu-latest
    services:
      postgres:
        image: pgvector/pgvector:pg16
        env:
          POSTGRES_PASSWORD: secret
          POSTGRES_DB: furniture_test
        ports: [5432:5432]
      redis:
        image: redis:7-alpine
        ports: [6379:6379]
    steps:
      - uses: actions/checkout@v4
      - uses: shivammathur/setup-php@v2
        with:
          php-version: '8.3'
          extensions: pdo_pgsql, redis, zip
      - run: composer install --no-interaction --prefer-dist
      - run: php artisan migrate --env=testing
      - run: ./vendor/bin/pint --test
      - run: php artisan test --coverage --min=80

  build:
    needs: test
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4
      - uses: azure/docker-login@v1
        with:
          login-server: nestify.azurecr.io
          username: ${{ secrets.ACR_USER }}
          password: ${{ secrets.ACR_PASS }}
      - run: docker build -f docker/php/Dockerfile -t nestify.azurecr.io/app:${{ inputs.ref }} .
      - run: docker push nestify.azurecr.io/app:${{ inputs.ref }}

  deploy:
    needs: build
    runs-on: ubuntu-latest
    steps:
      - name: SSH deploy
        uses: appleboy/ssh-action@v1
        with:
          host: ${{ secrets.VM_HOST }}
          username: ${{ secrets.VM_USER }}
          key: ${{ secrets.VM_SSH_KEY }}
          script: |
            cd /opt/nestify
            export IMAGE_TAG=${{ inputs.ref }}
            docker compose -f docker-compose.yml -f docker-compose.prod.yml pull
            docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d --no-deps app queue scheduler
            docker compose exec -T app php artisan migrate --force
            docker compose exec -T app php artisan config:cache
            docker compose exec -T app php artisan route:cache
            docker compose exec -T app php artisan queue:restart
```

**Deploy is manual for MVP** (`workflow_dispatch`). Switch to auto-on-tag once stability is proven.

---

## Zero-downtime

- **Migrations must be expand-contract.** Never rename/drop in a single release — 2-release gap:
  1. Release N: add new column, dual-write.
  2. Release N+1: read from new column, drop old.
- **php-fpm** graceful SIGTERM (finishes in-flight requests).
- **nginx** `keepalive_requests 100`; reload (`nginx -s reload`) zero-drop.
- **Queue worker**: `php artisan queue:restart` signals workers to exit after current job. New workers pick up new code.

---

## Rollback

- Retag previous image tag as `latest` (or pin `IMAGE_TAG` env to previous tag) + re-run deploy step.
- **Migrations roll forward only.** Each migration MUST have a safe forward path that works with the rolled-back code. If a migration added a required column, the old code must tolerate it (default value, nullable).
- For a schema disaster: restore from last backup to scratch DB, promote, then investigate.

---

## Cron (host-side)

```cron
* * * * * docker compose -f /opt/nestify/docker-compose.yml -f /opt/nestify/docker-compose.prod.yml exec -T app php artisan schedule:run >> /var/log/nestify/scheduler.log 2>&1
0 2 * * * /opt/nestify/scripts/backup-db.sh
0 3 * * 0 /opt/nestify/scripts/rotate-logs.sh
```

---

## Open questions

Đã close: Azure VM target, Caddy for TLS, manual-trigger CI. Còn open: staging env, blue-green vs rolling, CDN in front (Cloudflare) — xem [`decisions-pending.md`](decisions-pending.md).
