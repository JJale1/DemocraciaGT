#!/usr/bin/env bash
# Carga las credenciales de la base desde .env (nunca se hardcodean en los scripts).
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
export PGHOST="$(sed -n 's/^DB_HOST=//p' "$ROOT/.env" | head -1)"
export PGPORT="$(sed -n 's/^DB_PORT=//p' "$ROOT/.env" | head -1)"
export PGUSER="$(sed -n 's/^DB_USERNAME=//p' "$ROOT/.env" | head -1)"
export PGPASSWORD="$(sed -n 's/^DB_PASSWORD=//p' "$ROOT/.env" | head -1)"
