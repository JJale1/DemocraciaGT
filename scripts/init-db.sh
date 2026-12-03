#!/usr/bin/env bash
# Inicializa el clúster PostgreSQL portable desde cero (idempotente: no hace nada si ya existe).
# Requiere DB_PASSWORD definido en .env: initdb exige contraseña para el superusuario del clúster.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PGBIN="$ROOT/.tools/root/usr/lib/postgresql/18/bin"
export LD_LIBRARY_PATH="$ROOT/.tools/root/usr/lib/x86_64-linux-gnu${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"

if [ -s "$ROOT/.data/pgdata/PG_VERSION" ]; then
  echo "El clúster ya existe en .data/pgdata (usa db-start.sh)"
  exit 0
fi

PW="$(sed -n 's/^DB_PASSWORD=//p' "$ROOT/.env" | head -1)"
if [ -z "$PW" ]; then
  echo "Falta DB_PASSWORD en .env" >&2
  exit 1
fi

mkdir -p "$ROOT/.data"
printf '%s' "$PW" > "$ROOT/.data/.pgpass-init"
trap 'rm -f "$ROOT/.data/.pgpass-init"' EXIT

"$PGBIN/initdb" -D "$ROOT/.data/pgdata" -U democracia \
  --pwfile="$ROOT/.data/.pgpass-init" \
  --auth-local=scram-sha-256 --auth-host=scram-sha-256 \
  -E UTF8 --locale=C.UTF-8 >/dev/null

echo "Clúster creado (puerto 54329, autenticación scram-sha-256)"
