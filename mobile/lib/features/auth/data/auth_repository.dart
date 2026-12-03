import '../../../core/network/api_client.dart';
import '../../../core/network/api_exception.dart';
import '../domain/auth_session.dart';
import '../domain/auth_user.dart';
import 'token_store.dart';

/// Acceso a los endpoints `/auth/*` con persistencia local del token.
class AuthRepository {
  AuthRepository(this._api, this._tokenStore);

  final ApiClient _api;
  final TokenStore _tokenStore;

  AuthSession? get storedSession => _tokenStore.session;

  Future<AuthSession> login({
    required String email,
    required String password,
    String deviceName = 'DemocraciaGT mobile',
  }) async {
    final Map<String, dynamic> json = await _api.post(
      '/auth/login',
      body: {'email': email, 'password': password, 'device_name': deviceName},
    );
    final AuthSession session = AuthSession.fromJson(json);
    if (session.token.isEmpty) {
      throw ApiException('El servidor no devolvió un token válido.');
    }
    await _tokenStore.save(session);
    return session;
  }

  Future<AuthSession> register({
    required String name,
    required String email,
    required String password,
    required String passwordConfirmation,
    String deviceName = 'DemocraciaGT mobile',
  }) async {
    final Map<String, dynamic> json = await _api.post(
      '/auth/register',
      body: {
        'name': name,
        'email': email,
        'password': password,
        'password_confirmation': passwordConfirmation,
        'device_name': deviceName,
      },
    );
    final AuthSession session = AuthSession.fromJson(json);
    if (session.token.isEmpty) {
      throw ApiException('El servidor no devolvió un token válido.');
    }
    await _tokenStore.save(session);
    return session;
  }

  Future<AuthUser> me() async {
    final Map<String, dynamic> json = await _api.get('/auth/me');
    final Map<String, dynamic> data = (json['data'] as Map<String, dynamic>?) ?? json;
    final Map<String, dynamic> userJson = (data['user'] as Map<String, dynamic>?) ?? data;
    return AuthUser.fromJson(userJson);
  }

  Future<void> logout() async {
    try {
      await _api.post('/auth/logout');
    } on ApiException {
      // Aunque el servidor falle, el token local se elimina igualmente.
    } finally {
      await _tokenStore.clear();
    }
  }
}
