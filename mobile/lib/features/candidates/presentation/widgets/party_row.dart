import 'package:flutter/material.dart';

import '../../../../core/theme/app_colors.dart';
import '../../../../core/theme/app_spacing.dart';
import '../../../../core/theme/app_typography.dart';
import '../../../../core/widgets/party_logo.dart';
import '../../domain/party_ref.dart';

/// Fila horizontal desplazable "Partidos Políticos" (logos circulares de 48 px).
class PartyRow extends StatelessWidget {
  const PartyRow({super.key, required this.parties, this.onSelected});

  final List<PartyRef> parties;
  final ValueChanged<PartyRef>? onSelected;

  @override
  Widget build(BuildContext context) {
    if (parties.isEmpty) return const SizedBox.shrink();

    return SizedBox(
      height: 88,
      child: ListView.separated(
        scrollDirection: Axis.horizontal,
        padding: EdgeInsets.zero,
        itemCount: parties.length,
        separatorBuilder: (_, _) => const SizedBox(width: AppSpacing.lg),
        itemBuilder: (context, index) {
          final PartyRef party = parties[index];
          return Semantics(
            button: true,
            label: 'Partido ${party.name}',
            child: InkWell(
              onTap: onSelected == null ? null : () => onSelected!(party),
              borderRadius: BorderRadius.circular(12),
              child: SizedBox(
                width: 64,
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    PartyLogo(acronym: party.initials, color: party.color),
                    const SizedBox(height: AppSpacing.sm),
                    Text(
                      party.acronym,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      textAlign: TextAlign.center,
                      style: AppTypography.labelMd.copyWith(color: AppColors.textMuted),
                    ),
                  ],
                ),
              ),
            ),
          );
        },
      ),
    );
  }
}
