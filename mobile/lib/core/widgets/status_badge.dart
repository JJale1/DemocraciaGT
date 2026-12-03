import 'package:flutter/material.dart';

import '../theme/app_colors.dart';
import '../theme/app_typography.dart';

/// `badge-*` del design system: píldoras de 8 px con etiqueta semántica.
class StatusBadge extends StatelessWidget {
  const StatusBadge({
    super.key,
    required this.label,
    this.background = AppColors.primaryContainer,
    this.foreground = AppColors.onPrimaryContainer,
    this.icon,
  });

  factory StatusBadge.pending() => const StatusBadge(
        label: 'En revisión',
        background: AppColors.amberContainer,
        foreground: Color(0xFF8A4B00),
        icon: Icons.schedule_rounded,
      );

  factory StatusBadge.approved() => const StatusBadge(
        label: 'Aprobada',
        background: AppColors.primaryContainer,
        foreground: AppColors.onPrimaryContainer,
        icon: Icons.verified_rounded,
      );

  factory StatusBadge.rejected() => const StatusBadge(
        label: 'Rechazada',
        background: AppColors.errorContainer,
        foreground: AppColors.error,
        icon: Icons.block_rounded,
      );

  static StatusBadge fromStatus(String status) => switch (status) {
        'approved' => StatusBadge.approved(),
        'rejected' => StatusBadge.rejected(),
        _ => StatusBadge.pending(),
      };

  final String label;
  final Color background;
  final Color foreground;
  final IconData? icon;

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: background,
        borderRadius: BorderRadius.circular(8),
      ),
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          if (icon != null) ...[
            Icon(icon, size: 12, color: foreground),
            const SizedBox(width: 4),
          ],
          Text(label, style: AppTypography.labelMd.copyWith(color: foreground)),
        ],
      ),
    );
  }
}
