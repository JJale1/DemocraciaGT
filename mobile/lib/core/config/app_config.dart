import 'package:flutter/foundation.dart';

/// Configuración del entorno de la app.
///
/// Orden de resolución de la URL del backend:
/// 1. `--dart-define=API_BASE_URL=...` (tiene prioridad, útil para CI o un servidor remoto).
/// 2. IP de Tailscale detectada automáticamente (si se compila con `--dart-define=TAILSCALE_IP=...`).
/// 3. IP LAN de la computadora de desarrollo (dispositivo físico por USB/Wi-Fi).
/// 4. Emulador de Android (10.0.2.2) o localhost en escritorio/web.
class AppConfig {
  const AppConfig._();

  static const String _overrideBaseUrl = String.fromEnvironment('API_BASE_URL');
  static const String _tailScaleIp = String.fromEnvironment('TAILSCALE_IP');

  /// Base de la API v1 del backend Laravel (Sanctum, tokens Bearer).
  static String get apiBaseUrl {
    if (_overrideBaseUrl.isNotEmpty) return _overrideBaseUrl;

    // Un teléfono físico no ve `localhost` de la computadora: necesita su IP en la LAN/Tailscale.
    if (!kIsWeb) {
      if (_tailScaleIp.isNotEmpty) {
        return 'http://$_tailScaleIp:8000/api/v1';
      }
      // Fallback: IP LAN de desarrollo (actualizar si cambia la red)
      return 'http://192.168.1.215:8000/api/v1';
    }

    return 'http://127.0.0.1:8000/api/v1';
  }

  static const Duration connectTimeout = Duration(seconds: 8);
  static const Duration receiveTimeout = Duration(seconds: 15);

  /// Cuánto tiempo se considera válida la caché local de candidatos.
  static const Duration cacheTtl = Duration(days: 7);

  static const String appName = 'DemocraciaGT';
}
