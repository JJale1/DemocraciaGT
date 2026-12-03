import 'package:flutter/material.dart';

/// Partido político (referencia ligera para tarjetas y chips).
class PartyRef {
  const PartyRef({
    required this.id,
    required this.name,
    required this.acronym,
    this.colorHex,
  });

  final int id;
  final String name;
  final String acronym;
  final String? colorHex;

  Color get color => _parseHex(colorHex) ?? const Color(0xFF1E5AA8);

  /// Iniciales para el logo circular cuando no hay imagen.
  String get initials => acronym.length <= 3 ? acronym : acronym.substring(0, 3);

  factory PartyRef.fromJson(Map<String, dynamic> json) => PartyRef(
        id: json['id'] as int? ?? 0,
        name: json['name'] as String? ?? '',
        acronym: json['acronym'] as String? ?? '',
        colorHex: json['color_hex'] as String?,
      );
}

Color? _parseHex(String? hex) {
  if (hex == null || hex.isEmpty) return null;
  final String clean = hex.replaceFirst('#', '');
  if (clean.length != 6) return null;
  final int? value = int.tryParse(clean, radix: 16);
  return value == null ? null : Color(0xFF000000 | value);
}
