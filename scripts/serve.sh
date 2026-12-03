#!/usr/bin/env bash
# Servidor de desarrollo de Laravel expuesto a la LAN (para probar en un móvil físico).
#
#   ./scripts/serve.sh            # 0.0.0.0:8000
#   ./scripts/serve.sh 8080       # otro puerto
#
# Nota: se usa --no-reload a propósito. Con la recarga activada, `artisan serve`
# descarta las variables de entorno que no están en su lista blanca (entre ellas
# PHPRC), el proceso hijo arranca sin el php.ini portable y la app falla con
# "Call to undefined function".
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORT="${1:-8000}"

IP="$(ip route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1); exit}')"
echo "Servidor Laravel en 0.0.0.0:${PORT} (LAN: http://${IP:-<ip>}:${PORT}/api/v1)"
exec "$ROOT/scripts/artisan" serve --host=0.0.0.0 --port="$PORT" --no-reload
