/// Error normalizado de la capa de red, con mensaje listo para mostrar en UI.
class ApiException implements Exception {
  ApiException(
    this.message, {
    this.statusCode,
    this.errors = const {},
    this.isNetworkError = false,
  });

  final String message;
  final int? statusCode;

  /// Errores de validación de Laravel: `{"campo": ["mensaje"]}`.
  final Map<String, List<String>> errors;

  /// true cuando no hubo respuesta (sin conexión, timeout, DNS).
  final bool isNetworkError;

  factory ApiException.network([String? message]) => ApiException(
        message ?? 'Sin conexión. Revisa tu red e inténtalo de nuevo.',
        isNetworkError: true,
      );

  String? firstErrorFor(String field) {
    final List<String>? messages = errors[field];
    return (messages == null || messages.isEmpty) ? null : messages.first;
  }

  @override
  String toString() => 'ApiException($statusCode): $message';
}
