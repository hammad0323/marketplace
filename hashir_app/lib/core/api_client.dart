import 'dart:convert';
import 'dart:io';
import 'package:http/http.dart' as http;

class ApiException implements Exception {
  final String message;
  final int statusCode;
  final List<dynamic> errors;

  ApiException(this.message, this.statusCode, [this.errors = const []]);

  @override
  String toString() => message;

  bool get isAuthError => statusCode == 401;
}

class ApiOfflineException implements Exception {
  final String message;
  ApiOfflineException([this.message = 'No internet connection.']);
}

/// One page of a paginated endpoint (master prompt §35 pagination envelope).
class ApiPage<T> {
  final List<T> items;
  final int page;
  final int limit;
  final int total;
  final int totalPages;

  ApiPage({required this.items, required this.page, required this.limit, required this.total, required this.totalPages});

  bool get hasMore => page < totalPages;
}

/// Thin REST client — every thehashirapi endpoint returns the same
/// `{success,message,data[,pagination],errors}` envelope, so parsing lives
/// in exactly one place.
class ApiClient {
  final String baseUrl;
  String? _token;

  ApiClient({required this.baseUrl});

  void setToken(String? token) => _token = token;
  bool get isAuthenticated => _token != null;

  Map<String, String> get _headers => {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        if (_token != null) 'Authorization': 'Bearer $_token',
      };

  Uri _uri(String path, [Map<String, dynamic>? query]) {
    final cleanPath = path.startsWith('/') ? path.substring(1) : path;
    final uri = Uri.parse('$baseUrl/$cleanPath');
    if (query == null || query.isEmpty) return uri;
    final cleanedQuery = <String, String>{};
    query.forEach((k, v) {
      if (v != null) cleanedQuery[k] = v.toString();
    });
    return uri.replace(queryParameters: {...uri.queryParameters, ...cleanedQuery});
  }

  Future<Map<String, dynamic>> get(String path, {Map<String, dynamic>? query}) async {
    try {
      final resp = await http.get(_uri(path, query), headers: _headers).timeout(const Duration(seconds: 20));
      return _handle(resp);
    } on SocketException {
      throw ApiOfflineException();
    }
  }

  Future<Map<String, dynamic>> post(String path, {Map<String, dynamic>? body, Map<String, dynamic>? query}) async {
    try {
      final resp = await http.post(_uri(path, query), headers: _headers, body: jsonEncode(body ?? {})).timeout(const Duration(seconds: 20));
      return _handle(resp);
    } on SocketException {
      throw ApiOfflineException();
    }
  }

  Future<Map<String, dynamic>> put(String path, {Map<String, dynamic>? body, Map<String, dynamic>? query}) async {
    try {
      final resp = await http.put(_uri(path, query), headers: _headers, body: jsonEncode(body ?? {})).timeout(const Duration(seconds: 20));
      return _handle(resp);
    } on SocketException {
      throw ApiOfflineException();
    }
  }

  Future<Map<String, dynamic>> delete(String path, {Map<String, dynamic>? query}) async {
    try {
      final resp = await http.delete(_uri(path, query), headers: _headers).timeout(const Duration(seconds: 20));
      return _handle(resp);
    } on SocketException {
      throw ApiOfflineException();
    }
  }

  /// Fetches a page and maps each row through `fromJson` — the shared shape
  /// behind every list screen's infinite scroll (master prompt §38).
  Future<ApiPage<T>> getPage<T>(String path, T Function(Map<String, dynamic>) fromJson, {Map<String, dynamic>? query}) async {
    final envelope = await _getRaw(path, query);
    final data = (envelope['data'] as List? ?? []).map((r) => fromJson(Map<String, dynamic>.from(r))).toList();
    final pagination = envelope['pagination'] as Map<String, dynamic>?;
    return ApiPage<T>(
      items: data,
      page: pagination?['page'] ?? 1,
      limit: pagination?['limit'] ?? data.length,
      total: pagination?['total'] ?? data.length,
      totalPages: pagination?['total_pages'] ?? 1,
    );
  }

  Future<Map<String, dynamic>> _getRaw(String path, Map<String, dynamic>? query) async {
    try {
      final resp = await http.get(_uri(path, query), headers: _headers).timeout(const Duration(seconds: 20));
      return _handleEnvelope(resp);
    } on SocketException {
      throw ApiOfflineException();
    }
  }

  Map<String, dynamic> _handleEnvelope(http.Response resp) {
    Map<String, dynamic> body;
    try {
      body = jsonDecode(resp.body) as Map<String, dynamic>;
    } catch (_) {
      throw ApiException('Unexpected server response (HTTP ${resp.statusCode}).', resp.statusCode);
    }
    if (body['success'] != true) {
      throw ApiException((body['message'] as String?) ?? 'Something went wrong.', resp.statusCode, (body['errors'] as List<dynamic>?) ?? const []);
    }
    return body;
  }

  Map<String, dynamic> _handle(http.Response resp) {
    final body = _handleEnvelope(resp);
    final data = body['data'];
    // PHP's json_encode(['success'=>true,...,'data'=>[]]) serializes an
    // empty "no data to return" array as a JSON *array* (`[]`), not `{}` —
    // there's no way to express an empty associative array in PHP. Every
    // endpoint that returns hashir_json_success([], ...) hits this, so a
    // plain `data as Map?` cast would throw on every one of them.
    return data is Map ? Map<String, dynamic>.from(data) : {};
  }

  /// For endpoints whose `data` is a bare JSON array rather than an object
  /// (countries.php/states.php/cities.php, categories/grand.php, etc) —
  /// `get()` assumes an object and would throw trying to cast a List to a
  /// Map, so those callers use this instead.
  Future<List<T>> getList<T>(String path, T Function(Map<String, dynamic>) fromJson, {Map<String, dynamic>? query}) async {
    try {
      final resp = await http.get(_uri(path, query), headers: _headers).timeout(const Duration(seconds: 20));
      final body = _handleEnvelope(resp);
      return ((body['data'] as List?) ?? []).map((r) => fromJson(Map<String, dynamic>.from(r))).toList();
    } on SocketException {
      throw ApiOfflineException();
    }
  }
}
