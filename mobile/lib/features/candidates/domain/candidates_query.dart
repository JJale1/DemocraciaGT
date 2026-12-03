import 'dart:convert';

/// Filtros activos de la pantalla de candidatos.
class CandidatesQuery {
  const CandidatesQuery({
    this.search = '',
    this.departmentId,
    this.departmentName,
    this.office,
    this.officeLabel,
    this.partyId,
    this.partyName,
    this.period,
  });

  final String search;
  final int? departmentId;
  final String? departmentName;
  final String? office;
  final String? officeLabel;
  final int? partyId;
  final String? partyName;
  final String? period;

  bool get hasFilters =>
      departmentId != null || office != null || partyId != null;

  int get activeFilterCount =>
      [departmentId, office, partyId].where((value) => value != null).length;

  CandidatesQuery copyWith({
    String? search,
    int? departmentId,
    String? departmentName,
    String? office,
    String? officeLabel,
    int? partyId,
    String? partyName,
    String? period,
    bool clearDepartment = false,
    bool clearOffice = false,
    bool clearParty = false,
  }) =>
      CandidatesQuery(
        search: search ?? this.search,
        departmentId: clearDepartment ? null : (departmentId ?? this.departmentId),
        departmentName: clearDepartment ? null : (departmentName ?? this.departmentName),
        office: clearOffice ? null : (office ?? this.office),
        officeLabel: clearOffice ? null : (officeLabel ?? this.officeLabel),
        partyId: clearParty ? null : (partyId ?? this.partyId),
        partyName: clearParty ? null : (partyName ?? this.partyName),
        period: period ?? this.period,
      );

  Map<String, dynamic> toQueryParameters({int page = 1, int perPage = 15}) => {
        if (search.trim().isNotEmpty) 'search': search.trim(),
        if (departmentId != null) 'department_id': departmentId,
        if (office != null) 'office': office,
        if (partyId != null) 'party_id': partyId,
        if (period != null) 'period': period,
        'page': page,
        'per_page': perPage,
      };

  /// Clave estable para la caché offline (una entrada por combinación de filtros).
  ///
  /// Se codifican los parámetros como JSON para evitar colisiones del tipo
  /// `search: "foo.1"` con `search: "foo"` + `departmentId: 1`.
  String get cacheKey {
    final Map<String, Object?> params = <String, Object?>{
      'search': search.trim().toLowerCase(),
      'department_id': departmentId,
      'office': office,
      'party_id': partyId,
      'period': period,
    };
    final String encoded = jsonEncode(params);
    return 'candidates.${base64Url.encode(utf8.encode(encoded))}';
  }
}
