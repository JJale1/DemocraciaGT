import 'package:flutter/material.dart';

import '../theme/app_colors.dart';
import '../theme/app_typography.dart';

/// `party-logo-circular` (48 px con anillo) y `party-chip-inline`.
class PartyLogo extends StatelessWidget {
  const PartyLogo({
    super.key,
    required this.acronym,
    required this.color,
    this.size = 48,
  });

  final String acronym;
  final Color color;
  final double size;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.12),
        shape: BoxShape.circle,
        border: Border.all(color: AppColors.outlineVariant),
        boxShadow: AppColors.softShadow,
      ),
      child: Text(
        acronym,
        maxLines: 1,
        overflow: TextOverflow.clip,
        textAlign: TextAlign.center,
        style: AppTypography.labelMd.copyWith(
          color: color,
          fontWeight: FontWeight.w600,
        ),
      ),
    );
  }
}

/// Logo + siglas en horizontal (dentro de tarjetas y fichas).
class PartyChipInline extends StatelessWidget {
  const PartyChipInline({
    super.key,
    required this.acronym,
    required this.color,
    this.name,
  });

  final String acronym;
  final Color color;
  final String? name;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 8,
          height: 8,
          decoration: BoxDecoration(color: color, shape: BoxShape.circle),
        ),
        const SizedBox(width: 6),
        Flexible(
          child: Text(
            name == null ? acronym : '$acronym · $name',
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: AppTypography.labelMd.copyWith(color: AppColors.textMuted),
          ),
        ),
      ],
    );
  }
}
