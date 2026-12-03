#!/usr/bin/env bash
# Ejecuta PostgreSQL y Laravel persistentemente para Tailscale
# Mantiene ambos servicios vivos en el mismo shell
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

TAILSCALE_IP=$(tailscale ip -4 2>/dev/null | head -1)
if [[ -z "$TAILSCALE_IP" ]]; then
    echo "❌ Tailscale no está conectado. Ejecuta: tailscale up"
    exit 1
fi
echo "🌐 Tailscale IP: $TAILSCALE_IP"

export PHPRC="$ROOT/.tools/php.ini"
export LD_LIBRARY_PATH="$ROOT/.tools/root/usr/lib/x86_64-linux-gnu${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"

# 1. Iniciar PostgreSQL persistentemente
PGBIN="$ROOT/.tools/root/usr/lib/postgresql/18/bin"
echo "🗄️  Iniciando PostgreSQL..."
"$PGBIN/pg_ctl" -D "$ROOT/.data/pgdata" \
  -l "$ROOT/.data/postgres.log" \
  -o "-p 54329 -k $ROOT/.data -c listen_addresses=127.0.0.1" \
  -w start
echo "✅ PostgreSQL listo en 127.0.0.1:54329"

# 2. Iniciar Laravel (se queda corriendo en foreground)
echo "🚀 Iniciando Laravel en 0.0.0.0:8000..."
echo "🌐 API Tailscale: http://$TAILSCALE_IP:8000/api/v1"
echo "📱 Para Flutter: --dart-define=API_BASE_URL=http://$TAILSCALE_IP:8000/api/v1"
echo ""
exec "$ROOT/.tools/root/usr/bin/php8.5" -c "$ROOT/.tools/php.ini" \
    -d "extension_dir=$ROOT/.tools/root/usr/lib/php/20250925" \
    "$ROOT/artisan" serve --host=0.0.0.0 --port=8000 --no-reload
