# 10 — Production Deployment, Migration & Recovery Runbook

> **Status:** Production runbook, reconciled with the running GCP environment.
> **Last verified:** 2026-07-25
>
> One-time infrastructure setup is documented in [`../deploy-step.md`](../deploy-step.md).
> The defense-oriented explanation and verification evidence are in
> [`15-production-operations-defense.md`](15-production-operations-defense.md).

---

## 1. Production source of truth

| Item | Running value |
|---|---|
| Cloud | GCP Compute Engine |
| VM | `nestify-production`, `e2-standard-2` (2 vCPU, 8 GiB RAM) |
| Region | `asia-southeast1` (Singapore) |
| OS | Ubuntu 24.04 LTS, x86_64 |
| Disk | 80 GB balanced persistent disk |
| Public API | `https://api.nestify.asia` |
| Static IP | `34.126.67.230` |
| Runtime | Docker Engine + Docker Compose |
| Working directory | `/opt/nestify` |
| Registry | `ghcr.io/lebao1309/nestify-app` |
| Database | PostgreSQL 16 + pgvector, private Docker network |
| Cache/session | Redis 7 with AOF, private Docker network |
| TLS | Let's Encrypt; host Certbot + nginx container |
| AI | Vertex AI through VM Application Default Credentials (ADC) |
| Backup | Daily local `pg_dump` + private GCS copy |

Only ports 22, 80 and 443 are reachable at the VM boundary. PostgreSQL 5432 and
Redis 6379 are not published by the production Compose override.

### Containers

| Service | Responsibility |
|---|---|
| `app` | PHP 8.4 FPM; immutable application image |
| `nginx` | HTTP→HTTPS redirect, TLS termination, FastCGI proxy |
| `db` | PostgreSQL 16 with pgvector and persistent volume |
| `redis` | cache/session and Redis-backed runtime data, AOF enabled |
| `queue` | `queue:work --sleep=3 --tries=3 --max-time=3600` |
| `scheduler` | invokes `schedule:run` every 60 seconds |

Production secrets exist only in `/opt/nestify/.env` (`0600`, owner `deploy`).
Never copy live values into this repository.

---

## 2. CI/CD flow

A push to branch `production` triggers `.github/workflows/deploy.yml`:

1. **Test:** starts temporary PostgreSQL/pgvector and Redis, applies testing
   migrations, then runs the Laravel test suite.
2. **Build:** builds `docker/php/Dockerfile.prod` and pushes immutable
   `:<commit-sha>` plus convenience tag `:latest` to GHCR.
3. **Deploy:** SSHes as `deploy` and runs
   `/opt/nestify/scripts/deploy.sh <commit-sha>`.

The server deploy script:

1. pulls the new app image;
2. stops queue and scheduler;
3. recreates only app and nginx (`db`/`redis` remain running);
4. waits for the real PHP-FPM health check;
5. builds Laravel config/route/event caches and refreshes `storage:link`;
6. removes old images while keeping five recent images;
7. deliberately leaves queue and scheduler stopped.

### Why migration is not automatic

Neither the image entrypoint nor `deploy.sh` runs a production migration.
Schema changes are an explicit operator action because:

- the generated SQL can be reviewed first;
- a fresh backup can be confirmed before mutation;
- background jobs cannot consume code that expects a not-yet-applied schema;
- migration failure does not silently happen inside container startup.

This is an intentional safety boundary, not a missing pipeline step.

---

## 3. Routine release without new migrations

From the local repository:

```bash
git checkout production
git merge dev
git push origin production
```

After GitHub Actions succeeds, SSH from the **local computer**:

```bash
ssh -i ~/.ssh/nestify_deploy deploy@34.126.67.230
cd /opt/nestify
```

Inspect the stack:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml ps -a
docker compose -f docker-compose.yml -f docker-compose.prod.yml logs --tail=50 app
```

If the release contains no migration, start/recreate the background services
with the new immutable image:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  up -d --no-deps --no-build --force-recreate queue scheduler
```

Smoke-test:

```bash
curl -fsS https://api.nestify.asia/api/health
curl -fsS https://api.nestify.asia/api/products >/dev/null
```

Expected health response: `{"status":"up"}`.

---

## 4. Release with migrations

### 4.1 Before pushing

- Review every new migration for PostgreSQL compatibility.
- Prefer Laravel Schema Builder; branch raw DDL by database driver when needed.
- Use expand-contract changes: add/backfill first, remove old schema later.
- Make data migrations restartable/idempotent.
- Run the complete test suite.

### 4.2 Create and verify a fresh backup

On the VM, use the root-owned backup script:

```bash
sudo /usr/local/sbin/nestify-db-backup
sudo ls -lh /opt/nestify/backups
sudo /snap/bin/gcloud storage ls \
  gs://nestify-production-backups-616641293020/postgresql/
```

Do not proceed unless the script reports that it created the local file and
uploaded it to GCS.

### 4.3 Deploy code

Push to `production` and wait for the three GitHub Actions jobs to pass. The
deploy job intentionally stops queue and scheduler.

### 4.4 Preview and apply migration manually

On the VM as `deploy`:

```bash
cd /opt/nestify

docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  exec -T app php artisan migrate --force --no-interaction --pretend
```

Review the output, then apply:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  exec -T app php artisan migrate --force --no-interaction
```

Start/recreate workers only after migration succeeds:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  up -d --no-deps --no-build --force-recreate queue scheduler
```

### 4.5 Verify

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  exec -T app php artisan migrate:status

docker compose -f docker-compose.yml -f docker-compose.prod.yml ps -a
docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  logs --tail=100 app queue scheduler

curl -i https://api.nestify.asia/api/health
```

All migrations must show `Ran`, app/db/redis must be healthy, queue/scheduler
must be up, and the public health endpoint must return HTTP 200.

---

## 5. Rollback and restore

### Code-only rollback

Use a previously known-good commit SHA:

```bash
cd /opt/nestify
export IMAGE_TAG=<known-good-sha>
docker compose -f docker-compose.yml -f docker-compose.prod.yml pull app queue scheduler
docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  up -d --no-deps --no-build --force-recreate app queue scheduler nginx
```

Rebuild Laravel caches and smoke-test afterward.

### Database restore

Restoring replaces data and is therefore an emergency, explicitly approved
operator action. Never point `pg_restore --clean` at production casually.

Preparation:

1. stop write traffic and background workers;
2. identify the exact known-good dump;
3. validate the archive with `pg_restore --list`;
4. keep the current broken database until the recovery decision is confirmed;
5. restore into a temporary database first when possible.

Archive validation without touching production:

```bash
sudo docker run --rm \
  -v /opt/nestify/backups:/backups:ro \
  pgvector/pgvector:pg16 \
  pg_restore --list /backups/<backup-file>.dump
```

The destructive restore commands are intentionally not presented as a
copy/paste shortcut. Determine the target database and compatible image first,
then execute under an incident checklist.

---

## 6. Automated backup

Host cron:

```cron
0 2 * * * root /usr/local/sbin/nestify-db-backup >> /var/log/nestify-backup.log 2>&1
```

The script:

1. writes `pg_dump -Fc` to a hidden `.partial` file;
2. rejects an empty dump;
3. atomically renames it to `db-YYYY-MM-DD-HHMMSS.dump`;
4. sets file mode `0600`;
5. uploads to
   `gs://nestify-production-backups-616641293020/postgresql/`;
6. deletes local dumps older than seven days.

GCS controls:

- region `asia-southeast1`;
- Standard storage;
- uniform bucket-level access;
- public access prevention;
- VM service account has `Storage Object Creator` + `Storage Object Viewer`;
- lifecycle deletes live objects under prefix `postgresql/` after 30 days;
- Soft Delete protects deleted objects for seven additional days.

The GCS service account intentionally lacks object-delete permission. Retention
is performed by bucket lifecycle policy, reducing the damage a compromised VM
credential can cause.

### Backup checks

```bash
sudo tail -n 50 /var/log/nestify-backup.log
sudo ls -lh /opt/nestify/backups
sudo /snap/bin/gcloud storage ls \
  gs://nestify-production-backups-616641293020/postgresql/
```

Integrity check:

```bash
sudo sha256sum /opt/nestify/backups/<backup-file>.dump
sudo /snap/bin/gcloud storage cat \
  gs://nestify-production-backups-616641293020/postgresql/<backup-file>.dump \
  | sha256sum
```

The two hashes must match. On 2026-07-25, an actual dump was successfully
listed by `pg_restore` and its local/GCS SHA-256 values matched.

---

## 7. TLS and DNS

`api.nestify.asia` resolves to the static VM address. nginx redirects HTTP to
HTTPS and serves a Let's Encrypt certificate mounted read-only from the host.

Certbot uses webroot `/opt/nestify/certbot-webroot`; the system timer runs twice
daily. A deploy hook reloads the nginx container after successful renewal:

```text
/etc/letsencrypt/renewal-hooks/deploy/reload-nestify-nginx.sh
```

Verification:

```bash
sudo certbot renew --cert-name api.nestify.asia --dry-run
systemctl status certbot.timer --no-pager
curl -I http://api.nestify.asia/api/health
openssl s_client -connect api.nestify.asia:443 \
  -servername api.nestify.asia </dev/null 2>/dev/null \
  | openssl x509 -noout -subject -issuer -dates
```

---

## 8. Vertex AI production authentication

Production uses metadata-server ADC; no service-account JSON key is stored in
the repository, `.env`, image or VM filesystem.

| Item | Value |
|---|---|
| Project | `project-e0330a20-f9bb-4e66-abd` |
| VM service account | `nestify-production@project-e0330a20-f9bb-4e66-abd.iam.gserviceaccount.com` |
| Access scope | `cloud-platform` |
| IAM | Agent Platform User (`roles/aiplatform.user`) |
| Location | `us-central1` |
| Chat model | `gemini-2.5-flash` |
| Embedding model | `gemini-embedding-001` |
| Dimensions | 1536 |

After changing `.env`, recreate the app containers; `config:clear` alone cannot
replace environment values already injected when a container was created.

Known-good runtime test:

```bash
docker compose -f docker-compose.yml -f docker-compose.prod.yml \
  exec -T app php artisan tinker --execute='$v=app(\App\Services\Ai\VertexClient::class)->embed("Nestify health check",1536,"RETRIEVAL_QUERY"); echo count($v).PHP_EOL;'
```

Expected output: `1536`.

---

## 9. Troubleshooting map

| Symptom | Likely cause | Correct response |
|---|---|---|
| `open .../.env: permission denied` | command run as admin user, while `.env` is deploy-only | SSH as `deploy`; do not relax secret permissions |
| GHCR `denied` | login stored under wrong Linux user or PAT lacks `read:packages` | login as `deploy`, verify `/home/deploy/.docker/config.json` |
| `role "root" does not exist` from psql | host shell expanded unset `$DB_USERNAME` | execute `sh -lc` inside `db`, using `$POSTGRES_USER/$POSTGRES_DB` |
| Laravel still shows old env | container retains old `env_file` values or cached config | recreate containers, then rebuild config cache |
| deploy exits 137 during cache step | concurrent containers wrote `bootstrap/cache` | current entrypoint no longer caches; deploy serializes app then workers |
| app log misses `routes-v7.php` | cache race/incomplete cache generation | recreate app and run cache commands once |
| queue/scheduler are Exited after deploy | expected migration safety behavior | migrate manually, then recreate both services |
| Vertex returns unavailable | wrong project, missing IAM/API/scope, or stale container env | check metadata identity/scope, project ID, IAM, then recreate app |
| GCS upload gets `storage.objects.get` 403 | `gcloud storage cp` checks destination but account only has Creator | add bucket-level `Storage Object Viewer`, retain Creator |
