import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../../../core/theme/app_colors.dart';
import '../../../../core/theme/app_spacing.dart';
import '../../../../core/theme/app_typography.dart';
import '../../../../core/widgets/avatar_circle.dart';
import '../../../../core/widgets/rating_stars.dart';
import '../../../../core/widgets/status_badge.dart';

/// `card-elevated` de reseña: avatar 32 px, nombre, estrellas, fecha y cuerpo.
class ReviewTile extends StatelessWidget {
  const ReviewTile({
    super.key,
    required this.authorName,
    required this.rating,
    required this.body,
    this.createdAt,
    this.status,
    this.maxLines,
  });

  final String authorName;
  final int rating;
  final String body;
  final DateTime? createdAt;

  /// Si se indica, se muestra el badge de moderación.
  final String? status;
  final int? maxLines;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(AppSpacing.md),
      decoration: BoxDecoration(
        color: AppColors.surface,
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: AppColors.outlineVariant),
        boxShadow: AppColors.softShadow,
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              AvatarCircle(label: _initial(authorName), size: 32),
              const SizedBox(width: AppSpacing.sm),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(authorName, style: AppTypography.titleMd, maxLines: 1, overflow: TextOverflow.ellipsis),
                    Row(
                      children: [
                        RatingStars(value: rating.toDouble(), size: 12),
                        const SizedBox(width: AppSpacing.sm),
                        Flexible(
                          child: Text(
                            _formatDate(createdAt),
                            style: AppTypography.labelSm,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              if (status != null) StatusBadge.fromStatus(status!),
            ],
          ),
          const SizedBox(height: AppSpacing.sm),
          Text(
            body,
            style: AppTypography.bodyMd,
            maxLines: maxLines ?? 6,
            overflow: maxLines == null ? TextOverflow.clip : TextOverflow.ellipsis,
          ),
        ],
      ),
    );
  }

  String _initial(String name) =>
      name.trim().isEmpty ? '?' : name.trim().substring(0, 1).toUpperCase();

  String _formatDate(DateTime? date) =>
      date == null ? '' : DateFormat("d 'de' MMMM 'de' y", 'es').format(date.toLocal());
}
