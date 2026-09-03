# Production Setup Guide — Nestify Backend

> One-time setup record for the running GCP production environment.
> **Last verified:** 2026-07-25.
>
> Routine deploy, migration, backup and recovery commands live in
> [`docs/10-deployment.md`](docs/10-deployment.md). This file contains no live
> application secrets.

---

## 1. Provision the VM

Create a Compute Engine VM with:

| Setting | Production choice | Reason |
|---|---|---|
| Name | `nestify-production` | clear environment identity |
| Region | `asia-southeast1` | close to Vietnamese users |
| Machine | `e2-standard-2` | 2 vCPU / 8 GiB for app, DB, Redis and workers |
| OS | Ubuntu 24.04 LTS x86_64 | stable LTS base |
| Disk | 80 GB balanced persistent disk | image, DB, logs and local backup headroom |
| External IP | static (`34.126.67.230`) | DNS must not change after restart |
| Service account scope | Allow full access to all Cloud APIs (`cloud-platform`) | IAM still controls actual API permissions |
| Firewall | TCP 22, 80, 443 only | DB and Redis remain private |

The OAuth access scope is an upper bound, not authorization by itself. Least
privilege is enforced with IAM roles on the attached service account.

---

## 2. Base host and Docker

Install Docker Engine from Docker's repository, including Compose and Buildx.
Verify:

```bash
sudo systemctl enable --now docker
sudo docker run --rm hello-world
sudo docker version
sudo docker compose version
sudo docker buildx version
```

Create a deployment-only Linux account and directories:

```bash
sudo adduser deploy
sudo usermod -aG docker deploy
sudo mkdir -p /opt/nestify/docker/nginx /opt/nestify/scripts
sudo chown -R deploy:deploy /opt/nestify
```

`deploy` intentionally has Docker access but no sudo password. Docker-group
membership is effectively host-level privilege, so its SSH key and GHCR token
must be protected.

---

## 3. SSH access

Generate the key on the **local computer**, not inside the VM:

```bash
ssh-keygen -t ed25519 -f ~/.ssh/nestify_deploy -C "nestify-deploy" -N ""
```

Install only the public key in `/home/deploy/.ssh/authorized_keys`:

```bash
sudo install -d -m 700 -o deploy -g deploy /home/deploy/.ssh
sudo nano /home/deploy/.ssh/authorized_keys
sudo chown deploy:deploy /home/deploy/.ssh/authorized_keys
sudo chmod 600 /home/deploy/.ssh/authorized_keys
```

Connect from the local computer:

```bash
ssh -i ~/.ssh/nestify_deploy deploy@34.126.67.230
```

Never copy the private key onto the VM. Store it only on the operator machine
and in the protected GitHub Actions secret.

---

## 4. GitHub Actions and GHCR

Repository Actions secrets:

| Name | Content |
|---|---|
| `GCP_SSH_HOST` | static external IP |
| `GCP_SSH_USER` | `deploy` |
| `GCP_SSH_KEY` | complete private deploy key |
| `APP_KEY_TESTING` | non-production Laravel key for CI |

The build job derives the lowercased GHCR path from
`github.repository_owner`, receives `packages: write`, and publishes:

```text
ghcr.io/lebao1309/nestify-app:<commit-sha>
ghcr.io/lebao1309/nestify-app:latest
```

Create a GitHub PAT with `read:packages`, then log in **as `deploy`**:

```bash
docker login ghcr.io -u lebao1309
docker pull ghcr.io/lebao1309/nestify-app:latest
```

Expected credential file:

```text
/home/deploy/.docker/config.json
```

---

## 5. Install production runtime files

From the local backend repository:

```bash
scp -i ~/.ssh/nestify_deploy \
  docker-compose.yml docker-compose.prod.yml \
  deploy@34.126.67.230:/opt/nestify/

scp -i ~/.ssh/nestify_deploy \
  docker/nginx/prod.conf \
  deploy@34.126.67.230:/opt/nestify/docker/nginx/

scp -i ~/.ssh/nestify_deploy \
  scripts/deploy.sh \
  deploy@34.126.67.230:/opt/nestify/scripts/
```

Create `/opt/nestify/.env` directly on the VM as `deploy`, then:

```bash
chmod 600 /opt/nestify/.env
```

Required groups are application, PostgreSQL, Redis, queue/session, mail,
Cloudinary, PayOS, R2, GHCR and Vertex AI. Copy the canonical template from
`src/.env.example` to `/opt/nestify/.env`, then replace every placeholder with
production values. Live values are never committed.

Important production values:

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_URL=https://api.nestify.asia
FRONTEND_URL=https://www.nestify.asia
DB_HOST=db
REDIS_HOST=redis
GHCR_OWNER=lebao1309
GOOGLE_CLOUD_PROJECT=project-e0330a20-f9bb-4e66-abd
VERTEX_LOCATION=us-central1
VERTEX_CHAT_MODEL=gemini-2.5-flash
VERTEX_EMBED_MODEL=gemini-embedding-001
```

Do not set `GOOGLE_APPLICATION_CREDENTIALS` in production; the VM uses ADC.

---

## 6. First database and application start

Start stateful dependencies:

```bash
cd /opt/nestify
docker compose -f docker-compose.yml -f docker-compose.prod.yml up -d db redis
docker compose -f docker-compose.yml -f docker-compose.prod.yml ps
```

Start application/nginx and seed only the explicitly approved baseline
roles/permissions during first provisioning. Routine production migrations run
automatically as a single release step in `scripts/deploy.sh`; they are never
delegated to each container startup.

Use [`docs/10-deployment.md`](docs/10-deployment.md) for the current commands
and verification checklist.

---

## 7. DNS and HTTPS

Create DNS A record:

```text
api.nestify.asia -> 34.126.67.230
```

Use DNS-only while issuing the initial certificate. Install Certbot on the
host, create `/opt/nestify/certbot-webroot`, and issue the certificate. nginx
mounts `/etc/letsencrypt` read-only and serves the certificate.

Renewal uses Certbot's systemd timer with webroot validation. A deploy hook
reloads nginx after renewal. Verify:

```bash
sudo certbot renew --cert-name api.nestify.asia --dry-run
systemctl status certbot.timer --no-pager
curl -I http://api.nestify.asia/api/health
curl -i https://api.nestify.asia/api/health
```

HTTP must redirect to HTTPS; HTTPS health must return 200.

---

## 8. Vertex AI without a JSON key

Create and attach:

```text
nestify-production@project-e0330a20-f9bb-4e66-abd.iam.gserviceaccount.com
```

Required controls:

- Vertex AI API enabled;
- VM scope `cloud-platform`;
- service account role Agent Platform User (`roles/aiplatform.user`);
- optional Logs Writer and Monitoring Metric Writer;
- `.env` project ID matches the VM project exactly.

Metadata checks:

```bash
curl -s -H "Metadata-Flavor: Google" \
  http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/email

curl -s -H "Metadata-Flavor: Google" \
  http://metadata.google.internal/computeMetadata/v1/instance/service-accounts/default/scopes
```

After changing `.env`, recreate app/queue/scheduler. Then run the 1536-dimension
embedding check from [`docs/10-deployment.md`](docs/10-deployment.md).

---

## 9. Off-site database backup

Create private bucket:

```text
gs://nestify-production-backups-616641293020
```

Controls:

- regional Singapore, Standard class;
- uniform bucket-level access;
- public access prevention;
- VM service account: Storage Object Creator + Storage Object Viewer;
- lifecycle: delete live `postgresql/` objects after 30 days;
- Soft Delete: seven days.

The host script `/usr/local/sbin/nestify-db-backup` creates a custom-format
PostgreSQL dump, uploads it to GCS and keeps local copies for seven days.
`/etc/cron.d/nestify-backup` runs it daily at 02:00 Asia/Ho_Chi_Minh.

Full behavior and verification commands:
[`docs/10-deployment.md`](docs/10-deployment.md#6-automated-backup).

---

## 10. Setup completion criteria

- Docker and Compose respond under `deploy`.
- Only host ports 22/80/443 are allowed.
- DB and Redis are healthy and not publicly exposed.
- app is healthy; queue and scheduler are running after migration.
- `https://api.nestify.asia/api/health` returns 200.
- Certbot dry-run renewal succeeds.
- Vertex embedding test returns 1536.
- a dump passes `pg_restore --list`.
- local and GCS SHA-256 hashes match.
- the next scheduled backup appears in `/var/log/nestify-backup.log`.
