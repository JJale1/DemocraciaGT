/// Referencia geográfica (departamento o municipio).
class GeoRef {
  const GeoRef({required this.id, required this.name, this.slug});

  final int id;
  final String name;
  final String? slug;

  factory GeoRef.fromJson(Map<String, dynamic> json) => GeoRef(
        id: json['id'] as int? ?? 0,
        name: json['name'] as String? ?? '',
        slug: json['slug'] as String?,
      );
}
