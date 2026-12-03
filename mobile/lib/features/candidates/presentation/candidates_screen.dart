import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_spacing.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/widgets/state_views.dart';
import '../application/candidates_controller.dart';
import '../domain/candidate.dart';
import '../domain/candidate_page.dart';
import '../domain/candidates_query.dart';
import '../domain/geo_ref.dart';
import '../domain/party_ref.dart';
import 'widgets/candidate_card.dart';
import 'widgets/search_field.dart';

/// Cargos del proceso electoral (mismo vocabulario que el backend).
const Map<String, String> _offices = {
  'presidente': 'Presidente',
  'vicepresidente': 'Vicepresidente',
  'diputado_distrital': 'Diputado distrital',
  'diputado_lista_nacional': 'Diputado lista nacional',
  'alcalde': 'Alcalde',
  'sindico': 'Síndico',
  'concejal': 'Concejal',
};

/// Pantalla de candidatos (diseño 4a) con buscador, chips de filtro y conteo.
class CandidatesScreen extends ConsumerStatefulWidget {
  const CandidatesScreen({super.key});

  @override
  ConsumerState<CandidatesScreen> createState() => _CandidatesScreenState();
}

class _CandidatesScreenState extends ConsumerState<CandidatesScreen> {
  late final TextEditingController _search;

  @override
  void initState() {
    super.initState();
    _search = TextEditingController(text: ref.read(candidatesQueryProvider).search);
  }

  @override
  void dispose() {
    _search.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final CandidatesQuery query = ref.watch(candidatesQueryProvider);
    final AsyncValue<CandidatesPage> page = ref.watch(candidatesControllerProvider);
    final bool vedaActive = ref.watch(electoralStateProvider).value?.vedaActive ?? false;
    final bool fromCache = page.value?.fromCache ?? false;

    return Scaffold(
      appBar: AppBar(title: const Text('Candidatos')),
      body: Column(
        children: [
          Padding(
            padding: const EdgeInsets.fromLTRB(AppSpacing.lg, 0, AppSpacing.lg, AppSpacing.md),
            child: SearchField(
              hintText: 'Buscar candidato o partido',
              controller: _search,
              onChanged: ref.read(candidatesQueryProvider.notifier).setSearch,
              onSubmitted: ref.read(candidatesQueryProvider.notifier).setSearchNow,
            ),
          ),
          SizedBox(
            height: 44,
            child: ListView(
              scrollDirection: Axis.horizontal,
              padding: const EdgeInsets.symmetric(horizontal: AppSpacing.lg),
              children: [
                _FilterChip(
                  label: 'Departamento',
                  selectedLabel: query.departmentName,
                  onTap: () => _pickDepartment(context, ref),
                  onClear: () => ref.read(candidatesQueryProvider.notifier).setDepartment(null),
                ),
                const SizedBox(width: AppSpacing.sm),
                _FilterChip(
                  label: 'Cargo',
                  selectedLabel: query.officeLabel,
                  onTap: () => _pickOffice(context, ref),
                  onClear: () => ref.read(candidatesQueryProvider.notifier).setOffice(null),
                ),
                const SizedBox(width: AppSpacing.sm),
                _FilterChip(
                  label: 'Partido',
                  selectedLabel: query.partyName,
                  onTap: () => _pickParty(context, ref),
                  onClear: () => ref.read(candidatesQueryProvider.notifier).setParty(null),
                  count: query.activeFilterCount > 0 ? page.value?.total : null,
                ),
              ],
            ),
          ),
          const SizedBox(height: AppSpacing.sm),
          Expanded(
            child: page.when(
              loading: () => const Center(child: CircularProgressIndicator(strokeWidth: 2)),
              error: (Object error, _) => ErrorRetryView(
                message: error is ApiException ? error.message : 'No se pudo cargar la lista.',
                onRetry: () => ref.read(candidatesControllerProvider.notifier).refresh(),
              ),
              data: (CandidatesPage result) {
                if (result.isEmpty) {
                  return const EmptyState(
                    title: 'Sin resultados',
                    message: 'Prueba con otros filtros',
                    icon: Icons.search_off_rounded,
                  );
                }
                return RefreshIndicator(
                  onRefresh: () => ref.read(candidatesControllerProvider.notifier).refresh(),
                  color: AppColors.primary,
                  child: ListView(
                    padding: const EdgeInsets.fromLTRB(AppSpacing.lg, 0, AppSpacing.lg, AppSpacing.xxl),
                    children: [
                      if (fromCache)
                        OfflineBanner(
                          onRetry: () => ref.read(candidatesControllerProvider.notifier).refresh(),
                        ),
                      Padding(
                        padding: const EdgeInsets.only(bottom: AppSpacing.md),
                        child: Text(
                          '${result.total} candidatos',
                          style: AppTypography.bodyMd.copyWith(color: AppColors.textMuted),
                        ),
                      ),
                      for (final Candidate candidate in result.items)
                        Padding(
                          padding: const EdgeInsets.only(bottom: AppSpacing.md),
                          child: CandidateCard(
                            candidate: candidate,
                            showTerritory: true,
                            hideRating: vedaActive,
                            onTap: () => context.push('/candidato/${candidate.slug}'),
                          ),
                        ),
                    ],
                  ),
                );
              },
            ),
          ),
        ],
      ),
    );
  }

  Future<void> _pickDepartment(BuildContext context, WidgetRef ref) async {
    final List<GeoRef> departments = await ref.read(departmentsProvider.future);
    if (!context.mounted) return;
    await showModalBottomSheet<void>(
      context: context,
      backgroundColor: AppColors.surface,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) => _OptionSheet(
        title: 'Departamento',
        options: {
          for (final GeoRef department in departments) '${department.id}': department.name,
        },
        onSelected: (key, label) =>
            ref.read(candidatesQueryProvider.notifier).setDepartment(int.parse(key), name: label),
        emptyMessage: 'No hay departamentos disponibles.',
      ),
    );
  }

  Future<void> _pickOffice(BuildContext context, WidgetRef ref) => showModalBottomSheet<void>(
        context: context,
        backgroundColor: AppColors.surface,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
        ),
        builder: (context) => _OptionSheet(
          title: 'Cargo',
          options: _offices,
          onSelected: (key, label) => ref.read(candidatesQueryProvider.notifier).setOffice(key, label: label),
        ),
      );

  Future<void> _pickParty(BuildContext context, WidgetRef ref) async {
    final List<PartyRef> parties = await ref.read(partiesProvider.future);
    if (!context.mounted) return;
    await showModalBottomSheet<void>(
      context: context,
      backgroundColor: AppColors.surface,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(20)),
      ),
      builder: (context) => _OptionSheet(
        title: 'Partido',
        options: {for (final PartyRef party in parties) '${party.id}': '${party.acronym} · ${party.name}'},
        onSelected: (key, label) =>
            ref.read(candidatesQueryProvider.notifier).setParty(int.parse(key), name: label),
        emptyMessage: 'No hay partidos disponibles.',
      ),
    );
  }
}

class _FilterChip extends StatelessWidget {
  const _FilterChip({
    required this.label,
    required this.onTap,
    required this.onClear,
    this.selectedLabel,
    this.count,
  });

  final String label;
  final String? selectedLabel;
  final VoidCallback onTap;
  final VoidCallback onClear;
  final int? count;

  @override
  Widget build(BuildContext context) {
    final bool selected = selectedLabel != null;
    return Semantics(
      button: true,
      selected: selected,
      label: selected ? '$label: $selectedLabel' : 'Filtrar por $label',
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(8),
        child: Container(
          padding: const EdgeInsets.symmetric(horizontal: AppSpacing.md, vertical: AppSpacing.sm),
          decoration: BoxDecoration(
            color: selected ? AppColors.primaryContainer : AppColors.surface,
            borderRadius: BorderRadius.circular(8),
            border: Border.all(color: selected ? AppColors.primary : AppColors.outlineVariant),
          ),
          child: Row(
            mainAxisSize: MainAxisSize.min,
            children: [
              Text(
                selected ? selectedLabel! : (count == null ? label : '$label ($count)'),
                style: AppTypography.labelMd.copyWith(
                  color: selected ? AppColors.onPrimaryContainer : AppColors.textPrimary,
                ),
              ),
              const SizedBox(width: 4),
              if (selected)
                GestureDetector(
                  onTap: onClear,
                  child: const Icon(Icons.close_rounded, size: 14, color: AppColors.onPrimaryContainer),
                )
              else
                const Icon(Icons.expand_more_rounded, size: 16),
            ],
          ),
        ),
      ),
    );
  }
}

class _OptionSheet extends StatelessWidget {
  const _OptionSheet({
    required this.title,
    required this.options,
    required this.onSelected,
    this.emptyMessage = 'Sin opciones.',
  });

  final String title;
  final Map<String, String> options;
  final void Function(String key, String label) onSelected;
  final String emptyMessage;

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Padding(
        padding: const EdgeInsets.fromLTRB(AppSpacing.lg, AppSpacing.lg, AppSpacing.lg, AppSpacing.sm),
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text(title, style: AppTypography.titleLg),
            const SizedBox(height: AppSpacing.md),
            if (options.isEmpty)
              Padding(
                padding: const EdgeInsets.symmetric(vertical: AppSpacing.xl),
                child: Text(emptyMessage, style: AppTypography.bodyMd.copyWith(color: AppColors.textMuted)),
              )
            else
              Flexible(
                child: ListView(
                  shrinkWrap: true,
                  children: [
                    for (final MapEntry<String, String> option in options.entries)
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        title: Text(option.value, style: AppTypography.bodyMd),
                        onTap: () {
                          onSelected(option.key, option.value);
                          Navigator.of(context).pop();
                        },
                      ),
                  ],
                ),
              ),
          ],
        ),
      ),
    );
  }
}
