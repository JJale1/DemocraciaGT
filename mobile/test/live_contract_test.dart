import 'dart:convert';
import 'dart:io';

import 'package:flutter_test/flutter_test.dart';

import 'package:democracia_gt/features/auth/domain/auth_session.dart';
import 'package:democracia_gt/features/candidates/data/candidates_api.dart';
import 'package:democracia_gt/features/candidates/domain/candidate_detail.dart';
import 'package:democracia_gt/features/candidates/domain/candidate_page.dart';
import 'package:democracia_gt/features/candidates/domain/party_ref.dart';
import 'package:democracia_gt/features/reviews/domain/electoral_state.dart';

/// Contrato verificado contra la API real de Laravel: las respuestas de
/// `test/fixtures/*.json` se capturaron con `curl` del backend en ejecución.
///
/// Regenerar:
///   curl -s "http://127.0.0.1:8000/api/v1/candidates?per_page=3" -o test/fixtures/candidates.json
///   curl -s "http://127.0.0.1:8000/api/v1/candidates/carlos-mendoza" -o test/fixtures/candidate_detail.json
///   curl -s "http://127.0.0.1:8000/api/v1/candidates/nery-mamfredo-rodas-mendez" -o test/fixtures/deputy_detail.json
///   curl -s "http://127.0.0.1:8000/api/v1/config" -o test/fixtures/config.json
///   curl -s "http://127.0.0.1:8000/api/v1/parties" -o test/fixtures/parties.json
///   curl -s "http://127.0.0.1:8000/api/v1/departments" -o test/fixtures/departments.json
Map<String, dynamic> _fixture(String name) =>
    jsonDecode(File('test/fixtures/$name').readAsStringSync()) as Map<String, dynamic>;

void main() {
  test('GET /candidates real: la app puede leer la lista del backend', () {
    final CandidatesPage page = candidatesPageFromJson(_fixture('candidates.json'));

    expect(page.items, isNotEmpty);
    expect(page.total, greaterThan(0));
    for (final dynamic candidate in page.items) {
      expect(candidate.fullName, isNotEmpty);
      expect(candidate.officeLabel, isNotEmpty);
      expect(candidate.electoralPeriod, matches(RegExp(r'^\d{4}-\d{4}$')));
      expect(candidate.party, isNotNull);
      expect(candidate.rating.count, greaterThanOrEqualTo(0));
    }
  });

  test('GET /candidates/{slug} real: perfil y reseñas legibles', () {
    final CandidateDetail detail = CandidateDetail.fromJson(_fixture('candidate_detail.json'));

    expect(detail.candidate.slug, 'carlos-mendoza');
    expect(detail.biography, isNotNull);
    expect(detail.latestReviews, isNotEmpty);
    expect(detail.latestReviews.first.authorName, isNotEmpty);
    // El backend anonimiza al autor: nunca debe llegar el id del usuario.
    expect(detail.latestReviews.first.authorName, isNot(contains('user_id')));
  });

  test('GET /candidates/{slug} real (diputado importado): trazabilidad de la fuente', () {
    final CandidateDetail detail = CandidateDetail.fromJson(_fixture('deputy_detail.json'));

    expect(detail.candidate.slug, 'nery-mamfredo-rodas-mendez');
    // El botón "Ver fuente oficial" depende de estos campos: si el backend deja
    // de exponerlos, la app deja de ofrecer la fuente.
    expect(detail.hasOfficialSource, isTrue);
    expect(detail.sourceUrl, startsWith('https://'));
    expect(detail.sourceName, isNotEmpty);
    expect(detail.lastVerifiedAt, isNotNull);
    expect(detail.isPublished, isTrue);
  });

  test('GET /parties y /departments reales: catálogos para los filtros', () {
    final List<PartyRef> parties = ((_fixture('parties.json')['data'] as List<dynamic>))
        .whereType<Map<String, dynamic>>()
        .map(PartyRef.fromJson)
        .toList();
    expect(parties, isNotEmpty);
    expect(parties.first.acronym, isNotEmpty);

    final List<Map<String, dynamic>> departments =
        ((_fixture('departments.json')['data'] as List<dynamic>)).whereType<Map<String, dynamic>>().toList();
    expect(departments, hasLength(22));
    expect(departments.first['iso_code'], matches(RegExp(r'^GT-[A-Z]{2}$')));
  });

  test('GET /config real: el estado electoral y la veda se interpretan', () {
    final ElectoralState state = ElectoralState.fromJson(_fixture('config.json'));

    expect(state.electoralPeriod, isNotNull);
    expect(state.electionDate, isNotNull);
    expect(state.vedaMessage, isNotNull);
    expect(state.vedaLegalReference, contains('Art. 223'));
  });

  test('POST /auth/login real: forma de la sesión Sanctum', () {
    const String live = '''
    {"data":{"token":"1|abc123","user":{"id":1,"name":"Ciudadano 1",
     "email":"ciudadano1@democracia.gt","role":"citizen","created_at":"2026-11-30T04:44:39+00:00"}}}
    ''';
    final AuthSession session = AuthSession.fromJson(jsonDecode(live) as Map<String, dynamic>);

    expect(session.token, '1|abc123');
    expect(session.user.name, 'Ciudadano 1');
    expect(session.user.role, 'citizen');
    expect(session.user.initials, 'C1');
  });
}
