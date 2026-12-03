import 'package:flutter/material.dart';

import '../theme/app_colors.dart';
import '../theme/app_typography.dart';

/// `avatar-image` del design system: iniciales sobre color del partido.
///
/// No se exponen fotos reales en la API v1, así que las iniciales mantienen el
/// mismo peso visual que la imagen del diseño.
class AvatarCircle extends StatelessWidget {
  const AvatarCircle({
    super.key,
    required this.label,
    this.size = 48,
    this.background = AppColors.primaryContainer,
    this.foreground = AppColors.onPrimaryContainer,
    this.border = true,
  });

  final String label;
  final double size;
  final Color background;
  final Color foreground;
  final bool border;

  @override
  Widget build(BuildContext context) {
    return Container(
      width: size,
      height: size,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: background,
        shape: BoxShape.circle,
        border: border ? Border.all(color: AppColors.outlineVariant) : null,
      ),
      child: Text(
        label,
        style: AppTypography.titleMd.copyWith(
          color: foreground,
          fontSize: size * 0.34,
          fontWeight: FontWeight.w600,
        ),
      ),
    );
  }
}
