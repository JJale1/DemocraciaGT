import 'package:flutter/material.dart';

/// Tokens de color del design system de Stitch (DemocraciaGT).
///
/// Paleta azul-blanco serena, texto gris muy oscuro (#1A1A1B, nunca negro puro),
/// ámbar #D97706 para las calificaciones y superficie #F9F9FE.
abstract final class AppColors {
  static const Color background = Color(0xFFF9F9FE);
  static const Color surface = Color(0xFFFFFFFF);
  static const Color surfaceContainer = Color(0xFFF1F3F8);
  static const Color surfaceContainerLow = Color(0xFFF6F8FC);

  static const Color textPrimary = Color(0xFF1A1A1B);
  static const Color textMuted = Color(0xFF5C5C61);

  /// Azul sereno del sistema cívico.
  static const Color primary = Color(0xFF1E5AA8);
  static const Color primaryContainer = Color(0xFFE3ECFA);
  static const Color onPrimaryContainer = Color(0xFF16406F);
  static const Color secondaryContainer = Color(0xFFE8EEF9);

  static const Color amber = Color(0xFFD97706);
  static const Color amberContainer = Color(0xFFFDF1DC);

  static const Color error = Color(0xFFB42318);
  static const Color errorContainer = Color(0xFFFDECEA);

  static const Color outline = Color(0xFFD7DBE3);
  static const Color outlineVariant = Color(0xFFE6E9EF);

  /// Sombra ambiental suave (sin drop shadows duros).
  static List<BoxShadow> get softShadow => [
        BoxShadow(
          color: const Color(0xFF1A1A1B).withValues(alpha: 0.05),
          blurRadius: 18,
          offset: const Offset(0, 6),
        ),
        BoxShadow(
          color: const Color(0xFF1A1A1B).withValues(alpha: 0.03),
          blurRadius: 3,
          offset: const Offset(0, 1),
        ),
      ];
}
