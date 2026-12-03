import 'package:flutter/material.dart';

import '../theme/app_colors.dart';
import '../theme/app_typography.dart';

/// `rating-stars` / `rating-compact` del design system: 5 estrellas ámbar con
/// soporte de media estrella y cifra tabular opcional.
class RatingStars extends StatelessWidget {
  const RatingStars({
    super.key,
    required this.value,
    this.size = 16,
    this.showValue = false,
    this.emptyLabel = '—',
  });

  final double value;
  final double size;
  final bool showValue;
  final String emptyLabel;

  @override
  Widget build(BuildContext context) {
    final List<Widget> stars = List<Widget>.generate(5, (index) {
      final double fill = (value - index).clamp(0.0, 1.0);
      final IconData icon = fill >= 0.75
          ? Icons.star_rounded
          : fill >= 0.25
              ? Icons.star_half_rounded
              : Icons.star_outline_rounded;
      return Icon(icon, size: size, color: AppColors.amber);
    });

    return Semantics(
      label: value <= 0 ? 'Sin calificaciones' : 'Calificación ${value.toStringAsFixed(1)} de 5',
      excludeSemantics: true,
      child: Row(
        mainAxisSize: MainAxisSize.min,
        children: [
          ...stars,
          if (showValue) ...[
            const SizedBox(width: 6),
            Text(
              value <= 0 ? emptyLabel : value.toStringAsFixed(1),
              style: AppTypography.monoSm.copyWith(color: AppColors.textPrimary),
            ),
          ],
        ],
      ),
    );
  }
}

/// `rating-input`: selector interactivo 1–5 para escribir reseñas.
class RatingInput extends StatelessWidget {
  const RatingInput({super.key, required this.value, required this.onChanged});

  final int value;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) {
    return Row(
      mainAxisAlignment: MainAxisAlignment.start,
      children: List<Widget>.generate(5, (index) {
        final int star = index + 1;
        final bool selected = star <= value;
        return Semantics(
          label: '$star estrellas',
          button: true,
          selected: selected,
          excludeSemantics: true,
          child: InkResponse(
            onTap: () => onChanged(star),
            radius: 26,
            child: SizedBox(
              width: 44,
              height: 44,
              child: Icon(
                selected ? Icons.star_rounded : Icons.star_outline_rounded,
                size: 32,
                color: selected ? AppColors.amber : AppColors.outline,
              ),
            ),
          ),
        );
      }),
    );
  }
}
