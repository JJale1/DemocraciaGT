import '../../../core/network/api_exception.dart';
import '../../../core/storage/local_cache.dart';
import '../domain/candidate.dart';
import '../domain/candidate_detail.dart';
import '../domain/candidate_page.dart';
import '../domain/candidates_query.dart';
import '../domain/geo_ref.dart';
import '../domain/party_ref.dart';
import 'candidates_api.dart';

/// Repositorio offline-first: red primero, caché local como respaldo.
class CandidatesRepository {
  CandidatesRepository(this._api, this._cache, {Duration? ttl}) : _ttl = ttl; // ignore: prefer_initializing_formals

  final CandidatesApi _api;
  final LocalCache _cache;
  final Duration? _ttl;

  static const String _partiesKey = 'parties.list';

  /// Lista de candidatos según los filtros activos.
  ///
  /// Si no hay red (o el servidor no responde) devuelve la última copia
  /// descargada con `fromCache: true`; si tampoco hay caché, propaga el error.
  Future<CandidatesPage> fetchPage(CandidatesQuery query, {int page = 1, int perPage = 15}) async {
    final String key = '${query.cacheKey}.p$page';

    try {
      final Map<String, dynamic> json = await _api.fetchCandidatesRaw(query, page: page, perPage: perPage);
      final CandidatesPage pageResult = candidatesPageFromJson(json);
      await _cache.writeJson(key, {
        'items': pageResult.items.map((c) => c.toJson()).toList(growable: false),
        'meta': {
          'current_page': pageResult.currentPage,
          'last_page': pageResult.lastPage,
          'total': pageResult.total,
        },
      });
      return pageResult;
    } on ApiException catch (error) {
      // Sin red o error del servidor (5xx): se sirve la copia local si existe.
      if (!_isRetriable(error)) rethrow;
      return _cachedPage(key) ?? (throw error);
    }
  }

  /// Errores en los que tiene sentido usar la caché: transporte y 5xx.
  /// Un 4xx (validación, permisos) es un fallo del cliente y se propaga.
  static bool _isRetriable(ApiException error) =>
      error.isNetworkError || (error.statusCode ?? 0) >= 500;

  CandidatesPage? _cachedPage(String key) {
    final CacheEntry? entry = _cache.readJson(key, ttl: _ttl);
    if (entry == null) return null;

    final dynamic value = entry.value;
    if (value is! Map<String, dynamic>) return null;

    final List<dynamic> rawItems = (value['items'] as List<dynamic>?) ?? const [];
    final Map<String, dynamic> meta = (value['meta'] as Map<String, dynamic>?) ?? const {};
    final List<Candidate> items = rawItems
        .whereType<Map<String, dynamic>>()
        .map(Candidate.fromJson)
        .toList(growable: false);

    return CandidatesPage(
      items: items,
      currentPage: meta['current_page'] as int? ?? 1,
      lastPage: meta['last_page'] as int? ?? 1,
      total: meta['total'] as int? ?? items.length,
      fromCache: true,
      cachedAt: entry.cachedAt,
    );
  }

  Future<CandidateDetail> fetchDetail(String slug) async {
    final String key = 'candidate.detail.$slug';
    try {
      final Map<String, dynamic> json = await _api.fetchDetailRaw(slug);
      final CandidateDetail detail = CandidateDetail.fromJson(json);
      await _cache.writeJson(key, _detailToJson(detail));
      return detail;
    } on ApiException catch (error) {
      if (!_isRetriable(error)) rethrow;
      final CacheEntry? entry = _cache.readJson(key, ttl: _ttl);
      if (entry != null && entry.value is Map<String, dynamic>) {
        return _detailFromJson(entry.value as Map<String, dynamic>);
      }
      rethrow;
    }
  }

  /// Departamentos para los chips de filtro. Si el endpoint no está disponible
  /// la pantalla sigue funcionando con los filtros de cargo y partido.
  Future<List<GeoRef>> fetchDepartments() async {
    try {
      return await _api.fetchDepartments();
    } on ApiException {
      return const [];
    }
  }

  Future<List<PartyRef>> fetchParties() async {
    try {
      final List<PartyRef> parties = await _api.fetchParties();
      await _cache.writeJson(_partiesKey, parties.map((p) => {
            'id': p.id,
            'name': p.name,
            'acronym': p.acronym,
            'color_hex': p.colorHex,
          }).toList(growable: false));
      return parties;
    } on ApiException catch (error) {
      if (!_isRetriable(error)) rethrow;
      final CacheEntry? entry = _cache.readJson(_partiesKey, ttl: _ttl);
      final dynamic value = entry?.value;
      if (value is List) {
        return value.whereType<Map<String, dynamic>>().map(PartyRef.fromJson).toList(growable: false);
      }
      rethrow;
    }
  }

  Map<String, dynamic> _detailToJson(CandidateDetail detail) => {
        ...detail.candidate.toJson(),
        'profile': {
          'biography': detail.biography,
          'government_plan': detail.governmentPlan,
          'trajectory': detail.trajectory,
          'profession': detail.profession,
          'education': detail.education,
          'age': detail.age,
        },
        'latest_reviews': detail.latestReviews
            .map((r) => {
                  'author_name': r.authorName,
                  'rating': r.rating,
                  'body': r.body,
                  'created_at': r.createdAt?.toIso8601String(),
                })
            .toList(growable: false),
        'veda': detail.vedaActive,
        'veda_message': detail.vedaMessage,
        'veda_legal_reference': detail.vedaLegalReference,
      };

  CandidateDetail _detailFromJson(Map<String, dynamic> json) => CandidateDetail.fromJson(json);
}
