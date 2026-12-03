import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_spacing.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/widgets/section_header.dart';
import '../../../core/widgets/state_views.dart';
import '../application/my_reviews_controller.dart';
import '../domain/my_review.dart';
import 'widgets/review_tile.dart';

/// Pestaña "Reseñas": historial del ciudadano con su estado de moderación.
class ReviewsScreen extends ConsumerWidget {
  const ReviewsScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final AsyncValue<List<MyReview>> reviews = ref.watch(myReviewsControllerProvider);

    return Scaffold(
      appBar: AppBar(title: const Text('Mis reseñas')),
      body: RefreshIndicator(
        onRefresh: () async => ref.invalidate(myReviewsControllerProvider),
        color: AppColors.primary,
        child: reviews.when(
          loading: () => const Center(child: CircularProgressIndicator(strokeWidth: 2)),
          error: (Object error, _) => ListView(
            children: [
              ErrorRetryView(
                message: error is ApiException ? error.message : 'No se pudieron cargar tus reseñas.',
                onRetry: () => ref.invalidate(myReviewsControllerProvider),
              ),
            ],
          ),
          data: (List<MyReview> items) {
            if (items.isEmpty) {
              return ListView(
                children: [
                  EmptyState(
                    icon: Icons.rate_review_outlined,
                    title: 'Aún no has escrito reseñas',
                    message: 'Califica a tus candidatos para ayudar a otros ciudadanos a decidir.',
                    actionLabel: 'Ver candidatos',
                    onAction: () => context.go('/candidatos'),
                  ),
                ],
              );
            }

            return ListView(
              padding: const EdgeInsets.fromLTRB(AppSpacing.lg, AppSpacing.sm, AppSpacing.lg, AppSpacing.xxl),
              children: [
                SectionHeader(title: '${items.length} reseñas enviadas'),
                for (final MyReview review in items)
                  Padding(
                    padding: const EdgeInsets.only(bottom: AppSpacing.md),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        if (review.candidateName != null)
                          Padding(
                            padding: const EdgeInsets.only(bottom: AppSpacing.xs),
                            child: InkWell(
                              onTap: review.candidateSlug == null
                                  ? null
                                  : () => context.push('/candidato/${review.candidateSlug}'),
                              child: Text(
                                review.candidateName!,
                                style: AppTypography.labelLg.copyWith(color: AppColors.primary),
                              ),
                            ),
                          ),
                        ReviewTile(
                          authorName: 'Mi reseña',
                          rating: review.rating,
                          body: review.body,
                          createdAt: review.createdAt,
                          status: review.status,
                          maxLines: 3,
                        ),
                      ],
                    ),
                  ),
              ],
            );
          },
        ),
      ),
    );
  }
}
