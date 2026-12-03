import 'package:flutter/material.dart';

import '../../../../core/theme/app_colors.dart';
import '../../../../core/theme/app_spacing.dart';
import '../../../../core/theme/app_typography.dart';
import '../../../../core/widgets/avatar_circle.dart';
import '../../../../core/widgets/party_logo.dart';
import '../../../../core/widgets/rating_stars.dart';
import '../../domain/candidate.dart';

/// `card-elevated` de candidato: avatar 48 px, nombre, cargo, chip de partido y
/// calificación compacta a la derecha (tarjeta del diseño de Stitch).
class CandidateCard extends StatelessWidget {
  const CandidateCard({
    super.key,
    required this.candidate,
    this.onTap,
    this.showTerritory = false,
    this.hideRating = false,
  });

  final Candidate candidate;
  final VoidCallback? onTap;

  /// La pantalla de Candidatos añade la línea "Guatemala · Alcalde".
  final bool showTerritory;

  /// Durante la veda no se muestran promedios.
  final bool hideRating;

  @override
  Widget build(BuildContext context) {
    final Color partyColor = candidate.party?.color ?? AppColors.primary;

    return Semantics(
      button: true,
      label: '${candidate.fullName}, ${candidate.officeLabel}'
          '${candidate.party == null ? '' : ', ${candidate.party!.acronym}'}',
      child: Container(
        decoration: BoxDecoration(
          color: AppColors.surface,
          borderRadius: BorderRadius.circular(12),
          border: Border.all(color: AppColors.outlineVariant),
          boxShadow: AppColors.softShadow,
        ),
        child: Material(
          color: Colors.transparent,
          borderRadius: BorderRadius.circular(12),
          child: InkWell(
            onTap: onTap,
            borderRadius: BorderRadius.circular(12),
            child: Padding(
              padding: const EdgeInsets.all(AppSpacing.md),
              child: Row(
                children: [
                  AvatarCircle(
                    label: _initials(candidate.fullName),
                    background: partyColor.withValues(alpha: 0.14),
                    foreground: partyColor,
                  ),
                  const SizedBox(width: AppSpacing.md),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      mainAxisSize: MainAxisSize.min,
                      children: [
                        Text(
                          candidate.fullName,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: AppTypography.titleMd,
                        ),
                        const SizedBox(height: 2),
                        Text(
                          candidate.officeLabel,
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: AppTypography.bodyMd.copyWith(color: AppColors.textMuted),
                        ),
                        if (candidate.party != null) ...[
                          const SizedBox(height: 4),
                          PartyChipInline(acronym: candidate.party!.acronym, color: partyColor),
                        ],
                        if (showTerritory) ...[
                          const SizedBox(height: 4),
                          Text(candidate.locationAndOffice, style: AppTypography.labelSm),
                        ],
                      ],
                    ),
                  ),
                  const SizedBox(width: AppSpacing.sm),
                  if (!hideRating)
                    Column(
                      mainAxisAlignment: MainAxisAlignment.center,
                      crossAxisAlignment: CrossAxisAlignment.end,
                      children: [
                        RatingStars(value: candidate.rating.safeAverage, size: 14, showValue: true),
                        const SizedBox(height: 2),
                        Text(
                          candidate.rating.hasVotes ? '${candidate.rating.count} votos' : 'Sin votos',
                          style: AppTypography.labelSm,
                        ),
                      ],
                    ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}

String _initials(String name) {
  final List<String> parts = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
  if (parts.isEmpty) return '?';
  if (parts.length == 1) return parts.first.substring(0, 1).toUpperCase();
  return (parts.first.substring(0, 1) + parts[1].substring(0, 1)).toUpperCase();
}
