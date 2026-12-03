#!/usr/bin/env bash
# Compila la app Flutter apuntando a la IP de Tailscale.
#
#   ./scripts/build-tailscale.sh                    # APK release
#   ./scripts/build-tailscale.sh --debug            # APK debug
#   ./scripts/build-tailscale.sh --apk --aab        # APK + AAB (store)
#
# Requisitos:
#   - Tailscale corriendo y autenticado (`tailscale status`)
#   - IP de Tailscale en la red 100.x.y.z
#
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
FLUTTER_ROOT="$ROOT/.tools/toolchain/flutter"
export PATH="$FLUTTER_ROOT/bin:$PATH"
export PUB_CACHE="$ROOT/.tools/pub-cache"
export HOME="$ROOT/.data/fakehome"
export ANDROID_HOME="${ANDROID_HOME:-$HOME/Android/Sdk}"
export ANDROID_SDK_ROOT="$ANDROID_HOME"
export GRADLE_USER_HOME="${GRADLE_USER_HOME:-$ROOT/.data/gradle}"
export ANDROID_USER_HOME="${ANDROID_USER_HOME:-$ROOT/.data/android}"

# Detectar modo
BUILD_MODE="release"
BUILD_TYPES=("apk")
while [[ $# -gt 0 ]]; do
    case "$1" in
        --debug) BUILD_MODE="debug" ;;
        --apk) BUILD_TYPES+=("apk") ;;
        --aab) BUILD_TYPES+=("appbundle") ;;
        *) echo "Opción desconocida: $1"; exit 1 ;;
    esac
    shift
done

# Obtener IP de Tailscale
TAILSCALE_IP=$(tailscale ip -4 2>/dev/null | head -1)
if [[ -z "$TAILSCALE_IP" ]]; then
    echo "❌ Tailscale no está conectado. Ejecuta: tailscale up"
    exit 1
fi

if [[ ! "$TAILSCALE_IP" =~ ^100\.[0-9]+\.[0-9]+\.[0-9]+$ ]]; then
    echo "⚠️  IP de Tailscale inesperada: $TAILSCALE_IP (esperado 100.x.y.z)"
fi

API_BASE_URL="http://$TAILSCALE_IP:8000/api/v1"
echo "📱 Compilando para Tailscale: $TAILSCALE_IP"
echo "🌐 API_BASE_URL: $API_BASE_URL"

cd "$ROOT/mobile"

for TYPE in "${BUILD_TYPES[@]}"; do
    echo "🔨 Compilando $TYPE ($BUILD_MODE)..."
    flutter build "$TYPE" \
        --$BUILD_MODE \
        --dart-define=API_BASE_URL=http://$TAILSCALE_IP:8000/api/v1 \
        --target-platform android-arm,android-arm64
done

echo ""
echo "✅ Compilación completada"
echo "📦 APK(s) en: $ROOT/mobile/build/app/outputs/flutter-apk/"
echo "📦 AAB(s) en: $ROOT/mobile/build/app/outputs/bundle/"
echo ""
echo "📱 Para instalar en el dispositivo:"
echo "   adb install -r mobile/build/app/outputs/flutter-apk/app-release.apk"
echo ""
echo "🌐 URL para la app: http://$(tailscale ip -4):8000/api/v1"
