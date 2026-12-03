import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../features/auth/application/auth_controller.dart';
import '../../features/auth/presentation/login_screen.dart';
import '../../features/auth/presentation/splash_screen.dart';
import '../../features/candidates/presentation/candidate_detail_screen.dart';
import '../../features/candidates/presentation/candidates_screen.dart';
import '../../features/candidates/presentation/home_screen.dart';
import '../../features/profile/presentation/profile_screen.dart';
import '../../features/reviews/presentation/reviews_screen.dart';
import '../../features/shell/presentation/app_shell.dart';

/// Notifica a go_router cuando cambia la sesión (login/logout/restauración).
class _AuthRefreshNotifier extends ChangeNotifier {
  _AuthRefreshNotifier(Ref ref) {
    ref.listen(authControllerProvider, (_, _) => notifyListeners());
  }
}

final routerProvider = Provider<GoRouter>((ref) {
  final _AuthRefreshNotifier refresh = _AuthRefreshNotifier(ref);
  ref.onDispose(refresh.dispose);

  return GoRouter(
    initialLocation: '/splash',
    refreshListenable: refresh,
    redirect: (context, state) {
      final AsyncValue<Object?> auth = ref.read(authControllerProvider);
      final bool checking = auth.isLoading;
      final bool loggedIn = auth.value != null;
      final String location = state.matchedLocation;
      final bool onLogin = location == '/login';

      // Mientras se restaura la sesión se muestra el splash (y así no se
      // construye ninguna pestaña que dependa del token).
      final bool onSplash = location == '/splash';
      if (checking) return onSplash ? null : '/splash';
      if (onSplash) return loggedIn ? '/inicio' : '/login';
      if (!loggedIn && !onLogin) return '/login';
      if (loggedIn && onLogin) return '/inicio';
      return null;
    },
    routes: [
      GoRoute(path: '/splash', builder: (context, state) => const SplashScreen()),
      GoRoute(path: '/login', builder: (context, state) => const LoginScreen()),
      StatefulShellRoute.indexedStack(
        builder: (context, state, navigationShell) => AppShell(navigationShell: navigationShell),
        branches: [
          StatefulShellBranch(
            routes: [GoRoute(path: '/inicio', builder: (context, state) => const HomeScreen())],
          ),
          StatefulShellBranch(
            routes: [GoRoute(path: '/candidatos', builder: (context, state) => const CandidatesScreen())],
          ),
          StatefulShellBranch(
            routes: [GoRoute(path: '/resenas', builder: (context, state) => const ReviewsScreen())],
          ),
          StatefulShellBranch(
            routes: [GoRoute(path: '/perfil', builder: (context, state) => const ProfileScreen())],
          ),
        ],
      ),
      // Ruta empujada sobre las pestañas (sin bottom nav, como en el diseño).
      GoRoute(
        path: '/candidato/:slug',
        builder: (context, state) => CandidateDetailScreen(slug: state.pathParameters['slug'] ?? ''),
      ),
    ],
  );
});
