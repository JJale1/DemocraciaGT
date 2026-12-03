import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';

import '../config/app_config.dart';
import 'api_exception.dart';

/// Cliente HTTP único de la app (Dio) con token Bearer de Sanctum.
class ApiClient {
  ApiClient({Dio? dio, this.tokenProvider, this.onUnauthenticated}) : _dio = dio ?? Dio() {
    _dio.options = BaseOptions(
      baseUrl: AppConfig.apiBaseUrl,
      connectTimeout: AppConfig.connectTimeout,
      receiveTimeout: AppConfig.receiveTimeout,
      headers: const {'Accept': 'application/json'},
      responseType: ResponseType.json,
      // Los 4xx se manejan como ApiException, no como fallo de transporte.
      validateStatus: (status) => status != null && status < 500,
    );

    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) {
          final String? token = tokenProvider?.call();
          if (token != null && token.isNotEmpty) {
            options.headers['Authorization'] = 'Bearer $token';
          }
          handler.next(options);
        },
        onError: (error, handler) {
          if (kDebugMode) {
            debugPrint('[API] ${error.requestOptions.method} ${error.requestOptions.path} → ${error.message}');
          }
          handler.next(error);
        },
      ),
    );
  }

  final Dio _dio;
  final String? Function()? tokenProvider;

  /// Se invoca cuando la API responde 401 (token expirado o revocado): permite
  /// cerrar la sesión local una sola vez y sin acoplar la red a la UI.
  final void Function()? onUnauthenticated;

  Dio get raw => _dio;

  Future<Map<String, dynamic>> get(String path, {Map<String, dynamic>? query}) =>
      _request('GET', path, query: query);

  Future<Map<String, dynamic>> post(String path, {Object? body}) =>
      _request('POST', path, body: body);

  Future<Map<String, dynamic>> _request(
    String method,
    String path, {
    Map<String, dynamic>? query,
    Object? body,
  }) async {
    try {
      final Response<dynamic> response = await _dio.request<dynamic>(
        path,
        data: body,
        queryParameters: query,
        options: Options(method: method),
      );
      return _normalize(response);
    } on DioException catch (error) {
      throw _mapDioError(error);
    }
  }

  Map<String, dynamic> _normalize(Response<dynamic> response) {
    final dynamic data = response.data;
    final Map<String, dynamic> payload =
        data is Map<String, dynamic> ? data : <String, dynamic>{'data': data};

    final int status = response.statusCode ?? 0;
    if (status == 401) {
      onUnauthenticated?.call();
      throw ApiException(
        'Tu sesión expiró. Vuelve a iniciar sesión.',
        statusCode: status,
      );
    }
    if (status >= 400) {
      throw ApiException(
        _messageFrom(payload) ?? 'La solicitud falló ($status).',
        statusCode: status,
        errors: _errorsFrom(payload),
      );
    }
    return payload;
  }

  ApiException _mapDioError(DioException error) {
    final Response<dynamic>? response = error.response;
    if (response == null) {
      return ApiException.network();
    }
    if (response.statusCode == 401) {
      onUnauthenticated?.call();
      return ApiException('Tu sesión expiró. Vuelve a iniciar sesión.', statusCode: 401);
    }
    final dynamic data = response.data;
    final Map<String, dynamic> payload =
        data is Map<String, dynamic> ? data : <String, dynamic>{};
    return ApiException(
      _messageFrom(payload) ?? 'La solicitud falló (${response.statusCode}).',
      statusCode: response.statusCode,
      errors: _errorsFrom(payload),
    );
  }

  String? _messageFrom(Map<String, dynamic> payload) {
    final dynamic message = payload['message'];
    return message is String && message.isNotEmpty ? message : null;
  }

  Map<String, List<String>> _errorsFrom(Map<String, dynamic> payload) {
    final dynamic errors = payload['errors'];
    if (errors is! Map) return const {};
    return errors.map((key, value) {
      final List<String> messages = value is List
          ? value.map((e) => e.toString()).toList(growable: false)
          : <String>[value.toString()];
      return MapEntry(key.toString(), messages);
    });
  }
}
