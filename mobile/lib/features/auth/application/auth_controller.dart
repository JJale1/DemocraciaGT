import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../../core/network/api_exception.dart';
import '../../../core/providers/core_providers.dart';
import '../../reviews/application/my_reviews_controller.dart';
import '../domain/auth_session.dart';
import '../domain/auth_user.dart';

/// Estado global de sesión. `null` = sin autenticar.
final authControllerProvider = AsyncNotifierProvider<AuthController, AuthUser?>(AuthController.new);

class AuthController extends AsyncNotifier<AuthUser?> {
  @override
  Future<AuthUser?> build() async {
    final session = ref.watch(authRepositoryProvider).storedSession;
    if (session == null) return null;

    // Offline-first: se entra con la sesión guardada y se revalida en segundo plano.
    try {
      final AuthUser user = await ref.read(authRepositoryProvider).me();
      await ref.read(tokenStoreProvider).saveUser(user.toJson());
      return user;
    } on ApiException catch (error) {
      if (error.isNetworkError) return session.user;
      // Token inválido o revocado: se descarta la sesión local.
      await ref.read(authRepositoryProvider).logout();
      return null;
    }
  }

  Future<void> login({required String email, required String password}) async {
    state = const AsyncValue.loading();
    state = await AsyncValue.guard(() async {
      final AuthSession session = await ref.read(authRepositoryProvider).login(email: email, password: password);
      return session.user;
    });
    _afterAuthChange();
  }

  Future<void> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
  }) async {
    state = const AsyncValue.loading();
    state = await AsyncValue.guard(() async {
      final AuthSession session = await ref.read(authRepositoryProvider).register(
        name: name,
        email: email,
        password: password,
        passwordConfirmation: passwordConfirmation,
      );
      return session.user;
    });
    _afterAuthChange();
  }

  Future<void> logout() async {
    await ref.read(authRepositoryProvider).logout();
    state = const AsyncValue.data(null);
    ref.invalidate(myReviewsControllerProvider);
  }

  /// Cierre de sesión forzado por la capa de red (401): no llama a la API.
  Future<void> forceLogout() async {
    if (state.value == null) return;
    await ref.read(tokenStoreProvider).clear();
    state = const AsyncValue.data(null);
    ref.invalidate(myReviewsControllerProvider);
  }

  /// Tras autenticarse hay que recargar lo que depende del token (p. ej. "mis reseñas").
  void _afterAuthChange() {
    ref.invalidate(myReviewsControllerProvider);
  }
}
