import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

/// Caché local clave-valor sobre `shared_preferences`.
///
/// Guarda JSON con marca de tiempo para el modo offline-first: si la red falla,
/// la app muestra la última copia descargada en lugar de una pantalla vacía.
class LocalCache {
  LocalCache(this._prefs);

  final SharedPreferences _prefs;

  static const String _prefix = 'cache.';

  Future<void> writeJson(String key, Object value) async {
    final Map<String, dynamic> envelope = {
      'cached_at': DateTime.now().toUtc().toIso8601String(),
      'value': value,
    };
    await _prefs.setString('$_prefix$key', jsonEncode(envelope));
  }

  /// Devuelve el valor cacheado o `null` si no existe / es ilegible / caducó.
  CacheEntry? readJson(String key, {Duration? ttl}) {
    final String? raw = _prefs.getString('$_prefix$key');
    if (raw == null) return null;

    try {
      final dynamic decoded = jsonDecode(raw);
      if (decoded is! Map<String, dynamic>) return null;

      final DateTime cachedAt = DateTime.parse(decoded['cached_at'] as String);
      if (ttl != null && DateTime.now().toUtc().difference(cachedAt) > ttl) {
        return null;
      }
      return CacheEntry(value: decoded['value'], cachedAt: cachedAt.toLocal());
    } on FormatException {
      return null;
    }
  }

  Future<void> remove(String key) => _prefs.remove('$_prefix$key');
}

/// Entrada de caché con su fecha de escritura.
class CacheEntry {
  const CacheEntry({required this.value, required this.cachedAt});

  final Object? value;
  final DateTime cachedAt;
}
