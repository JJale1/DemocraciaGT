import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_spacing.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/widgets/avatar_circle.dart';
import '../../../core/widgets/party_logo.dart';
import '../../../core/widgets/rating_stars.dart';
import '../../../core/widgets/section_header.dart';
import '../../../core/widgets/state_views.dart';
import '../../reviews/presentation/widgets/review_tile.dart';
import 'widgets/official_source_card.dart';
import '../../reviews/presentation/write_review_sheet.dart';
import '../application/candidates_controller.dart';
import '../domain/candidate_detail.dart';

/// Ficha del candidato (diseño 5) con el bloque de veda electoral (diseño 8):
/// durante la veda el índice de popularidad se sustituye por un banner-info
/// y las reseñas siguen visibles.
class CandidateDetailScreen extends ConsumerWidget {
  const CandidateDetailScreen({super.key, required this.slug});

  final String slug;

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final AsyncValue<CandidateDetail> detail = ref.watch(candidateDetailProvider(slug));

    return Scaffold(
      appBar: AppBar(
        leading: IconButton(
          tooltip: 'Volver',
          icon: const Icon(Icons.arrow_back_rounded),
          onPressed: () => context.pop(),
        ),
        actions: [
          IconButton(
            tooltip: 'Compartir',
            icon: const Icon(Icons.share_outlined),
            onPressed: () => ScaffoldMessenger.of(context).showSnackBar(
              const SnackBar(content: Text('Enlace de la ficha copiado (demostración).')),
            ),
          ),
        ],
      ),
      body: detail.when(
        loading: () => const Center(child: CircularProgressIndicator(strokeWidth: 2)),
        error: (Object error, _) => ErrorRetryView(
          message: error is ApiException ? error.message : 'No se pudo cargar la ficha.',
          onRetry: () => ref.invalidate(candidateDetailProvider(slug)),
        ),
        data: (CandidateDetail data) => ListView(
          padding: const EdgeInsets.fromLTRB(AppSpacing.lg, 0, AppSpacing.lg, AppSpacing.xxl),
          children: [
            _Hero(detail: data),
            const SizedBox(height: AppSpacing.lg),
            if (data.hasOfficialSource)
              OfficialSourceCard(
                sourceUrl: data.sourceUrl!,
                sourceName: data.sourceName,
                lastVerifiedAt: data.lastVerifiedAt,
                onError: (String message) => ScaffoldMessenger.of(context).showSnackBar(
                  SnackBar(content: Text(message)),
                ),
              ),
            const SizedBox(height: AppSpacing.xl),
            if (data.vedaActive)
              VedaBanner(
                message: data.vedaMessage,
                legalReference: data.vedaLegalReference,
              )
            else
              _Popularity(detail: data),
            const SizedBox(height: AppSpacing.xl),
            if ((data.biography ?? '').isNotEmpty) ...[
              SectionHeader(title: 'Biografía'),
              Text(data.biography!, style: AppTypography.bodyLg),
              const SizedBox(height: AppSpacing.xl),
            ],
            if ((data.trajectory ?? '').isNotEmpty) ...[
              SectionHeader(title: 'Trayectoria'),
              _Paragraph(text: data.trajectory!),
              const SizedBox(height: AppSpacing.xl),
            ],
            if ((data.governmentPlan ?? '').isNotEmpty) ...[
              SectionHeader(title: 'Propuestas'),
              _Paragraph(text: data.governmentPlan!),
              const SizedBox(height: AppSpacing.xl),
            ],
            SectionHeader(title: 'Reseñas'),
            FilledButton.icon(
              onPressed: () async {
                final bool? created = await showWriteReviewSheet(context, data.candidate);
                if (created == true && context.mounted) {
                  ScaffoldMessenger.of(context).showSnackBar(
                    const SnackBar(content: Text('Tu reseña fue enviada a moderación')),
                  );
                }
              },
              icon: const Icon(Icons.rate_review_outlined, size: 18),
              label: const Text('Escribir reseña'),
            ),
            const SizedBox(height: AppSpacing.lg),
            if (data.latestReviews.isEmpty)
              const EmptyState(
                icon: Icons.chat_bubble_outline_rounded,
                title: 'Todavía no hay reseñas',
                message: 'Sé la primera persona en calificar esta candidatura.',
              )
            else
              for (final ReviewPreview review in data.latestReviews)
                Padding(
                  padding: const EdgeInsets.only(bottom: AppSpacing.md),
                  child: ReviewTile(
                    authorName: review.authorName,
                    rating: review.rating,
                    body: review.body,
                    createdAt: review.createdAt,
                  ),
                ),
          ],
        ),
      ),
    );
  }
}

class _Hero extends StatelessWidget {
  const _Hero({required this.detail});

  final CandidateDetail detail;

  @override
  Widget build(BuildContext context) {
    final Color partyColor = detail.candidate.party?.color ?? AppColors.primary;
    return Column(
      children: [
        AvatarCircle(
          label: _initials(detail.candidate.fullName),
          size: 96,
          background: partyColor.withValues(alpha: 0.14),
          foreground: partyColor,
        ),
        const SizedBox(height: AppSpacing.md),
        Text(detail.candidate.fullName, style: AppTypography.headlineLg, textAlign: TextAlign.center),
        const SizedBox(height: AppSpacing.xs),
        Text(
          detail.candidate.officeLabel,
          style: AppTypography.titleMd.copyWith(color: AppColors.textMuted),
          textAlign: TextAlign.center,
        ),
        if (detail.candidate.party != null) ...[
          const SizedBox(height: AppSpacing.sm),
          PartyChipInline(
            acronym: detail.candidate.party!.acronym,
            color: partyColor,
            name: detail.candidate.party!.name,
          ),
        ],
        if (detail.candidate.electoralPeriod.isNotEmpty) ...[
          const SizedBox(height: AppSpacing.xs),
          Text('Período ${detail.candidate.electoralPeriod}', style: AppTypography.labelSm),
        ],
      ],
    );
  }

  String _initials(String name) {
    final List<String> parts = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
    if (parts.isEmpty) return '?';
    if (parts.length == 1) return parts.first.substring(0, 1).toUpperCase();
    return (parts.first.substring(0, 1) + parts[1].substring(0, 1)).toUpperCase();
  }
}

class _Popularity extends StatelessWidget {
  const _Popularity({required this.detail});

  final CandidateDetail detail;

  @override
  Widget build(BuildContext context) {
    final double average = detail.candidate.rating.safeAverage;
    final int count = detail.candidate.rating.count;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SectionHeader(title: 'Índice de popularidad'),
        Row(
          children: [
            RatingStars(value: average, size: 22),
            const Spacer(),
            Text(detail.candidate.rating.display, style: AppTypography.displayLg),
          ],
        ),
        const SizedBox(height: AppSpacing.sm),
        ClipRRect(
          borderRadius: BorderRadius.circular(4),
          child: LinearProgressIndicator(
            value: (average / 5).clamp(0, 1),
            minHeight: 6,
            backgroundColor: AppColors.surfaceContainer,
            valueColor: const AlwaysStoppedAnimation<Color>(AppColors.amber),
          ),
        ),
        const SizedBox(height: AppSpacing.sm),
        Text('Basado en $count votos', style: AppTypography.labelSm),
      ],
    );
  }
}

class _Paragraph extends StatelessWidget {
  const _Paragraph({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    final List<String> lines = text
        .split(RegExp(r'\n+'))
        .map((line) => line.trim())
        .where((line) => line.isNotEmpty)
        .toList(growable: false);

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        for (final String line in lines)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.sm),
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Padding(
                  padding: const EdgeInsets.only(top: 7, right: AppSpacing.sm),
                  child: Container(
                    width: 5,
                    height: 5,
                    decoration: const BoxDecoration(color: AppColors.primary, shape: BoxShape.circle),
                  ),
                ),
                Expanded(child: Text(line, style: AppTypography.bodyMd)),
              ],
            ),
          ),
      ],
    );
  }
}
