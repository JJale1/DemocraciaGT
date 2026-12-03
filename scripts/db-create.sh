#!/usr/bin/env bash
# Crea las bases de datos de desarrollo y de test si no existen.
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
source "$ROOT/scripts/_db-env.sh"
PGBIN="$ROOT/.tools/root/usr/lib/postgresql/18/bin"
export LD_LIBRARY_PATH="$ROOT/.tools/root/usr/lib/x86_64-linux-gnu${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"

for db in democracia_gt democracia_gt_test; do
  if "$PGBIN/psql" -d postgres -tAc "SELECT 1 FROM pg_database WHERE datname = '$db'" | grep -q 1; then
    echo "BD $db ya existe"
  else
    "$PGBIN/createdb" "$db"
    echo "BD $db creada"
  fi
done
