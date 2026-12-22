import 'dart:convert';
import 'package:http/http.dart' as http;
import 'api_config.dart';
import 'session_manager.dart';

class ApiException implements Exception {
  final String message;
  final int statusCode;
  ApiException(this.message, [this.statusCode = 400]);

  @override
  String toString() => message;
}

class ApiClient {
  static bool _syncingPerms = false;

  static Map<String, String> _headers() {
    final h = <String, String>{
      'Accept': 'application/json',
      'Content-Type': 'application/json',
    };
    if (SessionManager.token != null && SessionManager.token!.isNotEmpty) {
      h['Authorization'] = 'Bearer ${SessionManager.token}';
    }
    return h;
  }

  static Uri _uri(String path, [Map<String, String>? query]) {
    final clean = path.startsWith('/') ? path : '/$path';
    return Uri.parse('${ApiConfig.baseUrl}$clean').replace(queryParameters: query);
  }

  static void _checkPermVersionHeader(http.BaseResponse res, String path) {
    if (path.contains('manager/me.php') || path.contains('auth/login.php')) return;
    final headerVal = res.headers['x-perm-version'];
    if (headerVal != null) {
      final serverVer = int.tryParse(headerVal);
      if (serverVer != null && serverVer != SessionManager.permVersion && !_syncingPerms) {
        _refreshPermissions();
      }
    }
  }

  static Future<void> _refreshPermissions() async {
    _syncingPerms = true;
    try {
      final data = await get('/manager/me.php');
      if (data is Map<String, dynamic>) {
        final prof = Map<String, dynamic>.from(data['profile'] ?? {});
        final perms = Map<String, dynamic>.from(data['effective_permissions'] ?? {});
        final ver = int.tryParse('${data['perm_version'] ?? 1}') ?? 1;
        await SessionManager.updatePermissions(
          profile: prof,
          effectivePermissions: perms,
          permVersion: ver,
        );
      }
    } catch (_) {
      // Silent background sync failure
    } finally {
      _syncingPerms = false;
    }
  }

  static dynamic _parseResponse(http.Response res, String path) {
    _checkPermVersionHeader(res, path);
    Map<String, dynamic> body;
    try {
      body = jsonDecode(res.body) as Map<String, dynamic>;
    } catch (_) {
      throw ApiException('Invalid server response (${res.statusCode})', res.statusCode);
    }

    final ok = body['success'] == true || body['status'] == true;
    if (res.statusCode >= 200 && res.statusCode < 300 && ok) {
      return body['data'];
    }
    throw ApiException('${body['message'] ?? 'Request failed'}', res.statusCode);
  }

  static Future<dynamic> get(String path, [Map<String, String>? query]) async {
    final res = await http.get(_uri(path, query), headers: _headers()).timeout(const Duration(seconds: 20));
    return _parseResponse(res, path);
  }

  static Future<dynamic> post(String path, [Map<String, dynamic>? body]) async {
    final res = await http
        .post(_uri(path), headers: _headers(), body: jsonEncode(body ?? {}))
        .timeout(const Duration(seconds: 20));
    return _parseResponse(res, path);
  }

  static Future<dynamic> postMultipart(
    String path, {
    required Map<String, String> fields,
    List<http.MultipartFile> files = const [],
  }) async {
    final req = http.MultipartRequest('POST', _uri(path));
    if (SessionManager.token != null && SessionManager.token!.isNotEmpty) {
      req.headers['Authorization'] = 'Bearer ${SessionManager.token}';
    }
    req.fields.addAll(fields);
    req.files.addAll(files);

    final streamed = await req.send().timeout(const Duration(seconds: 30));
    final res = await http.Response.fromStream(streamed);
    return _parseResponse(res, path);
  }
}
