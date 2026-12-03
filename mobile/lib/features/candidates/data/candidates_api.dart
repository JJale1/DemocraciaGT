import '../../../core/network/api_client.dart';
import '../domain/candidate_page.dart';
import '../domain/candidates_query.dart';
import '../domain/candidate.dart';
import '../domain/geo_ref.dart';
import '../domain/party_ref.dart';

/// Llamadas HTTP del dominio de candidatos.
class CandidatesApi {
  CandidatesApi(this._api);

  final ApiClient _api;

  Future<Map<String, dynamic>> fetchCandidatesRaw(CandidatesQuery query, {int page = 1, int perPage = 15}) {
    return _api.get('/candidates', query: query.toQueryParameters(page: page, perPage: perPage));
  }

  Future<Map<String, dynamic>> fetchDetailRaw(String slug) => _api.get('/candidates/$slug');

  Future<List<GeoRef>> fetchDepartments() async {
    final Map<String, dynamic> json = await _api.get('/departments');
    final List<dynamic> items = (json['data'] as List<dynamic>?) ?? const [];
    return items.whereType<Map<String, dynamic>>().map(GeoRef.fromJson).toList(growable: false);
  }

  Future<List<PartyRef>> fetchParties() async {
    final Map<String, dynamic> json = await _api.get('/parties');
    final List<dynamic> items = (json['data'] as List<dynamic>?) ?? const [];
    return items.whereType<Map<String, dynamic>>().map(PartyRef.fromJson).toList(growable: false);
  }
}

/// Construye una página a partir de la respuesta cruda de Laravel.
CandidatesPage candidatesPageFromJson(Map<String, dynamic> json, {bool fromCache = false, DateTime? cachedAt}) {
  final List<dynamic> data = (json['data'] as List<dynamic>?) ?? const [];
  final Map<String, dynamic> meta = (json['meta'] as Map<String, dynamic>?) ?? const {};
  return CandidatesPage(
    items: data.whereType<Map<String, dynamic>>().map(Candidate.fromJson).toList(growable: false),
    currentPage: meta['current_page'] as int? ?? 1,
    lastPage: meta['last_page'] as int? ?? 1,
    total: meta['total'] as int? ?? data.length,
    fromCache: fromCache,
    cachedAt: cachedAt,
  );
}
