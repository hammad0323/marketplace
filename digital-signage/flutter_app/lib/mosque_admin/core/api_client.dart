import 'dart:async';
import 'dart:convert';
import 'dart:io';
import 'package:http/http.dart' as http;

/// Thrown for any non-success API response. `statusCode` is the HTTP status;
/// `message`/`errors` come straight from the API's JSON envelope (spec §26).
class DisplayApiException implements Exception {
  final String message;
  final int statusCode;
  final List<dynamic> errors;

  DisplayApiException(this.message, this.statusCode, [this.errors = const []]);

  @override
  String toString() => message;

  bool get isAuthError => statusCode == 401;
}

/// Thrown when there is no usable network connection at all — the caller
/// (services) should fall back to LocalCache instead of surfacing this as a
/// hard error (spec §32 "fail gracefully instead of showing a blank screen").
class DisplayApiOfflineException implements Exception {
  final String message;
  DisplayApiOfflineException([this.message = 'No internet connection.']);
}

/// Thin REST client — every endpoint returns the same `{success,message,data,
/// errors}` envelope, so parsing lives in exactly one place.
class DisplayApiClient {
  final String baseUrl;
  String? _token;

  DisplayApiClient({required this.baseUrl});

  void setToken(String? token) {
    _token = token;
  }

  /// The signed-in session token (handed to the embedded web editor).
  String? get token => _token;

  Map<String, String> get _headers => {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        if (_token != null) 'Authorization': 'Bearer $_token',
      };

  Uri _uri(String path, [Map<String, dynamic>? query]) {
    final cleanPath = path.startsWith('/') ? path.substring(1) : path;
    final full = '$baseUrl/$cleanPath';
    final uri = Uri.parse(full);
    if (query == null || query.isEmpty) return uri;
    return uri.replace(queryParameters: {
      ...uri.queryParameters,
      ...query.map((k, v) => MapEntry(k, v.toString())),
    });
  }

  Future<Map<String, dynamic>> get(String path, {Map<String, dynamic>? query}) async {
    try {
      final resp = await http.get(_uri(path, query), headers: _headers).timeout(const Duration(seconds: 20));
      return _handle(resp);
    } on SocketException {
      throw DisplayApiOfflineException();
    } on TimeoutException {
      throw DisplayApiOfflineException('The server took too long to respond.');
    } on http.ClientException {
      throw DisplayApiOfflineException();
    }
  }

  Future<Map<String, dynamic>> post(String path, {Map<String, dynamic>? body}) async {
    try {
      final resp = await http
          .post(_uri(path), headers: _headers, body: jsonEncode(body ?? {}))
          .timeout(const Duration(seconds: 20));
      return _handle(resp);
    } on SocketException {
      throw DisplayApiOfflineException();
    } on TimeoutException {
      throw DisplayApiOfflineException('The server took too long to respond.');
    } on http.ClientException {
      throw DisplayApiOfflineException();
    }
  }

  /// multipart upload for upload_media.php. `file` is the local path.
  Future<Map<String, dynamic>> postMultipart(
    String path, {
    required String filePath,
    String fieldName = 'file',
    Map<String, String>? fields,
  }) async {
    try {
      final request = http.MultipartRequest('POST', _uri(path));
      request.headers.addAll({
        'Accept': 'application/json',
        if (_token != null) 'Authorization': 'Bearer $_token',
      });
      if (fields != null) request.fields.addAll(fields);
      request.files.add(await http.MultipartFile.fromPath(fieldName, filePath));

      final streamed = await request.send().timeout(const Duration(seconds: 60));
      final resp = await http.Response.fromStream(streamed);
      return _handle(resp);
    } on SocketException {
      throw DisplayApiOfflineException();
    }
  }

  Map<String, dynamic> _handle(http.Response resp) {
    Map<String, dynamic> body;
    try {
      body = jsonDecode(resp.body) as Map<String, dynamic>;
    } catch (_) {
      throw DisplayApiException('Unexpected server response (HTTP ${resp.statusCode}).', resp.statusCode);
    }

    final success = body['success'] == true;
    if (!success) {
      // `errors` is a list, but tolerate an object ({field: message}) too.
      final rawErrors = body['errors'];
      final errors = rawErrors is List
          ? rawErrors
          : rawErrors is Map
              ? rawErrors.entries.map((e) => {'field': e.key, 'message': e.value}).toList()
              : const <dynamic>[];
      throw DisplayApiException(
        body['message']?.toString() ?? 'Something went wrong.',
        resp.statusCode,
        errors,
      );
    }
    // An empty PHP array can arrive as [] instead of {}.
    final data = body['data'];
    return data is Map<String, dynamic> ? data : (data is Map ? Map<String, dynamic>.from(data) : <String, dynamic>{});
  }
}
