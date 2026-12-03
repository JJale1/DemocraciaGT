#!/usr/bin/env bash
# Servidor de desarrollo de Laravel expuesto vía Tailscale (red 100.x.y.z).
#
#   ./scripts/serve-tailscale.sh            # 0.0.0.0:8000
#   ./scripts/serve-tailscale.sh 8080       # otro puerto
#
# Nota: se usa --no-reload a propósito. Con la recarga activada, `artisan serve`
# descarta las variables de entorno que no están en su lista blanca (entre ellas
# PHPRC), el proceso hijo arranca sin el php.ini portable y la app falla con
# "Call to undefined function".
#
# Requisitos:
#   - Tailscale corriendo y autenticado (`tailscale status`)
#   - IP de Tailscale en la red 100.x.y.z
#
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORT="${1:-8000}"

# Obtener IP de Tailscale (red 100.x.y.z)
TAILSCALE_IP=$(tailscale ip -4 2>/dev/null | head -1)

if [[ -z "$TAILSCALE_IP" ]]; then
    echo "❌ Tailscale no está conectado. Ejecuta: tailscale up"
    exit 1
fi

if [[ ! "$TAILSCALE_IP" =~ ^100\.[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "⚠️  IP de Tailscale inesperada: $TAILSCALE_IP (esperado 100.x.y.z)"
fi

echo "🌐 Servidor Laravel en 0.0.0.0:8000 (Tailscale: http://$TAILSCALE_IP:8000/api/v1)"
echo "📱 Configura la app Flutter con: --dart-define=API_BASE_URL=http://$TAILSCALE_IP:8000/api/v1"

export PHPRC="$ROOT/.tools/php.ini"
export LD_LIBRARY_PATH="$ROOT/.tools/root/usr/lib/x86_64-linux-gnu${LD_LIBRARY_PATH:+:$LD_LIBRARY_PATH}"

exec "$ROOT/.tools/root/usr/bin/php8.5" -c "$ROOT/.tools/php.ini" \
    -d "extension_dir=$ROOT/.tools/root/usr/lib/php/20250925" \
    "$ROOT/artisan" serve --host=0.0.0.0 --port=8000 --no-reload
