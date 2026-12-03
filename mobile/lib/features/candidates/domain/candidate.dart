import 'geo_ref.dart';
import 'party_ref.dart';
import 'rating.dart';

/// Candidatura tal como la lista `/candidates` (y la cabecera del detalle).
class Candidate {
  const Candidate({
    required this.id,
    required this.slug,
    required this.fullName,
    required this.office,
    required this.officeLabel,
    required this.electoralPeriod,
    this.ballotName,
    this.party,
    this.department,
    this.municipality,
    this.rating = Rating.empty,
    this.reviewsCount = 0,
  });

  final int id;
  final String slug;
  final String fullName;
  final String? ballotName;
  final String office;
  final String officeLabel;
  final String electoralPeriod;
  final PartyRef? party;
  final GeoRef? department;
  final GeoRef? municipality;
  final Rating rating;
  final int reviewsCount;

  /// Línea secundaria de la tarjeta: "Guatemala · Alcalde".
  String get locationAndOffice {
    final String territory = municipality?.name ?? department?.name ?? 'Guatemala';
    return '$territory · $officeLabel';
  }

  factory Candidate.fromJson(Map<String, dynamic> json) => Candidate(
        id: _asInt(json['id']) ?? 0,
        slug: json['slug'] as String? ?? '',
        fullName: json['full_name'] as String? ?? 'Candidato sin nombre',
        ballotName: json['ballot_name'] as String?,
        office: json['office'] as String? ?? '',
        officeLabel: json['office_label'] as String? ?? _humanize(json['office'] as String?),
        electoralPeriod: json['electoral_period'] as String? ?? '',
        party: json['party'] is Map<String, dynamic> ? PartyRef.fromJson(json['party'] as Map<String, dynamic>) : null,
        department: json['department'] is Map<String, dynamic> ? GeoRef.fromJson(json['department'] as Map<String, dynamic>) : null,
        municipality: json['municipality'] is Map<String, dynamic> ? GeoRef.fromJson(json['municipality'] as Map<String, dynamic>) : null,
        rating: Rating.fromJson(json['rating'] as Map<String, dynamic>?),
        reviewsCount: _asInt(json['reviews_count']) ??
            _asInt((json['rating'] as Map<String, dynamic>?)?['count']) ??
            0,
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'slug': slug,
        'full_name': fullName,
        'ballot_name': ballotName,
        'office': office,
        'office_label': officeLabel,
        'electoral_period': electoralPeriod,
        'party': party == null ? null : {'id': party!.id, 'name': party!.name, 'acronym': party!.acronym, 'color_hex': party!.colorHex},
        'department': department == null ? null : {'id': department!.id, 'name': department!.name, 'slug': department!.slug},
        'municipality': municipality == null ? null : {'id': municipality!.id, 'name': municipality!.name, 'slug': municipality!.slug},
        'rating': {'average': rating.average, 'count': rating.count},
        'reviews_count': reviewsCount,
      };
}

String _humanize(String? value) {
  if (value == null || value.isEmpty) return 'Candidatura';
  final String spaced = value.replaceAll('_', ' ');
  return spaced.isEmpty ? value : spaced[0].toUpperCase() + spaced.substring(1);
}


int? _asInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}
