/// Reseña del usuario autenticado, con su estado de moderación.
class MyReview {
  const MyReview({
    required this.id,
    required this.rating,
    required this.body,
    required this.status,
    this.title,
    this.createdAt,
    this.candidateName,
    this.candidateSlug,
  });

  final int id;
  final int rating;
  final String body;
  final String status; // pending | approved | rejected
  final String? title;
  final DateTime? createdAt;
  final String? candidateName;
  final String? candidateSlug;

  String get statusLabel => switch (status) {
        'approved' => 'Aprobada',
        'rejected' => 'Rechazada',
        _ => 'En revisión',
      };

  factory MyReview.fromJson(Map<String, dynamic> json) {
    final Map<String, dynamic>? candidate = json['candidate'] as Map<String, dynamic>?;
    return MyReview(
      id: json['id'] as int? ?? 0,
      rating: (json['rating'] as num?)?.toInt() ?? 0,
      body: json['body'] as String? ?? '',
      status: json['status'] as String? ?? 'pending',
      title: json['title'] as String?,
      createdAt: DateTime.tryParse(json['created_at'] as String? ?? ''),
      candidateName: candidate?['name'] as String? ?? json['candidate_name'] as String?,
      candidateSlug: candidate?['slug'] as String? ?? json['candidate_slug'] as String?,
    );
  }
}
