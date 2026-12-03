import 'auth_user.dart';

/// Token Sanctum + usuario, tal como los devuelve el backend.
class AuthSession {
  const AuthSession({required this.token, required this.user});

  final String token;
  final AuthUser user;

  factory AuthSession.fromJson(Map<String, dynamic> json) {
    final Map<String, dynamic> data = (json['data'] as Map<String, dynamic>?) ?? json;
    return AuthSession(
      token: (data['token'] as String?) ?? '',
      user: AuthUser.fromJson((data['user'] as Map<String, dynamic>?) ?? const {}),
    );
  }

  Map<String, dynamic> toJson() => {'token': token, 'user': user.toJson()};
}
