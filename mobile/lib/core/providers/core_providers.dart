import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../features/auth/application/auth_controller.dart';
import '../../features/auth/data/auth_repository.dart';
import '../../features/auth/data/token_store.dart';
import '../../features/candidates/data/candidates_api.dart';
import '../../features/candidates/data/candidates_repository.dart';
import '../../features/candidates/data/electoral_repository.dart';
import '../../features/reviews/data/reviews_repository.dart';
import '../config/app_config.dart';
import '../network/api_client.dart';
import '../storage/local_cache.dart';

/// Se sobrescribe en `main()` con la instancia real resuelta al arrancar.
final sharedPreferencesProvider = Provider<SharedPreferences>(
  (ref) => throw UnimplementedError('sharedPreferencesProvider debe sobrescribirse en main()'),
);

final localCacheProvider = Provider<LocalCache>(
  (ref) => LocalCache(ref.watch(sharedPreferencesProvider)),
);

final tokenStoreProvider = Provider<TokenStore>(
  (ref) => TokenStore(ref.watch(sharedPreferencesProvider)),
);

/// Cliente Dio con el token de Sanctum inyectado en cada petición.
///
/// Si la API responde 401 (token expirado o revocado) se cierra la sesión local
/// de inmediato: el router redirige a /login y la caché sigue disponible.
final apiClientProvider = Provider<ApiClient>((ref) {
  final TokenStore store = ref.watch(tokenStoreProvider);
  return ApiClient(
    tokenProvider: () => store.token,
    onUnauthenticated: () => ref.read(authControllerProvider.notifier).forceLogout(),
  );
});

final authRepositoryProvider = Provider<AuthRepository>(
  (ref) => AuthRepository(ref.watch(apiClientProvider), ref.watch(tokenStoreProvider)),
);

final candidatesRepositoryProvider = Provider<CandidatesRepository>(
  (ref) => CandidatesRepository(
    CandidatesApi(ref.watch(apiClientProvider)),
    ref.watch(localCacheProvider),
    ttl: AppConfig.cacheTtl,
  ),
);

final reviewsRepositoryProvider = Provider<ReviewsRepository>(
  (ref) => ReviewsRepository(ref.watch(apiClientProvider)),
);

final electoralRepositoryProvider = Provider<ElectoralRepository>(
  (ref) => ElectoralRepository(
    ref.watch(apiClientProvider),
    ref.watch(localCacheProvider),
    ttl: AppConfig.cacheTtl,
  ),
);
