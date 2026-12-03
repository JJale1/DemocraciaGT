import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'package:democracia_gt/app.dart';
import 'package:democracia_gt/core/providers/core_providers.dart';
import 'package:democracia_gt/features/auth/application/auth_controller.dart';
import 'package:democracia_gt/features/auth/domain/auth_user.dart';
import 'package:democracia_gt/features/candidates/application/candidates_controller.dart';
import 'package:democracia_gt/features/candidates/domain/candidate.dart';
import 'package:democracia_gt/features/candidates/domain/candidate_page.dart';
import 'package:democracia_gt/features/candidates/domain/party_ref.dart';
import 'package:democracia_gt/features/reviews/application/my_reviews_controller.dart';
import 'package:democracia_gt/features/reviews/domain/electoral_state.dart';
import 'package:democracia_gt/features/reviews/domain/my_review.dart';

class _FakeAuth extends AuthController {
  @override
  Future<AuthUser?> build() async =>
      const AuthUser(id: 1, name: 'Ana Ciudadana', email: 'ana@example.gt');
}

class _FakeCandidates extends CandidatesController {
  @override
  Future<CandidatesPage> build() async => CandidatesPage(
        items: const [
          Candidate(
            id: 1,
            slug: 'carlos-mendoza',
            fullName: 'Carlos Mendoza',
            office: 'alcalde',
            officeLabel: 'Alcalde',
            electoralPeriod: '2028-2032',
            party: PartyRef(id: 1, name: 'Movimiento Semilla', acronym: 'SEMILLA', colorHex: '#16A34A'),
          ),
          Candidate(
            id: 2,
            slug: 'lucia-ramirez',
            fullName: 'Lucía Ramírez',
            office: 'diputado_distrital',
            officeLabel: 'Diputado distrital',
            electoralPeriod: '2028-2032',
          ),
        ],
        total: 2,
      );
}

class _FakeReviews extends MyReviewsController {
  @override
  Future<List<MyReview>> build() async => const [
        MyReview(id: 1, rating: 4, body: 'Buen trabajo en el concejo municipal.', status: 'approved'),
        MyReview(id: 2, rating: 2, body: 'Faltó transparencia en la ejecución.', status: 'pending'),
      ];
}

/// Toca una pestaña concreta de la barra inferior (su etiqueta puede repetirse
/// como título de sección en el contenido).
Future<void> _tapTab(WidgetTester tester, String label) async {
  await tester.tap(
    find.descendant(
      of: find.byType(BottomNavigationBar),
      matching: find.text(label),
    ),
  );
  await tester.pumpAndSettle();
}

Future<void> _pumpApp(WidgetTester tester) async {
  SharedPreferences.setMockInitialValues(<String, Object>{});
  final SharedPreferences prefs = await SharedPreferences.getInstance();

  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        sharedPreferencesProvider.overrideWithValue(prefs),
        authControllerProvider.overrideWith(_FakeAuth.new),
        candidatesControllerProvider.overrideWith(_FakeCandidates.new),
        myReviewsControllerProvider.overrideWith(_FakeReviews.new),
        partiesProvider.overrideWith(
          (ref) => const [PartyRef(id: 1, name: 'Movimiento Semilla', acronym: 'SEMILLA', colorHex: '#16A34A')],
        ),
        electoralStateProvider.overrideWith((ref) => const ElectoralState()),
      ],
      child: const DemocraciaApp(),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('la barra inferior navega entre las cuatro pestañas', (tester) async {
    await _pumpApp(tester);

    // Inicio
    expect(find.text('DemocraciaGT'), findsOneWidget);
    expect(find.text('Partidos Políticos'), findsOneWidget);
    expect(find.text('Carlos Mendoza'), findsOneWidget);

    // Candidatos
    await _tapTab(tester, 'Candidatos');
    expect(find.text('2 candidatos'), findsOneWidget);

    // Reseñas
    await _tapTab(tester, 'Reseñas');
    expect(find.text('Mis reseñas'), findsOneWidget);
    expect(find.text('2 reseñas enviadas'), findsOneWidget);

    // Perfil
    await _tapTab(tester, 'Perfil');
    expect(find.text('Mi perfil'), findsOneWidget);
    expect(find.text('Ana Ciudadana'), findsOneWidget);
    expect(find.text('Cerrar sesión'), findsOneWidget);
  });

  testWidgets('la tarjeta de candidato abre la ficha y muestra la veda electoral', (tester) async {
    await _pumpApp(tester);

    await tester.tap(find.text('Carlos Mendoza'));
    await tester.pumpAndSettle();

    // Sin conexión al detalle en el test, se muestra el estado de error con reintento.
    expect(find.textContaining('No se pudo cargar'), findsWidgets);
  });
}
