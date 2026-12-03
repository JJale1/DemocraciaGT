import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'package:democracia_gt/core/network/api_client.dart';
import 'package:democracia_gt/core/network/api_exception.dart';
import 'package:democracia_gt/core/storage/local_cache.dart';
import 'package:democracia_gt/features/candidates/data/candidates_api.dart';
import 'package:democracia_gt/features/candidates/data/candidates_repository.dart';
import 'package:democracia_gt/features/candidates/domain/candidate_page.dart';
import 'package:democracia_gt/features/candidates/domain/candidates_query.dart';

/// Respuesta realista de `GET /api/v1/candidates`.
Map<String, dynamic> _payload() => {
      'data': [
        {
          'id': 7,
          'slug': 'carlos-mendoza',
          'full_name': 'Carlos Mendoza',
          'ballot_name': 'Carlos M.',
          'office': 'alcalde',
          'office_label': 'Alcalde',
          'electoral_period': '2028-2032',
          'party': {'id': 3, 'name': 'Movimiento Semilla', 'acronym': 'SEMILLA', 'color_hex': '#16A34A'},
          'department': {'id': 1, 'name': 'Guatemala', 'slug': 'guatemala'},
          'municipality': {'id': 5, 'name': 'Mixco', 'slug': 'mixco'},
          'rating': {'average': 4.2, 'count': 1204},
          'reviews_count': 1204,
        },
      ],
      'meta': {'current_page': 1, 'last_page': 1, 'per_page': 15, 'total': 1},
    };

class _OnlineApi extends CandidatesApi {
  _OnlineApi() : super(ApiClient());

  @override
  Future<Map<String, dynamic>> fetchCandidatesRaw(
    CandidatesQuery query, {
    int page = 1,
    int perPage = 15,
  }) async =>
      jsonDecode(jsonEncode(_payload())) as Map<String, dynamic>;
}

class _OfflineApi extends CandidatesApi {
  _OfflineApi() : super(ApiClient());

  @override
  Future<Map<String, dynamic>> fetchCandidatesRaw(
    CandidatesQuery query, {
    int page = 1,
    int perPage = 15,
  }) async =>
      throw ApiException.network();
}

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  late LocalCache cache;

  setUp(() async {
    SharedPreferences.setMockInitialValues(<String, Object>{});
    cache = LocalCache(await SharedPreferences.getInstance());
  });

  test('sin red ni caché, la petición falla con ApiException de red', () async {
    final CandidatesRepository repo = CandidatesRepository(_OfflineApi(), cache);

    expect(
      () => repo.fetchPage(const CandidatesQuery()),
      throwsA(isA<ApiException>().having((e) => e.isNetworkError, 'isNetworkError', true)),
    );
  });

  test('la lista descargada se sirve desde la caché cuando no hay red', () async {
    final CandidatesRepository online = CandidatesRepository(_OnlineApi(), cache);
    final CandidatesPage fresh = await online.fetchPage(const CandidatesQuery());

    expect(fresh.fromCache, isFalse);
    expect(fresh.items.single.fullName, 'Carlos Mendoza');
    expect(fresh.items.single.party!.acronym, 'SEMILLA');
    expect(fresh.items.single.rating.average, closeTo(4.2, 0.001));

    // Ahora el dispositivo se queda sin conexión.
    final CandidatesRepository offline = CandidatesRepository(_OfflineApi(), cache);
    final CandidatesPage cached = await offline.fetchPage(const CandidatesQuery());

    expect(cached.fromCache, isTrue);
    expect(cached.cachedAt, isNotNull);
    expect(cached.items.single.slug, 'carlos-mendoza');
    expect(cached.items.single.rating.count, 1204);
    expect(cached.total, 1);
  });

  test('la caché respeta los filtros activos (clave distinta por consulta)', () async {
    final CandidatesRepository online = CandidatesRepository(_OnlineApi(), cache);
    await online.fetchPage(const CandidatesQuery());

    final CandidatesRepository offline = CandidatesRepository(_OfflineApi(), cache);
    await expectLater(
      offline.fetchPage(const CandidatesQuery(search: 'alcalde')),
      throwsA(isA<ApiException>()),
      reason: 'Una búsqueda distinta no debe servirse con la caché de otra consulta',
    );
  });

  test('la caché caduca según el TTL configurado', () async {
    final CandidatesRepository online = CandidatesRepository(_OnlineApi(), cache);
    await online.fetchPage(const CandidatesQuery());

    final CandidatesRepository expired = CandidatesRepository(
      _OfflineApi(),
      cache,
      ttl: const Duration(microseconds: 1),
    );

    await Future<void>.delayed(const Duration(milliseconds: 5));

    await expectLater(
      expired.fetchPage(const CandidatesQuery()),
      throwsA(isA<ApiException>()),
    );
  });
}
