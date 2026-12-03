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
import 'package:democracia_gt/features/candidates/domain/candidate_detail.dart';
import 'package:democracia_gt/features/candidates/domain/candidate_page.dart';
import 'package:democracia_gt/features/candidates/domain/party_ref.dart';
import 'package:democracia_gt/features/candidates/domain/rating.dart';
import 'package:democracia_gt/features/reviews/application/my_reviews_controller.dart';
import 'package:democracia_gt/features/reviews/domain/electoral_state.dart';
import 'package:democracia_gt/features/reviews/domain/my_review.dart';

class _FakeAuth extends AuthController {
  @override
  Future<AuthUser?> build() async => const AuthUser(id: 1, name: 'Ana Ciudadana', email: 'ana@example.gt');
}

const Candidate _candidate = Candidate(
  id: 1,
  slug: 'carlos-mendoza',
  fullName: 'Carlos Mendoza',
  office: 'alcalde',
  officeLabel: 'Alcalde',
  electoralPeriod: '2028-2032',
  party: PartyRef(id: 3, name: 'Movimiento Semilla', acronym: 'SEMILLA', colorHex: '#16A34A'),
  rating: Rating(average: 4.6, count: 1204),
);

class _FakeCandidates extends CandidatesController {
  @override
  Future<CandidatesPage> build() async => const CandidatesPage(items: [_candidate], total: 1);
}

class _FakeReviews extends MyReviewsController {
  @override
  Future<List<MyReview>> build() async => const [];
}

Future<void> _pump(WidgetTester tester, {required bool veda, CandidateDetail? detail}) async {
  SharedPreferences.setMockInitialValues(<String, Object>{});
  final SharedPreferences prefs = await SharedPreferences.getInstance();

  await tester.pumpWidget(
    ProviderScope(
      overrides: [
        sharedPreferencesProvider.overrideWithValue(prefs),
        authControllerProvider.overrideWith(_FakeAuth.new),
        candidatesControllerProvider.overrideWith(_FakeCandidates.new),
        myReviewsControllerProvider.overrideWith(_FakeReviews.new),
        partiesProvider.overrideWith((ref) => const <PartyRef>[]),
        electoralStateProvider.overrideWith(
          (ref) => ElectoralState(vedaActive: veda, vedaMessage: 'No disponible por veda electoral.'),
        ),
        if (detail != null)
          candidateDetailProvider('carlos-mendoza').overrideWith((ref) => detail),
      ],
      child: const DemocraciaApp(),
    ),
  );
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('sin veda, la lista muestra la calificación ciudadana', (tester) async {
    await _pump(tester, veda: false);

    expect(find.text('4.6'), findsOneWidget);
    expect(find.text('1204 votos'), findsOneWidget);
  });

  testWidgets('con veda activa, la lista oculta el promedio aunque haya votos', (tester) async {
    await _pump(tester, veda: true);

    // B1: el índice de popularidad no puede verse durante la veda, ni en Inicio...
    expect(find.text('4.6'), findsNothing);
    expect(find.text('1204 votos'), findsNothing);
    expect(find.text('Carlos Mendoza'), findsOneWidget);

    // ...ni en la pestaña de Candidatos.
    await tester.tap(
      find.descendant(of: find.byType(BottomNavigationBar), matching: find.text('Candidatos')),
    );
    await tester.pumpAndSettle();

    expect(find.text('4.6'), findsNothing);
    expect(find.text('1204 votos'), findsNothing);
    expect(find.text('1 candidatos'), findsOneWidget);
  });

  testWidgets('con veda activa, la ficha muestra el banner legal y conserva las reseñas', (tester) async {
    await _pump(
      tester,
      veda: true,
      detail: CandidateDetail(
        candidate: _candidate,
        biography: 'Ingeniero civil con quince años de servicio público.',
        latestReviews: [
          ReviewPreview(
            authorName: 'Ciudadano G.',
            rating: 4,
            body: 'Buena gestión del agua en la colonia.',
            createdAt: DateTime.now(),
          ),
        ],
        vedaActive: true,
        vedaMessage: 'No disponible por veda electoral.',
        vedaLegalReference: 'Art. 223 Ley Electoral y de Partidos Políticos',
      ),
    );

    await tester.tap(find.text('Carlos Mendoza'));
    await tester.pumpAndSettle();

    expect(find.text('Encuestas temporalmente deshabilitadas'), findsOneWidget);
    expect(find.textContaining('Art. 223'), findsOneWidget);
    expect(find.text('Índice de popularidad'), findsNothing);
    expect(find.text('4.6'), findsNothing);

    // Las reseñas siguen visibles durante la veda (más abajo en la ficha).
    await tester.dragUntilVisible(
      find.text('Buena gestión del agua en la colonia.'),
      find.byType(Scrollable).first,
      const Offset(0, -220),
    );
    await tester.pumpAndSettle();
    expect(find.text('Buena gestión del agua en la colonia.'), findsOneWidget);
  });
}
