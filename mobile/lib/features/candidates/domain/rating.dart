/// Calificación ciudadana agregada (sólo reseñas aprobadas).
class Rating {
  const Rating({this.average, this.count = 0});

  final double? average;
  final int count;

  bool get hasVotes => average != null && count > 0;

  /// Valor seguro para pintar estrellas (0 cuando no hay votos o hay veda).
  double get safeAverage => average ?? 0;

  String get display => hasVotes ? average!.toStringAsFixed(1) : '—';

  factory Rating.fromJson(Map<String, dynamic>? json) {
    if (json == null) return const Rating();
    return Rating(
      average: _toDouble(json['average']),
      count: _toInt(json['count']) ?? 0,
    );
  }

  static const Rating empty = Rating();
}


/// Eloquent puede serializar `decimal` como string ("4.20"): se acepta igual.
double? _toDouble(Object? value) {
  if (value is num) return value.toDouble();
  if (value is String) return double.tryParse(value.replaceAll(',', '.'));
  return null;
}

int? _toInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}
