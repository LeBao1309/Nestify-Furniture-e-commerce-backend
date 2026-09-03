#!/bin/sh
set -eu

repo_dir=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
cd "$repo_dir"

env_file="src/.env"
backup_dir="backups"

if [ ! -f "$env_file" ]; then
  echo "Missing $env_file. Copy src/.env.example to src/.env first." >&2
  exit 1
fi

mkdir -p "$backup_dir"
timestamp=$(date '+%Y%m%d-%H%M%S')
output="$backup_dir/nestify-local-$timestamp.dump"
compose="docker compose --env-file $env_file -f docker-compose.yml -f docker-compose.dev.yml"

if ! $compose ps --status running db --quiet | grep -q .; then
  echo "Local database is not running. Start it with: make up" >&2
  exit 1
fi

$compose exec -T db sh -lc 'PGPASSWORD="$POSTGRES_PASSWORD" pg_dump --format=custom --no-owner --no-acl --username="$POSTGRES_USER" --dbname="$POSTGRES_DB"' > "$output"

if [ ! -s "$output" ]; then
  rm -f "$output"
  echo "Backup failed: dump file is empty." >&2
  exit 1
fi

echo "Backup created: $output"
echo "Size: $(du -h "$output" | awk '{print $1}')"
