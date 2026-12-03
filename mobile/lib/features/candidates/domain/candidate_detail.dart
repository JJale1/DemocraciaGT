import 'candidate.dart';

/// Perfil público del candidato (`/candidates/{slug}`).
class CandidateDetail {
  const CandidateDetail({
    required this.candidate,
    this.biography,
    this.governmentPlan,
    this.trajectory,
    this.profession,
    this.education,
    this.age,
    this.latestReviews = const [],
    this.vedaActive = false,
    this.vedaMessage,
    this.vedaLegalReference,
    this.sourceUrl,
    this.sourceName,
    this.isPublished = false,
    this.consentGiven = false,
    this.lastVerifiedAt,
  });

  final Candidate candidate;
  final String? biography;
  final String? governmentPlan;
  final String? trajectory;
  final String? profession;
  final String? education;
  final int? age;
  final List<ReviewPreview> latestReviews;

  /// Veda electoral: cuando está activa NO se muestran encuestas ni promedio.
  final bool vedaActive;
  final String? vedaMessage;
  final String? vedaLegalReference;

  /// Trazabilidad legal del dato: de dónde salió y cuándo se verificó.
  final String? sourceUrl;
  final String? sourceName;
  final bool isPublished;
  final bool consentGiven;
  final DateTime? lastVerifiedAt;

  /// Sólo se ofrece el botón de fuente cuando hay una URL verificable.
  bool get hasOfficialSource => (sourceUrl ?? '').trim().isNotEmpty;

  factory CandidateDetail.fromJson(Map<String, dynamic> json) {
    final Map<String, dynamic> data = (json['data'] as Map<String, dynamic>?) ?? json;
    final Map<String, dynamic>? profile = data['profile'] as Map<String, dynamic>?;
    final List<dynamic> reviews = (data['latest_reviews'] as List<dynamic>?) ?? const [];

    return CandidateDetail(
      candidate: Candidate.fromJson(data),
      biography: profile?['biography'] as String?,
      governmentPlan: profile?['government_plan'] as String?,
      trajectory: profile?['trajectory'] as String?,
      profession: profile?['profession'] as String?,
      education: profile?['education'] as String?,
      age: profile?['age'] as int?,
      latestReviews: reviews
          .whereType<Map<String, dynamic>>()
          .map(ReviewPreview.fromJson)
          .toList(growable: false),
      sourceUrl: profile?['source_url'] as String?,
      sourceName: profile?['source_name'] as String?,
      isPublished: (profile?['is_published'] as bool?) ?? false,
      consentGiven: (profile?['consent_given'] as bool?) ?? false,
      lastVerifiedAt: DateTime.tryParse(profile?['last_verified_at'] as String? ?? ''),
      vedaActive: (data['veda'] as bool?) ?? false,
      vedaMessage: data['veda_message'] as String?,
      vedaLegalReference: data['veda_legal_reference'] as String?,
    );
  }
}

/// Reseña resumida mostrada en la ficha del candidato (autor anonimizado).
class ReviewPreview {
  const ReviewPreview({
    required this.authorName,
    required this.rating,
    required this.body,
    this.createdAt,
  });

  final String authorName;
  final int rating;
  final String body;
  final DateTime? createdAt;

  factory ReviewPreview.fromJson(Map<String, dynamic> json) => ReviewPreview(
        authorName: json['author_name'] as String? ?? 'Ciudadano',
        rating: (json['rating'] as num?)?.toInt() ?? 0,
        body: json['body'] as String? ?? '',
        createdAt: DateTime.tryParse(json['created_at'] as String? ?? ''),
      );
}
