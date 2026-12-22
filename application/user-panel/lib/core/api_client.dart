import 'dart:convert';
import 'dart:io';
import 'dart:math';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';

import 'api_config.dart';

class ApiException implements Exception {
  final String message;
  final int statusCode;

  ApiException(this.message, [this.statusCode = 0]);

  @override
  String toString() => message;
}

class ApiResponse {
  final bool success;
  final String message;
  final dynamic data;
  final Map<String, dynamic>? meta;

  ApiResponse({
    required this.success,
    required this.message,
    this.data,
    this.meta,
  });
}

/// Lightweight HTTP client with Bearer auth, idempotency UUIDs, and 401 handling.
class ApiClient {
  static final ApiClient instance = ApiClient._();
  ApiClient._();

  static const String _tokenKey = 'dis_user_bearer_token';
  String? _cachedToken;
  void Function()? onUnauthorized;

  Future<String?> getToken() async {
    if (_cachedToken != null) return _cachedToken;
    final prefs = await SharedPreferences.getInstance();
    _cachedToken = prefs.getString(_tokenKey);
    return _cachedToken;
  }

  Future<void> setToken(String? token) async {
    _cachedToken = token;
    final prefs = await SharedPreferences.getInstance();
    if (token == null || token.isEmpty) {
      await prefs.remove(_tokenKey);
    } else {
      await prefs.setString(_tokenKey, token);
    }
  }

  String generateClientUuid() {
    final rng = Random.secure();
    final bytes = List<int>.generate(16, (_) => rng.nextInt(256));
    return bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();
  }

  Uri _buildUri(String endpoint, [Map<String, String>? query]) {
    final normalized = endpoint.startsWith('/') ? endpoint : '/$endpoint';
    final uri = Uri.parse('${ApiConfig.baseUrl}$normalized');
    if (query != null && query.isNotEmpty) {
      return uri.replace(queryParameters: query);
    }
    return uri;
  }

  Future<Map<String, String>> _headers({bool jsonBody = true, String? clientUuid}) async {
    final token = await getToken();
    final headers = <String, String>{
      'Accept': 'application/json',
    };
    if (jsonBody) {
      headers['Content-Type'] = 'application/json';
    }
    if (token != null && token.isNotEmpty) {
      headers['Authorization'] = 'Bearer $token';
    }
    if (clientUuid != null && clientUuid.isNotEmpty) {
      headers['X-Client-UUID'] = clientUuid;
    }
    return headers;
  }

  Future<ApiResponse> get(String endpoint, {Map<String, String>? query}) async {
    final res = await http
        .get(_buildUri(endpoint, query), headers: await _headers(jsonBody: false))
        .timeout(const Duration(seconds: 25));
    return _handleResponse(res);
  }

  Future<ApiResponse> post(
    String endpoint, {
    Map<String, dynamic>? body,
    String? clientUuid,
  }) async {
    final res = await http
        .post(
          _buildUri(endpoint),
          headers: await _headers(clientUuid: clientUuid),
          body: jsonEncode(body ?? {}),
        )
        .timeout(const Duration(seconds: 25));
    return _handleResponse(res);
  }

  Future<ApiResponse> put(String endpoint, {Map<String, dynamic>? body}) async {
    final res = await http
        .put(
          _buildUri(endpoint),
          headers: await _headers(),
          body: jsonEncode(body ?? {}),
        )
        .timeout(const Duration(seconds: 25));
    return _handleResponse(res);
  }

  Future<ApiResponse> delete(String endpoint, {Map<String, dynamic>? body}) async {
    final res = await http
        .delete(
          _buildUri(endpoint),
          headers: await _headers(),
          body: jsonEncode(body ?? {}),
        )
        .timeout(const Duration(seconds: 25));
    return _handleResponse(res);
  }

  Future<ApiResponse> postMultipart(
    String endpoint, {
    required Map<String, String> fields,
    Map<String, File>? files,
    String? clientUuid,
  }) async {
    final req = http.MultipartRequest('POST', _buildUri(endpoint));
    req.headers.addAll(await _headers(jsonBody: false, clientUuid: clientUuid));
    req.fields.addAll(fields);
    if (files != null) {
      for (final entry in files.entries) {
        req.files.add(await http.MultipartFile.fromPath(entry.key, entry.value.path));
      }
    }
    final streamed = await req.send().timeout(const Duration(seconds: 40));
    final res = await http.Response.fromStream(streamed);
    return _handleResponse(res);
  }

  ApiResponse _handleResponse(http.Response res) {
    Map<String, dynamic> decoded = {};
    try {
      final raw = jsonDecode(res.body);
      if (raw is Map<String, dynamic>) {
        decoded = raw;
      }
    } catch (_) {
      throw ApiException('Invalid server response (${res.statusCode}).', res.statusCode);
    }

    final success = decoded['success'] == true;
    final message = (decoded['message'] ?? 'Request failed').toString();

    if (res.statusCode == 401) {
      setToken(null);
      onUnauthorized?.call();
      throw ApiException(message, 401);
    }

    if (!success || res.statusCode >= 400) {
      throw ApiException(message, res.statusCode);
    }

    return ApiResponse(
      success: success,
      message: message,
      data: decoded['data'],
      meta: decoded['meta'] is Map<String, dynamic>
          ? decoded['meta'] as Map<String, dynamic>
          : null,
    );
  }
}
