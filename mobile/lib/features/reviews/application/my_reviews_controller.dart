import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers/core_providers.dart';
import '../../auth/application/auth_controller.dart';
import '../../candidates/application/candidates_controller.dart';
import '../domain/my_review.dart';

/// Reseñas del usuario autenticado (vacío si no hay sesión).
final myReviewsControllerProvider =
    AsyncNotifierProvider<MyReviewsController, List<MyReview>>(MyReviewsController.new);

class MyReviewsController extends AsyncNotifier<List<MyReview>> {
  @override
  Future<List<MyReview>> build() async {
    final bool authenticated = ref.watch(authControllerProvider).value != null;
    if (!authenticated) return const [];

    final List<MyReview> reviews = await ref.watch(reviewsRepositoryProvider).fetchMine();
    return reviews;
  }

  Future<MyReview> submit({
    required int candidateId,
    required int rating,
    required String body,
    String? title,
  }) async {
    final MyReview review = await ref.read(reviewsRepositoryProvider).submit(
          candidateId: candidateId,
          rating: rating,
          body: body,
          title: title,
        );

    // Una reseña nueva altera "mis reseñas" y el promedio de la ficha.
    ref.invalidateSelf();
    ref.invalidate(candidatesControllerProvider);
    return review;
  }
}
