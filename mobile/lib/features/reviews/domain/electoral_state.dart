/// Estado electoral público (`/config`): fechas y veda.
class ElectoralState {
  const ElectoralState({
    this.electoralPeriod,
    this.electionDate,
    this.runoffEnabled = false,
    this.runoffDate,
    this.vedaActive = false,
    this.vedaMessage,
    this.vedaLegalReference,
  });

  final String? electoralPeriod;
  final String? electionDate;
  final bool runoffEnabled;
  final String? runoffDate;
  final bool vedaActive;
  final String? vedaMessage;
  final String? vedaLegalReference;

  factory ElectoralState.fromJson(Map<String, dynamic> json) {
    final Map<String, dynamic> data = (json['data'] as Map<String, dynamic>?) ?? json;
    final Map<String, dynamic>? veda = data['veda'] as Map<String, dynamic>?;
    return ElectoralState(
      electoralPeriod: data['electoral_period'] as String?,
      electionDate: data['election_date'] as String?,
      runoffEnabled: (data['runoff_enabled'] as bool?) ?? false,
      runoffDate: data['runoff_date'] as String?,
      // Se acepta también la forma plana por si el backend no anida `veda`.
      vedaActive: (veda?['active'] as bool?) ?? (data['veda_active'] as bool?) ?? false,
      vedaMessage: veda?['message'] as String? ?? data['veda_message'] as String?,
      vedaLegalReference: veda?['legal_reference'] as String? ?? data['veda_legal_reference'] as String?,
    );
  }

  static const ElectoralState unknown = ElectoralState();
}
