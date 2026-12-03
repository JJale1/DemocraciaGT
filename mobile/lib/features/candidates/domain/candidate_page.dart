import 'candidate.dart';

/// Página de candidatos con metadatos de paginación y de caché.
class CandidatesPage {
  const CandidatesPage({
    required this.items,
    this.currentPage = 1,
    this.lastPage = 1,
    this.total = 0,
    this.fromCache = false,
    this.cachedAt,
  });

  final List<Candidate> items;
  final int currentPage;
  final int lastPage;
  final int total;

  /// true cuando los datos vienen de la caché local (sin red disponible).
  final bool fromCache;
  final DateTime? cachedAt;

  bool get isEmpty => items.isEmpty;
  bool get hasMore => currentPage < lastPage;
}
