import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/theme/app_colors.dart';
import '../../../core/theme/app_spacing.dart';
import '../../../core/theme/app_typography.dart';
import '../../../core/widgets/section_header.dart';
import '../../../core/widgets/state_views.dart';
import '../application/candidates_controller.dart';
import '../domain/candidate.dart';
import '../domain/candidate_page.dart';
import '../domain/party_ref.dart';
import 'widgets/candidate_card.dart';
import 'widgets/party_row.dart';
import 'widgets/search_field.dart';

/// Pantalla de inicio (diseño 3): barra con marca + buscar, buscador, partidos
/// políticos en fila horizontal y tarjetas de candidatos desde la API.
class HomeScreen extends ConsumerWidget {
  const HomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final AsyncValue<CandidatesPage> candidates = ref.watch(candidatesControllerProvider);
    final AsyncValue<List<PartyRef>> parties = ref.watch(partiesProvider);
    final bool fromCache = candidates.value?.fromCache ?? false;
    final bool vedaActive = ref.watch(electoralStateProvider).value?.vedaActive ?? false;

    return Scaffold(
      appBar: AppBar(
        title: Text('DemocraciaGT', style: AppTypography.titleLg),
        actions: [
          IconButton(
            tooltip: 'Buscar candidato',
            icon: const Icon(Icons.search_rounded),
            onPressed: () => context.go('/candidatos'),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () => ref.read(candidatesControllerProvider.notifier).refresh(),
        color: AppColors.primary,
        child: ListView(
          padding: const EdgeInsets.fromLTRB(AppSpacing.lg, AppSpacing.sm, AppSpacing.lg, AppSpacing.xxl),
          children: [
            SearchField(
              hintText: 'Buscar candidato o partido',
              readOnly: true,
              onTap: () => context.go('/candidatos'),
            ),
            const SizedBox(height: AppSpacing.xl),
            if (fromCache) ...[
              OfflineBanner(
                onRetry: () => ref.read(candidatesControllerProvider.notifier).refresh(),
                message: 'Sin conexión. Mostrando la lista descargada el '
                    '${_formatDate(candidates.value?.cachedAt)}.',
              ),
            ],
            SectionHeader(
              title: 'Partidos Políticos',
              trailing: parties.value == null
                  ? null
                  : Text(
                      '${parties.value!.length}',
                      style: AppTypography.labelSm,
                    ),
            ),
            parties.when(
              data: (List<PartyRef> items) => PartyRow(
                parties: items,
                onSelected: (PartyRef party) {
                  ref.read(candidatesQueryProvider.notifier).setParty(party.id, name: party.name);
                  context.go('/candidatos');
                },
              ),
              loading: () => const SizedBox(
                height: 88,
                child: Center(child: CircularProgressIndicator(strokeWidth: 2)),
              ),
              error: (_, _) => Text('No se pudieron cargar los partidos.', style: AppTypography.labelSm),
            ),
            const SizedBox(height: AppSpacing.xl),
            SectionHeader(
              title: 'Candidatos',
              trailing: TextButton(
                onPressed: () => context.go('/candidatos'),
                child: Text('Ver todos', style: AppTypography.labelMd.copyWith(color: AppColors.primary)),
              ),
            ),
            candidates.when(
              data: (CandidatesPage page) => _CandidateList(
                candidates: page.items.take(4).toList(growable: false),
                total: page.total,
                hideRating: vedaActive,
              ),
              loading: () => Column(
                children: List<Widget>.generate(
                  4,
                  (_) => const Padding(
                    padding: EdgeInsets.only(bottom: AppSpacing.md),
                    child: SkeletonCard(),
                  ),
                ),
              ),
              error: (Object error, _) => ErrorRetryView(
                message: error is ApiException ? error.message : 'Error inesperado al cargar candidatos.',
                onRetry: () => ref.read(candidatesControllerProvider.notifier).refresh(),
              ),
            ),
          ],
        ),
      ),
    );
  }

  String _formatDate(DateTime? date) {
    if (date == null) return 'recientemente';
    final String day = date.day.toString().padLeft(2, '0');
    final String month = date.month.toString().padLeft(2, '0');
    return '$day/$month/${date.year}';
  }
}

class _CandidateList extends StatelessWidget {
  const _CandidateList({required this.candidates, required this.total, this.hideRating = false});

  final List<Candidate> candidates;
  final int total;
  final bool hideRating;

  @override
  Widget build(BuildContext context) {
    if (candidates.isEmpty) {
      return const EmptyState(
        title: 'Aún no hay candidatos',
        message: 'Cuando la API publique candidaturas aparecerán en esta sección.',
        icon: Icons.groups_outlined,
      );
    }

    return Column(
      children: [
        for (final Candidate candidate in candidates)
          Padding(
            padding: const EdgeInsets.only(bottom: AppSpacing.md),
            child: CandidateCard(
              candidate: candidate,
              hideRating: hideRating,
              onTap: () => context.push('/candidato/${candidate.slug}'),
            ),
          ),
        if (total > candidates.length)
          Padding(
            padding: const EdgeInsets.only(top: AppSpacing.sm),
            child: Text('$total candidaturas registradas', style: AppTypography.labelSm),
          ),
      ],
    );
  }
}
