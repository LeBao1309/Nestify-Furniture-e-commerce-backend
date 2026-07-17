# Production Deployment Guide — Nestify Backend

> Step-by-step guide for deploying this project to production and onboarding new
> team members. Based on the actual deployment session for this repo. Follow the
> sections in order — sections 1-5 are one-time setup, section 7 is the routine
> deploy workflow.

---

## 1. Prerequisites

- **GCP account** with billing enabled and permission to create Compute Engine resources.
- **A GCP Compute Engine VM** already provisioned with:
  - Machine type: `e2-medium`
  - OS: Ubuntu/Debian Trixie
  - Region/zone: `asia-southeast1-a`
  - Firewall allowing inbound TCP `22` (SSH) and `80` (HTTP)
- **GitHub repository access** with admin rights (to configure Secrets and Actions permissions).
- **GitHub repo owner must be lowercase** — this project's owner is `lebao1309`. GHCR image names are case-sensitive and must match `github.repository_owner` lowercased: `ghcr.io/lebao1309/nestify-app`.
- A local machine with `ssh-keygen`, `ssh`, and `scp`.

---

## 2. One-time VPS setup

### 2.1 Install Docker and Docker Compose

SSH into the VM with your initial/admin account, then:

```bash
sudo apt update
sudo apt install -y docker.io docker-compose
```

### 2.2 Create a dedicated `deploy` user

```bash
sudo adduser deploy
sudo usermod -aG docker deploy
```

The `deploy` user is the account GitHub Actions uses over SSH to run the deploy script, and the account that owns `/opt/nestify`.

### 2.3 Generate an SSH key pair (on your local machine)

```bash
ssh-keygen -t ed25519 -f ~/.ssh/nestify_deploy -C "nestify-deploy" -N ""
```

This creates `~/.ssh/nestify_deploy` (private key) and `~/.ssh/nestify_deploy.pub` (public key), no passphrase.

### 2.4 Authorize the key for the `deploy` user

On the VM:

```bash
sudo mkdir -p /home/deploy/.ssh
echo "<contents of nestify_deploy.pub>" | sudo tee -a /home/deploy/.ssh/authorized_keys
sudo chown -R deploy:deploy /home/deploy/.ssh
sudo chmod 700 /home/deploy/.ssh
sudo chmod 600 /home/deploy/.ssh/authorized_keys
```

Verify from your local machine:

```bash
ssh -i ~/.ssh/nestify_deploy deploy@<VM_EXTERNAL_IP>
```

### 2.5 Create the project directory structure on the VM

```bash
sudo mkdir -p /opt/nestify/docker/nginx /opt/nestify/scripts
sudo chown -R deploy:deploy /opt/nestify
```

`/opt/nestify/` will hold everything needed to run the stack: `docker-compose.yml`, `docker-compose.prod.yml`, `docker/nginx/prod.conf`, `scripts/deploy.sh`, and `.env` (production secrets, never committed to git).

---

## 3. GitHub repo setup

### 3.1 Add repository secrets

Go to **GitHub repo → Settings → Secrets and variables → Actions → New repository secret** and add:

| Secret name | Value |
|---|---|
| `GCP_SSH_HOST` | The VM's external IP address |
| `GCP_SSH_USER` | `deploy` |
| `GCP_SSH_KEY` | Full contents of `~/.ssh/nestify_deploy` (private key, including the `-----BEGIN/END OPENSSH PRIVATE KEY-----` lines) |
| `APP_KEY_TESTING` | A Laravel app key used by the `test` job's CI database (`php artisan migrate --env=testing`) |

### 3.2 GHCR namespace requirement

The `build` job in `.github/workflows/deploy.yml` pushes the production image to GHCR. The image name is computed dynamically from the repo owner, lowercased:

```yaml
- name: Compute image name
  run: echo "IMAGE=ghcr.io/$(echo '${{ github.repository_owner }}' | tr '[:upper:]' '[:lower:]')/nestify-app" >> "$GITHUB_ENV"
```

For this repo (`lebao1309`), the resulting image is `ghcr.io/lebao1309/nestify-app`. The `docker-compose.prod.yml` `GHCR_OWNER` value on the VPS **must match this exactly** (lowercase), or `docker compose pull` will fail to find the image.

### 3.3 Workflow permissions

The `build` job declares `permissions: { contents: read, packages: write }` — required for the `GITHUB_TOKEN` to push to GHCR. No manual GitHub App/organization package settings are needed beyond this.

---

## 4. VPS file setup

### 4.1 Copy files to the VPS

From the project root, on your local machine:

```bash
scp -i ~/.ssh/nestify_deploy \
  docker-compose.yml \
  docker-compose.prod.yml \
  .env.production.example \
  deploy@<VM_EXTERNAL_IP>:/opt/nestify/

scp -i ~/.ssh/nestify_deploy \
  docker/nginx/prod.conf \
  deploy@<VM_EXTERNAL_IP>:/opt/nestify/docker/nginx/

scp -i ~/.ssh/nestify_deploy \
  scripts/deploy.sh \
  deploy@<VM_EXTERNAL_IP>:/opt/nestify/scripts/
```

These files must exist on the VPS **before the first pipeline run** — the deploy job only runs `scripts/deploy.sh`, it does not copy it there.

### 4.2 Create `.env` on the VPS

```bash
cd /opt/nestify
cp .env.production.example .env
nano .env
chmod 600 .env
```

### 4.3 Required `.env` variables

All values below are read by `docker-compose.prod.yml` (via `env_file: /opt/nestify/.env`) and by the Laravel app inside the container. No real secret values are shown — fill them in on the VPS only.

**App**

| Variable | Description |
|---|---|
| `APP_NAME` | Application name shown in logs/emails. |
| `APP_ENV` | Must be `production`. |
| `APP_KEY` | Laravel encryption key. Generate with `php artisan key:generate --show`. |
| `APP_DEBUG` | Must be `false` in production. |
| `APP_URL` | Public base URL of the API. Currently set to the VM's external IP (no domain yet — see DNS TODO below). |
| `FRONTEND_URL` | Frontend SPA origin, used for CORS. Set to `https://nestify.asia`. |

**Logging**

| Variable | Description |
|---|---|
| `LOG_CHANNEL` | Laravel log channel, `stack`. |
| `LOG_LEVEL` | `error` in production. |

**PostgreSQL**

| Variable | Description |
|---|---|
| `DB_CONNECTION` | `pgsql`. |
| `DB_HOST` | `db` (the Compose service name). |
| `DB_PORT` | `5432`. |
| `DB_DATABASE` | Production database name (custom, not the default `furniture`). |
| `DB_USERNAME` | Production database user (custom, not the default `furniture`). |
| `DB_PASSWORD` | Strong random password. Required — `docker-compose.prod.yml` fails fast if unset (`${DB_PASSWORD:?...}`). |

**Redis**

| Variable | Description |
|---|---|
| `REDIS_HOST` | `redis` (the Compose service name). |
| `REDIS_PORT` | `6379`. |
| `REDIS_PASSWORD` | `null` unless Redis auth is configured. |
| `REDIS_CLIENT` | `phpredis`. |
| `CACHE_STORE` | `redis`. |
| `CACHE_PREFIX` | `furniture_cache_`. |

**Queue / Session**

| Variable | Description |
|---|---|
| `QUEUE_CONNECTION` | `database`. |
| `SESSION_DRIVER` | `redis`. |
| `SESSION_LIFETIME` | Minutes, e.g. `120`. |
| `SESSION_ENCRYPT` | `false`. |

**Mail**

| Variable | Description |
|---|---|
| `MAIL_MAILER` | `smtp`. |
| `MAIL_HOST` / `MAIL_PORT` | SMTP provider host/port. |
| `MAIL_USERNAME` / `MAIL_PASSWORD` | SMTP credentials. |
| `MAIL_ENCRYPTION` | `tls`. |
| `MAIL_FROM_ADDRESS` / `MAIL_FROM_NAME` | Sender identity for outgoing emails. |

**Cloudinary**

| Variable | Description |
|---|---|
| `CLOUDINARY_CLOUD_NAME` / `CLOUDINARY_API_KEY` / `CLOUDINARY_API_SECRET` | Cloudinary account credentials for image uploads. |

**OpenAI (RAG pipeline)**

| Variable | Description |
|---|---|
| `OPENAI_API_KEY` | OpenAI API key. |
| `OPENAI_EMBEDDING_MODEL` | e.g. `text-embedding-3-small`. |
| `OPENAI_DAILY_TOKEN_BUDGET` | Daily token cap, e.g. `200000`. |
| `OPENAI_CHAT_MODEL` | e.g. `gpt-4o-mini`. |

**Payment gateways**

| Variable | Description |
|---|---|
| `PAYMENT_GATEWAYS` | Comma-separated enabled drivers, `payos,stripe`. |
| `PAYOS_CLIENT_ID` / `PAYOS_API_KEY` / `PAYOS_CHECKSUM_KEY` | PayOS credentials. |
| `STRIPE_PUBLIC_KEY` / `STRIPE_SECRET_KEY` / `STRIPE_WEBHOOK_SECRET` | Stripe credentials. |

**Docker Compose (not Laravel config)**

| Variable | Description |
|---|---|
| `GHCR_OWNER` | Must be the lowercase GitHub repo owner (`lebao1309`). Used by `docker-compose.prod.yml` to build the image reference `ghcr.io/${GHCR_OWNER}/nestify-app`. If this doesn't match the image actually pushed by CI, `docker compose pull` fails to find the image. |
| `IMAGE_TAG` | Image tag to run. Defaults to `latest`; `scripts/deploy.sh` exports this as the deployed commit SHA before each deploy. |

---

## 5. GHCR authentication on the VPS

The VPS needs read access to GHCR to pull the production image.

### 5.1 Create a GitHub PAT (classic)

**GitHub → Settings → Developer settings → Personal access tokens → Tokens (classic) → Generate new token**

- Scope: `read:packages`
- Copy the token immediately (shown only once).

### 5.2 Log in as the `deploy` user

`scripts/deploy.sh` runs as the `deploy` user (via SSH from GitHub Actions), so Docker credentials must exist under `/home/deploy/.docker/config.json`. Log in **as the `deploy` user**, not as your personal admin account:

```bash
sudo -iu deploy
echo "<YOUR_GITHUB_PAT>" | docker login ghcr.io -u lebao1309 --password-stdin
```

Expected output: `Login Succeeded`.

> If `docker login` was already run under a different account (e.g. your personal SSH login), copy the resulting credentials file to the `deploy` user instead of re-authenticating:
> ```bash
> sudo cp /home/<your-user>/.docker/config.json /home/deploy/.docker/config.json
> sudo chown deploy:deploy /home/deploy/.docker/config.json
> ```

---

## 6. How the CI/CD pipeline works

Defined in `.github/workflows/deploy.yml`, triggered on `push` to the `production` branch. Three sequential jobs:

### 6.1 `test`
- Spins up ephemeral `postgres` (`pgvector/pgvector:pg16`) and `redis:7-alpine` service containers.
- Sets up PHP 8.4 with required extensions, runs `composer install`.
- Runs `php artisan migrate --env=testing --force`, then `php artisan test`.

### 6.2 `build` (needs `test`)
- Computes the image name dynamically as `ghcr.io/<lowercase repository_owner>/nestify-app` (see section 3.2).
- Logs in to GHCR using `GITHUB_TOKEN` (via `permissions: packages: write`).
- Builds `docker/php/Dockerfile.prod` with Docker Buildx and pushes two tags: `:<commit-sha>` and `:latest`, using GitHub Actions cache.

### 6.3 `deploy` (needs `build`)
- Connects to the VPS over SSH (`appleboy/ssh-action@v1`) using `GCP_SSH_HOST`, `GCP_SSH_USER`, `GCP_SSH_KEY`.
- Runs `bash /opt/nestify/scripts/deploy.sh <commit-sha>` on the VPS.

`scripts/deploy.sh` then, in order:
1. Pulls the new image for `app`, `queue`, `scheduler`, `nginx` only (not `db`/`redis`).
2. Restarts those containers with `up -d --no-deps --no-build` (db/redis untouched — no downtime/data risk).
3. Waits (up to 60s) for the `app` container to respond to `php artisan --version`.
4. Runs `php artisan migrate --force --no-interaction`.
5. Runs `config:cache`, `route:cache`, `event:cache`, `storage:link --force`, and `queue:restart`.
6. Cleans up old images for the computed `IMAGE`, keeping the last 5.

> **Needs human confirmation / policy mismatch (verified 2026-07-17):** project policy requires the user
> to run production migrations manually, while both step 4 above and `docker/entrypoint.sh` currently run
> `migrate --force`. Disable/reconcile both before the next production deploy; documentation cannot make
> the current automation compliant.

---

## 7. How to deploy

Push (or merge) your changes into the `production` branch:

```bash
git checkout production
git merge dev
git push origin production
```

This triggers the pipeline described above. Monitor progress at **GitHub repo → Actions tab**.

---

## 8. Troubleshooting

Real errors encountered while setting up this pipeline, with root cause and fix.

### 8.1 `permission_denied: create_package` (or push denied) during `build` job

- **Root cause:** The image name was originally hardcoded as `ghcr.io/lebao1309/nestify-app` rather than derived from `github.repository_owner`. If the workflow's `GITHUB_TOKEN` identity (the actual repo owner/case) doesn't match the hardcoded namespace, GHCR rejects the push as a permission error, and/or the `build` job was missing `packages: write` permission.
- **Fix:** Added `permissions: { contents: read, packages: write }` to the `build` job, and replaced the hardcoded image name with a "Compute image name" step that derives `ghcr.io/<lowercase repository_owner>/nestify-app` at runtime (see section 3.2).

### 8.2 "installation does not exist" / unauthorized pulling from GHCR on the VPS

- **Root cause:** `scripts/deploy.sh` runs as the `deploy` user over SSH, but `docker login ghcr.io` had originally been performed under a different local account, so Docker credentials only existed at `/home/<other-user>/.docker/config.json` — not under `/home/deploy/`. `docker compose pull` as `deploy` therefore had no registry credentials and GHCR returned an authorization error.
- **Fix:** Copied `/home/<other-user>/.docker/config.json` to `/home/deploy/.docker/config.json` (with correct ownership), so the `deploy` user has working GHCR credentials. See section 5.2.

### 8.3 "missing server host" from `appleboy/ssh-action`

- **Root cause:** The `GCP_SSH_HOST` repository secret was not yet configured (the VM's external IP wasn't added to GitHub Secrets before the first pipeline run), so the SSH action had no host to connect to.
- **Fix:** Add the `GCP_SSH_HOST` secret with the VM's external IP, as described in section 3.1.

### 8.4 "script not found" (`/opt/nestify/scripts/deploy.sh: No such file or directory`)

- **Root cause:** `deploy.sh` (and the compose/nginx files it depends on) are not part of the Docker image and are not copied by the pipeline — they must exist on the VPS beforehand. The first pipeline run failed because `/opt/nestify/scripts/deploy.sh` hadn't been uploaded yet.
- **Fix:** `scp` `docker-compose.yml`, `docker-compose.prod.yml`, `docker/nginx/prod.conf`, and `scripts/deploy.sh` to `/opt/nestify/` as part of one-time VPS setup, **before** the first push to `production` (see section 4.1).

### 8.5 "artisan not found" / source code overridden by volume mount

- **Root cause:** The base `docker-compose.yml` originally had a `./src:/var/www` bind mount on the `app` service (for local dev hot-reload). Compose merges `volumes` by **target path** — since `docker-compose.prod.yml`'s `app` volumes target different paths (`/var/www/storage`, `/var/www/.env`), the base-level `/var/www` mount was never replaced in production. It was appended and overrode the entire baked-in source code from the production image with whatever (empty/host) directory existed at `./src` on the VPS, so `php artisan` (including the migration step in `docker/entrypoint.sh`) failed with "could not open input file: artisan".
- **Fix:**
  - Removed the `./src:/var/www` bind mount entirely from `docker-compose.yml`. Dev-only source mounting now lives in `docker-compose.dev.yml` (used via `docker compose -f docker-compose.yml -f docker-compose.dev.yml up -d`).
  - `docker/entrypoint.sh` now explicitly runs `cd /var/www` as its first command, so every `php artisan` invocation runs against the correct directory regardless of the working directory Docker starts the container in.

---

## 9. DNS setup (TODO — not yet done)

The API is currently reachable only via the VM's external IP (`APP_URL=http://<VM_EXTERNAL_IP>`). Once a domain is ready:

1. Create a DNS A record: `api.nestify.asia` → `<VM_EXTERNAL_IP>`.
2. Update `/opt/nestify/.env`: set `APP_URL=https://api.nestify.asia`.
3. Update `FRONTEND_URL`/CORS config if the frontend domain also changes.
4. Set up TLS (e.g. via `certbot`) and update `docker/nginx/prod.conf`, which currently only listens on port 80.
5. Re-run `php artisan config:cache` (or redeploy) so the new `APP_URL` takes effect.

This step has not been performed yet.
