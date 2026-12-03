import 'package:flutter/material.dart';

import 'app_colors.dart';

/// Escala tipográfica del design system: Wix Madefor Display para titulares,
/// Instrument Sans para texto y etiquetas. Ambos son fuentes variables, así que
/// el peso se aplica con `fontVariations`.
abstract final class AppTypography {
  static const String display = 'WixMadeforDisplay';
  static const String body = 'InstrumentSans';

  static TextStyle _wix(double size, double weight, {Color? color, double? height}) => TextStyle(
        fontFamily: display,
        fontSize: size,
        height: height ?? 1.2,
        color: color ?? AppColors.textPrimary,
        fontVariations: [FontVariation('wght', weight)],
      );

  static TextStyle _sans(double size, double weight, {Color? color, double? height, double? letterSpacing}) =>
      TextStyle(
        fontFamily: body,
        fontSize: size,
        height: height ?? 1.35,
        letterSpacing: letterSpacing,
        color: color ?? AppColors.textPrimary,
        fontVariations: [FontVariation('wght', weight)],
      );

  /// 34 / semibold — cifras destacadas (índice de popularidad).
  static TextStyle get displayLg => _wix(34, 600);

  /// 26 / semibold — nombre del candidato en su ficha.
  static TextStyle get headlineLg => _wix(26, 600);

  /// 22 / semibold — títulos de sección destacados.
  static TextStyle get headlineMd => _wix(22, 600);

  /// 18 / semibold — títulos de sección.
  static TextStyle get titleLg => _wix(18, 600);

  /// 16 / semibold — nombre en tarjetas.
  static TextStyle get titleMd => _wix(16, 600);

  static TextStyle get bodyLg => _sans(16, 400, height: 1.5);
  static TextStyle get bodyMd => _sans(14, 400, height: 1.45);
  static TextStyle get labelLg => _sans(14, 500);
  static TextStyle get labelMd => _sans(12, 500);
  static TextStyle get labelSm => _sans(11, 400, color: AppColors.textMuted);

  /// Números monoespaciados para conteos y cifras tabulares.
  static TextStyle get monoSm => _sans(12, 500, letterSpacing: 0.2);
}
