#!/bin/sh
set -eu

repo_dir=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
cd "$repo_dir"

if [ "$#" -ne 1 ]; then
  echo "Usage: $0 backups/<file>.dump" >&2
  exit 1
fi

case "$1" in
  /*) input="$1" ;;
  *) input="$repo_dir/$1" ;;
esac

if [ ! -f "$input" ] || [ ! -s "$input" ]; then
  echo "Backup file does not exist or is empty: $input" >&2
  exit 1
fi

env_file="src/.env"
if [ ! -f "$env_file" ]; then
  echo "Missing $env_file. Copy src/.env.example to src/.env first." >&2
  exit 1
fi

compose="docker compose --env-file $env_file -f docker-compose.yml -f docker-compose.dev.yml"

if ! $compose ps --status running db --quiet | grep -q .; then
  echo "Local database is not running. Start it with: make up" >&2
  exit 1
fi

echo "This replaces ALL data in the local Nestify database."
printf "Type RESTORE to continue: "
read -r confirmation
if [ "$confirmation" != "RESTORE" ]; then
  echo "Restore cancelled."
  exit 1
fi

$compose exec -T db sh -lc 'PGPASSWORD="$POSTGRES_PASSWORD" dropdb --if-exists --force --username="$POSTGRES_USER" "$POSTGRES_DB" && PGPASSWORD="$POSTGRES_PASSWORD" createdb --username="$POSTGRES_USER" "$POSTGRES_DB"'
$compose exec -T db sh -lc 'PGPASSWORD="$POSTGRES_PASSWORD" pg_restore --exit-on-error --no-owner --no-acl --username="$POSTGRES_USER" --dbname="$POSTGRES_DB"' < "$input"

echo "Restore completed from: $input"
