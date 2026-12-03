/// Usuario autenticado (respuesta de `/auth/login`, `/auth/me`).
class AuthUser {
  const AuthUser({
    required this.id,
    required this.name,
    required this.email,
    this.role = 'citizen',
  });

  final int id;
  final String name;
  final String email;
  final String role;

  bool get isVerifiedCitizen => role == 'citizen' || role == 'moderator' || role == 'admin';

  String get firstName {
    final List<String> parts = name.trim().split(RegExp(r'\s+'));
    return parts.isEmpty ? name : parts.first;
  }

  String get initials {
    final List<String> parts = name.trim().split(RegExp(r'\s+')).where((p) => p.isNotEmpty).toList();
    if (parts.isEmpty) return '?';
    if (parts.length == 1) return parts.first.substring(0, 1).toUpperCase();
    return (parts.first.substring(0, 1) + parts.last.substring(0, 1)).toUpperCase();
  }

  factory AuthUser.fromJson(Map<String, dynamic> json) => AuthUser(
        id: _int(json['id']) ?? 0,
        name: (json['name'] as String?)?.trim().isNotEmpty ?? false ? json['name'] as String : 'Ciudadano',
        email: json['email'] as String? ?? '',
        role: json['role'] as String? ?? 'citizen',
      );

  Map<String, dynamic> toJson() => {'id': id, 'name': name, 'email': email, 'role': role};
}

int? _int(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}
