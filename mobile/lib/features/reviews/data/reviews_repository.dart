import '../../../core/network/api_client.dart';
import '../domain/my_review.dart';

/// Reseñas ciudadanas: envío y listado propio.
class ReviewsRepository {
  ReviewsRepository(this._api);

  final ApiClient _api;

  Future<List<MyReview>> fetchMine({int page = 1}) async {
    final Map<String, dynamic> json = await _api.get('/reviews', query: {'page': page, 'per_page': 50});
    final List<dynamic> data = (json['data'] as List<dynamic>?) ?? const [];
    return data.whereType<Map<String, dynamic>>().map(MyReview.fromJson).toList(growable: false);
  }

  Future<MyReview> submit({
    required int candidateId,
    required int rating,
    required String body,
    String? title,
  }) async {
    final Map<String, dynamic> json = await _api.post('/reviews', body: {
      'candidate_id': candidateId,
      'rating': rating,
      if (title != null && title.trim().isNotEmpty) 'title': title.trim(),
      'body': body.trim(),
    });
    final Map<String, dynamic> data = (json['data'] as Map<String, dynamic>?) ?? json;
    return MyReview.fromJson(data);
  }
}
