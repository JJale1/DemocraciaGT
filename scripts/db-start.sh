#!/usr/bin/env bash
# Arranca el PostgreSQL 18 portable del proyecto en 127.0.0.1:54329.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PGBIN="$ROOT/.tools/root/usr/lib/postgresql/18/bin"
export LD_LIBRARY_PATH="$ROOT/.tools/root/usr/lib/x86_64-linux-gnu${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"

if "$PGBIN/pg_ctl" -D "$ROOT/.data/pgdata" status >/dev/null 2>&1; then
  echo "PostgreSQL ya está corriendo (127.0.0.1:54329)"
  exit 0
fi

"$PGBIN/pg_ctl" -D "$ROOT/.data/pgdata" \
  -l "$ROOT/.data/postgres.log" \
  -o "-p 54329 -k $ROOT/.data -c listen_addresses=127.0.0.1" \
  start
