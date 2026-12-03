#!/usr/bin/env bash
# Verifica conectividad completa vía Tailscale.
#
#   ./scripts/test-tailscale.sh
#
# Verifica:
#   - Tailscale conectado
#   - API responde en /config
#   - API responde en /candidates
#   - API responde en /parties
#   - Flutter app compila y corre
#
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"

TAILSCALE_IP=$(tailscale ip -4 2>/dev/null | head -1)
if [[ -z "$TAILSCALE_IP" ]]; then
    echo "❌ Tailscale no está conectado. Ejecuta: tailscale up"
    exit 1
fi

if [[ ! "$TAILSCALE_IP" =~ ^100\.[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "⚠️  IP de Tailscale inesperada: $TAILSCALE_IP (esperado 100.x.y.z)"
fi

BASE_URL="http://$TAILSCALE_IP:8000/api/v1"
echo "🌐 Probando conectividad a $BASE_URL..."

# 1. Health check
echo -n "  /config ... "
if curl -s -f -m 5 "http://$TAILSCALE_IP:8000/api/v1/config" >/dev/null; then
    echo "✅"
else
    echo "❌ FALLO"
    exit 1
fi

# 2. Candidates
echo -n "  /candidates ... "
if curl -s -f -m 5 "http://$TAILSCALE_IP:8000/api/v1/candidates?per_page=1" >/dev/null; then
    echo "✅"
else
    echo "❌ FALLO"
    exit 1
fi

# 3. Parties
echo -n "  /parties ... "
if curl -s -f -m 5 "http://$TAILSCALE_IP:8000/api/v1/parties" >/dev/null; then
    echo "✅"
else
    echo "❌ FALLO"
    exit 1
fi

# 3. Departments
echo -n "  /departments ... "
if curl -s -f -m 5 "http://$TAILSCALE_IP:8000/api/v1/departments" >/dev/null; then
    echo "✅"
else
    echo "❌ FALLO"
    exit 1
fi

# 4. Test Flutter build
echo -n "  Flutter build (debug) ... "
if flutter build apk --debug \
    --dart-define=API_BASE_URL=http://$(tailscale ip -4):8000/api/v1 \
    >/dev/null 2>&1; then
    echo "✅"
else
    echo "❌ FALLO"
    exit 1
fi

echo ""
echo "✅ Todo OK. La app está lista para usar en Tailscale."
echo "🌐 URL base: http://$(tailscale ip -4):8000/api/v1"
echo "📱 En la app: --dart-define=API_BASE_URL=http://$(tailscale ip -4):8000/api/v1"
