import '../../../core/network/api_exception.dart';
import '../../../core/storage/local_cache.dart';
import '../../reviews/domain/electoral_state.dart';
import '../../../core/network/api_client.dart';

/// Estado electoral público (fechas y veda) con respaldo en caché.
class ElectoralRepository {
  ElectoralRepository(this._api, this._cache, {Duration? ttl})
      : _ttl = ttl; // ignore: prefer_initializing_formals  (parámetro nombrado + campo privado)

  static const String _key = 'electoral.state';

  final ApiClient _api;
  final LocalCache _cache;
  final Duration? _ttl;

  Future<ElectoralState> fetch({bool forceRefresh = false}) async {
    try {
      final Map<String, dynamic> json = await _api.get('/config');
      final ElectoralState state = ElectoralState.fromJson(json);
      await _cache.writeJson(_key, {
        'electoral_period': state.electoralPeriod,
        'election_date': state.electionDate,
        'runoff_enabled': state.runoffEnabled,
        'runoff_date': state.runoffDate,
        'veda_active': state.vedaActive,
        'veda_message': state.vedaMessage,
        'veda_legal_reference': state.vedaLegalReference,
      });
      return state;
    } on ApiException catch (error) {
      if (!error.isNetworkError) rethrow;
      final CacheEntry? entry = _cache.readJson(_key, ttl: _ttl);
      if (entry != null && entry.value is Map<String, dynamic>) {
        return ElectoralState.fromJson(entry.value as Map<String, dynamic>);
      }
      // Sin red y sin caché: se asume el estado más conservador (sin veda declarada).
      return ElectoralState.unknown;
    }
  }
}
