import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

import '../domain/auth_session.dart';

/// Persistencia del token de Sanctum y del usuario en el dispositivo.
class TokenStore {
  TokenStore(this._prefs);

  static const String _tokenKey = 'auth.token';
  static const String _userKey = 'auth.user';

  final SharedPreferences _prefs;

  String? get token => _prefs.getString(_tokenKey);

  AuthSession? get session {
    final String? token = _prefs.getString(_tokenKey);
    final String? user = _prefs.getString(_userKey);
    if (token == null || token.isEmpty || user == null) return null;
    try {
      final Map<String, dynamic> json = jsonDecode(user) as Map<String, dynamic>;
      return AuthSession.fromJson({'token': token, 'user': json});
    } on FormatException {
      return null;
    }
  }

  Future<void> save(AuthSession session) async {
    await _prefs.setString(_tokenKey, session.token);
    await _prefs.setString(_userKey, jsonEncode(session.user.toJson()));
  }

  Future<void> saveUser(Map<String, dynamic> user) async {
    await _prefs.setString(_userKey, jsonEncode(user));
  }

  Future<void> clear() async {
    await _prefs.remove(_tokenKey);
    await _prefs.remove(_userKey);
  }
}
