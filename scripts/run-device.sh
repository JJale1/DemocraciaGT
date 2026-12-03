#!/usr/bin/env bash
# Lanza la app Flutter en el dispositivo conectado por USB, usando Tailscale.
#
#   ./scripts/run-device.sh                  # primer dispositivo ADB disponible, vía Wi-Fi/LAN
#   ./scripts/run-device.sh <serial>         # un dispositivo concreto
#   REVERSE=1 ./scripts/run-device.sh        # vía USB con `adb reverse` (no requiere misma Wi-Fi)
#
# En modo LAN detecta la IP de la máquina y la pasa como API_BASE_URL (--dart-define),
# de modo que el teléfono hable con el backend por la red local.
# En modo REVERSE=1 publica el puerto 8000 del host en el teléfono y usa 127.0.0.1,
# que funciona aunque el móvil esté en otra red o con aislamiento de clientes.
#
# Requisitos:
#   - Tailscale corriendo y autenticado (`tailscale status`)
#   - Depuración USB activada en el móvil
#   - Dispositivo autorizado (`adb devices` muestra el serial con estado `device`)
set -euo pipefail
ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ADB="${ANDROID_HOME:-$HOME/Android/Sdk}/platform-tools/adb"
export FLUTTER_ROOT="$ROOT/.tools/toolchain/flutter"
export PATH="$FLUTTER_ROOT/bin:$PATH"
export PUB_CACHE="$ROOT/.tools/pub-cache"
export ANDROID_HOME="${ANDROID_HOME:-$HOME/Android/Sdk}"
export ANDROID_SDK_ROOT="$ANDROID_HOME"
# Gradle y sus cachés viven dentro del proyecto (el HOME del sistema es de solo lectura aquí).
export GRADLE_USER_HOME="${GRADLE_USER_HOME:-$ROOT/.data/gradle}"
export ANDROID_USER_HOME="${ANDROID_USER_HOME:-$ROOT/.data/android}"

if [ ! -x "$ADB" ]; then
  echo "No se encontró adb en $ADB (define ANDROID_HOME o instala platform-tools)" >&2
  exit 1
fi

"$ADB" start-server >/dev/null 2>&1 || true
SERIAL="${1:-$("$ADB" devices | awk 'NR>1 && $2=="device" {print $1; exit}')}"

if [ -z "${SERIAL:-}" ]; then
  echo "No hay ningún dispositivo ADB autorizado." >&2
  echo "Revisa: ajustes de desarrollador → Depuración USB activada y 'Permitir depuración USB' aceptado." >&2
  "$ADB" devices -l >&2
  exit 1
fi

if [ "${REVERSE:-0}" = "1" ]; then
  # `adb reverse` hace que el teléfono alcance el backend por el cable USB.
  "$ADB" -s "$SERIAL" reverse tcp:8000 tcp:8000 >/dev/null
  API="http://127.0.0.1:8000/api/v1"
else
  # Detecta la IP LAN de la máquina y la pasa como API_BASE_URL.
  IP="$(ip route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1); exit}')"
  if [ -z "${IP:-}" ]; then
    echo "No se pudo detectar la IP LAN de esta máquina." >&2
    exit 1
  fi
  API="http://${IP}:8000/api/v1"
fi

echo "Dispositivo: ${SERIAL}"
echo "API:         ${API}"
echo "Comprobando que el backend responde en la LAN..."
if ! curl -fsS --max-time 5 "${API}/config" >/dev/null; then
  echo "ATENCIÓN: el backend no responde en ${API}. Arranca ./scripts/serve.sh en otra terminal." >&2
fi

cd "$ROOT/mobile"
exec flutter run -d "$SERIAL" \
  --dart-define=API_BASE_URL="${API}" \
  --pid-file "$ROOT/.data/flutter-run.pid"
