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
import 'package:democracia_gt/features/reviews/application/my_reviews_controller.dart';
import 'package:democracia_gt/features/reviews/domain/electoral_state.dart';
import 'package:democracia_gt/features/reviews/domain/my_review.dart';

class _FakeAuth extends AuthController {
  @override
  Future<AuthUser?> build() async => const AuthUser(id: 1, name: 'Ana Ciudadana', email: 'ana@example.gt');
}

const Candidate _candidate = Candidate(
  id: 11,
  slug: 'candidatura-distrital',
  fullName: 'Candidatura Distrital',
  office: 'diputado_distrital',
  officeLabel: 'Diputado distrital',
  electoralPeriod: '2027-2031',
  party: PartyRef(id: 1, name: 'Unidad Nacional de la Esperanza', acronym: 'UNE', colorHex: '#00539B'),
);

class _FakeCandidates extends CandidatesController {
  @override
  Future<CandidatesPage> build() async => const CandidatesPage(items: [_candidate], total: 1);
}

class _FakeReviews extends MyReviewsController {
  @override
  Future<List<MyReview>> build() async => const [];
}

Future<void> _pumpDetail(WidgetTester tester, {required CandidateDetail detail}) async {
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
        electoralStateProvider.overrideWith((ref) => const ElectoralState()),
        candidateDetailProvider('candidatura-distrital').overrideWith((ref) => detail),
      ],
      child: const DemocraciaApp(),
    ),
  );
  await tester.pumpAndSettle();

  await tester.tap(find.text('Candidatura Distrital'));
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('la ficha muestra la fuente oficial y su botón cuando hay source_url', (tester) async {
    await _pumpDetail(
      tester,
      detail: CandidateDetail(
        candidate: _candidate,
        biography: 'Biografía importada desde datos abiertos.',
        sourceUrl: 'https://gobernantes.info/gt/perfil/1',
        sourceName: 'Gobernantes.info',
        isPublished: true,
        consentGiven: true,
        lastVerifiedAt: DateTime(2026, 11, 30),
      ),
    );

    expect(find.text('Fuente del dato'), findsOneWidget);
    expect(find.text('Gobernantes.info'), findsOneWidget);
    expect(find.widgetWithText(OutlinedButton, 'Ver fuente oficial'), findsOneWidget);
    expect(find.textContaining('Verificado el'), findsOneWidget);
  });

  testWidgets('sin source_url no aparece el botón de fuente oficial', (tester) async {
    await _pumpDetail(
      tester,
      detail: const CandidateDetail(
        candidate: _candidate,
        biography: 'Perfil sin fuente declarada.',
      ),
    );

    expect(find.text('Fuente del dato'), findsNothing);
    expect(find.text('Ver fuente oficial'), findsNothing);
  });
}
