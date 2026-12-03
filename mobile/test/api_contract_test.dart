import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';

import 'package:democracia_gt/features/candidates/domain/candidate_detail.dart';
import 'package:democracia_gt/features/candidates/domain/candidate_page.dart';
import 'package:democracia_gt/features/candidates/data/candidates_api.dart';
import 'package:democracia_gt/features/reviews/domain/electoral_state.dart';
import 'package:democracia_gt/features/reviews/domain/my_review.dart';

/// Contrato de la API v1 de Laravel que consume la app. Si el backend cambia la
/// forma del JSON, estos tests fallan antes de que lo haga la interfaz.
void main() {
  test('GET /candidates: página con metadatos, partido y calificación', () {
    final Map<String, dynamic> json = jsonDecode('''
    {
      "data": [
        {
          "id": 42,
          "slug": "maria-lopez",
          "full_name": "María López",
          "ballot_name": "María L.",
          "office": "diputado_distrital",
          "office_label": "Diputado distrital",
          "electoral_period": "2028-2032",
          "party": {"id": 2, "name": "Visión con Valores", "acronym": "VAMOS", "color_hex": "#F2A900"},
          "department": {"id": 9, "name": "Quetzaltenango", "slug": "quetzaltenango"},
          "municipality": null,
          "rating": {"average": 4.35, "count": 87},
          "reviews_count": 87
        }
      ],
      "meta": {"current_page": 1, "last_page": 3, "per_page": 15, "total": 33}
    }
    ''') as Map<String, dynamic>;

    final CandidatesPage page = candidatesPageFromJson(json);
    expect(page.items, hasLength(1));
    expect(page.total, 33);
    expect(page.hasMore, isTrue);

    final dynamic candidate = page.items.single;
    expect(candidate.fullName, 'María López');
    expect(candidate.party.acronym, 'VAMOS');
    expect(candidate.party.color.toARGB32(), 0xFFF2A900);
    expect(candidate.locationAndOffice, 'Quetzaltenango · Diputado distrital');
    expect(candidate.rating.display, '4.3');
    expect(candidate.reviewsCount, 87);
  });

  test('GET /candidates/{slug}: perfil y reseñas recientes', () {
    final Map<String, dynamic> json = jsonDecode('''
    {
      "data": {
        "id": 7,
        "slug": "carlos-mendoza",
        "full_name": "Carlos Mendoza",
        "office": "alcalde",
        "office_label": "Alcalde",
        "electoral_period": "2028-2032",
        "party": {"id": 3, "name": "Movimiento Semilla", "acronym": "SEMILLA", "color_hex": "#16A34A"},
        "department": {"id": 1, "name": "Guatemala", "slug": "guatemala"},
        "municipality": {"id": 5, "name": "Mixco", "slug": "mixco"},
        "rating": {"average": 4.2, "count": 1204},
        "profile": {
          "biography": "Ingeniero civil con 15 años en gestión municipal.",
          "government_plan": "Plan de agua y transporte.",
          "trajectory": "Concejal 2016-2020",
          "profession": "Ingeniero civil",
          "education": "USAC",
          "social_networks": {"x": "https://x.com/ejemplo"},
          "age": 47
        },
        "latest_reviews": [
          {"author_name": "Ciudadano G.", "rating": 4, "body": "Buena gestión del agua.", "created_at": "2026-11-20T10:00:00Z"}
        ],
        "veda": false
      }
    }
    ''') as Map<String, dynamic>;

    final CandidateDetail detail = CandidateDetail.fromJson(json);
    expect(detail.candidate.fullName, 'Carlos Mendoza');
    expect(detail.biography, contains('Ingeniero civil'));
    expect(detail.age, 47);
    expect(detail.latestReviews.single.authorName, 'Ciudadano G.');
    expect(detail.vedaActive, isFalse);
  });

  test('la veda electoral oculta el promedio sin perder las reseñas', () {
    final Map<String, dynamic> json = jsonDecode('''
    {
      "data": {
        "id": 7, "slug": "carlos-mendoza", "full_name": "Carlos Mendoza",
        "office": "alcalde", "office_label": "Alcalde", "electoral_period": "2028-2032",
        "rating": {"average": null, "count": 0},
        "latest_reviews": [
          {"author_name": "Ciudadano G.", "rating": 4, "body": "Buena gestión.", "created_at": "2026-11-20T10:00:00Z"}
        ],
        "veda": true,
        "veda_message": "Por veda electoral, el índice de popularidad no está disponible.",
        "veda_legal_reference": "Art. 223 Ley Electoral y de Partidos Políticos"
      }
    }
    ''') as Map<String, dynamic>;

    final CandidateDetail detail = CandidateDetail.fromJson(json);
    expect(detail.vedaActive, isTrue);
    expect(detail.candidate.rating.hasVotes, isFalse);
    expect(detail.candidate.rating.display, '—');
    expect(detail.latestReviews, hasLength(1));
    expect(detail.vedaLegalReference, contains('Art. 223'));
  });

  test('GET /reviews: estado de moderación de mis reseñas', () {
    final Map<String, dynamic> json = jsonDecode('''
    {
      "data": [
        {"id": 1, "rating": 5, "title": "Bien", "body": "Trabajó por el municipio.", "status": "approved",
         "created_at": "2026-11-01T12:00:00Z", "candidate": {"name": "Carlos Mendoza", "slug": "carlos-mendoza"}},
        {"id": 2, "rating": 2, "body": "Faltó transparencia.", "status": "pending", "created_at": null}
      ]
    }
    ''') as Map<String, dynamic>;

    final List<dynamic> data = json['data'] as List<dynamic>;
    final List<MyReview> reviews = data
        .whereType<Map<String, dynamic>>()
        .map(MyReview.fromJson)
        .toList(growable: false);

    expect(reviews.first.statusLabel, 'Aprobada');
    expect(reviews.first.candidateName, 'Carlos Mendoza');
    expect(reviews.last.statusLabel, 'En revisión');
  });

  test('GET /config: fechas del proceso y bandera de veda', () {
    final Map<String, dynamic> json = jsonDecode('''
    {
      "data": {
        "electoral_period": "2028-2032",
        "election_date": "2027-06-27",
        "runoff_enabled": true,
        "runoff_date": "2027-08-22",
        "veda": {"active": true, "message": "No disponible por veda.", "legal_reference": "Art. 223"}
      }
    }
    ''') as Map<String, dynamic>;

    final ElectoralState state = ElectoralState.fromJson(json);
    expect(state.electoralPeriod, '2028-2032');
    expect(state.runoffEnabled, isTrue);
    expect(state.vedaActive, isTrue);
    expect(state.vedaMessage, 'No disponible por veda.');
  });

  _sourceContractTests();
}

/// Trazabilidad legal: el perfil importado trae su fuente y la app la muestra.
void _sourceContractTests() {
  test('el perfil importado expone source_url y la fecha de verificación', () {
    final Map<String, dynamic> json = jsonDecode('''
    {
      "data": {
        "id": 11, "slug": "candidatura-distrital", "full_name": "Candidatura Distrital",
        "office": "diputado_distrital", "office_label": "Diputado distrital",
        "electoral_period": "2027-2031",
        "rating": {"average": null, "count": 0},
        "profile": {
          "biography": "Biografía importada.",
          "source_url": "https://gobernantes.info/gt/perfil/1",
          "source_name": "Gobernantes.info",
          "is_published": true,
          "consent_given": true,
          "last_verified_at": "2026-11-30T06:40:35-06:00"
        },
        "latest_reviews": []
      }
    }
    ''') as Map<String, dynamic>;

    final CandidateDetail detail = CandidateDetail.fromJson(json);

    expect(detail.hasOfficialSource, isTrue);
    expect(detail.sourceUrl, 'https://gobernantes.info/gt/perfil/1');
    expect(detail.sourceName, 'Gobernantes.info');
    expect(detail.isPublished, isTrue);
    expect(detail.consentGiven, isTrue);
    expect(detail.lastVerifiedAt, isNotNull);
  });

  test('sin source_url no se ofrece el botón de fuente oficial', () {
    final Map<String, dynamic> json = jsonDecode('''
    {"data": {"id": 12, "slug": "sin-fuente", "full_name": "Sin Fuente",
      "office": "alcalde", "office_label": "Alcalde", "electoral_period": "2027-2031",
      "profile": {"biography": "x", "source_url": null}, "latest_reviews": []}}
    ''') as Map<String, dynamic>;

    expect(CandidateDetail.fromJson(json).hasOfficialSource, isFalse);
  });
}
