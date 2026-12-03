import 'dart:async';

import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/providers/core_providers.dart';
import '../../reviews/domain/electoral_state.dart';
import '../domain/candidate_detail.dart';
import '../domain/candidate_page.dart';
import '../domain/candidates_query.dart';
import '../domain/geo_ref.dart';
import '../domain/party_ref.dart';

/// Filtros de búsqueda de la pantalla de candidatos (con debounce en el texto).
final candidatesQueryProvider =
    NotifierProvider<CandidatesQueryController, CandidatesQuery>(CandidatesQueryController.new);

class CandidatesQueryController extends Notifier<CandidatesQuery> {
  Timer? _debounce;

  @override
  CandidatesQuery build() {
    ref.onDispose(() => _debounce?.cancel());
    return const CandidatesQuery();
  }

  /// Búsqueda con retardo de 350 ms para no golpear la API en cada tecla.
  void setSearch(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), () {
      state = state.copyWith(search: value);
    });
  }

  void setSearchNow(String value) {
    _debounce?.cancel();
    state = state.copyWith(search: value);
  }

  void setDepartment(int? id, {String? name}) {
    state = id == null
        ? state.copyWith(clearDepartment: true)
        : state.copyWith(departmentId: id, departmentName: name);
  }

  void setOffice(String? office, {String? label}) {
    state = office == null
        ? state.copyWith(clearOffice: true)
        : state.copyWith(office: office, officeLabel: label);
  }

  void setParty(int? id, {String? name}) {
    state = id == null
        ? state.copyWith(clearParty: true)
        : state.copyWith(partyId: id, partyName: name);
  }

  void clearFilters() => state = const CandidatesQuery();
}

/// Lista de candidatos con respaldo offline.
final candidatesControllerProvider =
    AsyncNotifierProvider<CandidatesController, CandidatesPage>(CandidatesController.new);

class CandidatesController extends AsyncNotifier<CandidatesPage> {
  @override
  Future<CandidatesPage> build() async {
    final CandidatesQuery query = ref.watch(candidatesQueryProvider);
    return ref.watch(candidatesRepositoryProvider).fetchPage(query);
  }

  /// Reintento manual (banner offline / pull-to-refresh).
  ///
  /// Si ya hay datos se mantienen en pantalla mientras se recarga (el
  /// RefreshIndicator aporta el feedback), evitando el doble spinner y el parpadeo.
  Future<void> refresh() async {
    final CandidatesQuery query = ref.read(candidatesQueryProvider);
    if (!state.hasValue) state = const AsyncValue.loading();
    state = await AsyncValue.guard(
      () => ref.read(candidatesRepositoryProvider).fetchPage(query),
    );
  }
}

/// Partidos para la fila horizontal del inicio.
final partiesProvider = FutureProvider<List<PartyRef>>(
  (ref) => ref.watch(candidatesRepositoryProvider).fetchParties(),
);

/// Departamentos disponibles para filtrar (vacío si el endpoint no existe).
final departmentsProvider = FutureProvider<List<GeoRef>>(
  (ref) => ref.watch(candidatesRepositoryProvider).fetchDepartments(),
);

/// Detalle por slug (pushed route).
final candidateDetailProvider = FutureProvider.autoDispose.family<CandidateDetail, String>(
  (ref, slug) => ref.watch(candidatesRepositoryProvider).fetchDetail(slug),
);

/// Estado electoral público (fechas y veda), con caché para uso offline.
final electoralStateProvider = FutureProvider<ElectoralState>(
  (ref) => ref.watch(electoralRepositoryProvider).fetch(),
);
