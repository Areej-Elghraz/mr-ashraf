// Native Flutter documentation sample. No HTTP is executed by constructing this client.
// dart:io HttpClient does not implement browser cookies/CORS. Flutter Web must use the SPA flow.
import 'dart:async';
import 'dart:convert';
import 'dart:io';

abstract class SecureTokenStore {
  // Implement as ONE encrypted pair value in platform Keychain/Keystore-backed storage.
  // No SharedPreferences, plain files, logs, analytics, URLs, screenshots or web localStorage.
  Future<Map<String, String>?> readPair();
  Future<void> writePair(Map<String, String> pair);
  Future<void> clearPair();
}

class ApiFailure implements Exception {
  final int status; // 0 = transport/unknown outcome, not an HTTP status.
  final Map<String, dynamic> body;
  ApiFailure(this.status, this.body);
  String? get code {
    final errors = body['errors'];
    final value = errors is Map ? errors['code'] : null;
    return value is String ? value : null;
  }
  int? get retrySeconds {
    final errors = body['errors'];
    final seconds = errors is Map ? errors['retry_after_seconds'] : null;
    return seconds is int && seconds >= 0 ? seconds : null;
  }
  @override
  String toString() => 'ApiFailure(status=$status, code=$code)'; // Never print response/token fields.
}

class BearerClient {
  final Uri base; // e.g. https://api.example.invalid/api/v1/
  final SecureTokenStore vault;
  final HttpClient http;
  Future<Map<String, String>>? _refreshFlight;
  bool _rotationUncertain = false;
  int _generation = 0;
  Future<void> _authQueue = Future<void>.value();

  BearerClient(this.base, this.vault, {HttpClient? transport})
      : http = transport ?? HttpClient();

  Future<T> _serialized<T>(Future<T> Function() action) {
    final completion = Completer<T>();
    _authQueue = _authQueue.then((_) async {
      try { completion.complete(await action()); }
      catch (error, stack) { completion.completeError(error, stack); }
    });
    return completion.future;
  }

  Future<Map<String, dynamic>> _send(String path, String method,
      {Map<String, dynamic>? body, String? credential}) async {
    if (path.startsWith('/') || Uri.parse(path).hasScheme || path.contains('..')) {
      throw ArgumentError('A relative API path is required');
    }
    try {
      final request = await http.openUrl(method, base.resolve(path));
      request.followRedirects = false; // Never forward an auth credential to another URL/host.
      request.headers.set(HttpHeaders.acceptHeader, 'application/json');
      if (credential != null) request.headers.set(HttpHeaders.authorizationHeader, 'Bearer $credential');
      if (body != null) {
        request.headers.contentType = ContentType.json;
        request.write(jsonEncode(body));
      }
      final response = await request.close();
      final text = await utf8.decoder.bind(response).join();
      Map<String, dynamic> result;
      try {
        final decoded = jsonDecode(text);
        result = decoded is Map<String, dynamic> ? decoded : <String, dynamic>{};
      } catch (_) { throw ApiFailure(response.statusCode, {}); }
      if (response.statusCode < 200 || response.statusCode >= 300) throw ApiFailure(response.statusCode, result);
      return result;
    } on ApiFailure { rethrow; }
    catch (_) { throw ApiFailure(0, {}); }
  }

  Future<Map<String, dynamic>> passwordLogin(String identifier, String password) =>
      _send('auth/login', 'POST', body: {'identifier': identifier, 'password': password});

  Future<Map<String, dynamic>> resend(String otpToken) =>
      _send('auth/login/resend', 'POST', body: {'otp_token': otpToken});

  Future<Map<String, dynamic>> completeLogin(String otpToken, String code) => _serialized(() async {
    final generation = _generation;
    final result = await _send('auth/login/verify', 'POST', body: {'otp_token': otpToken, 'code': code});
    if (generation != _generation) throw StateError('Discarded stale login result');
    await vault.writePair(_pair(result));
    _rotationUncertain = false;
    return result; // Caller keeps only user in UI and discards otpToken/code.
  });

  Map<String, String> _pair(Map<String, dynamic> result) {
    final data = result['data'];
    if (data is! Map || data['access_token'] is! String || data['remember_token'] is! String) {
      throw ApiFailure(0, {});
    }
    return {'access_token': data['access_token'], 'remember_token': data['remember_token']};
  }

  Future<Map<String, String>> _refresh() {
    if (_rotationUncertain) throw StateError('Rotation outcome unknown: explicit reauthentication required');
    return _refreshFlight ??= _serialized(_rotate).whenComplete(() { _refreshFlight = null; });
  }

  Future<Map<String, String>> _rotate() async {
    final generation = _generation;
    final old = await vault.readPair();
    if (old == null) throw ApiFailure(401, {});
    try {
      final result = await _send('auth/refresh', 'POST', credential: old['remember_token']);
      if (generation != _generation) throw StateError('Discarded stale rotation after logout');
      final pair = _pair(result);
      await vault.writePair(pair); // Atomic secure replacement; old access AND refresh are invalid now.
      return pair;
    } catch (error) {
      if (error is ApiFailure && error.status == 401) {
        await vault.clearPair();
      } else {
        _rotationUncertain = true; // Never resend a possibly consumed refresh token automatically.
      }
      rethrow;
    }
  }

  // This example automatically refreshes/replays only protected GET reads, once.
  // It never handles OTP verify, password reset, logout or mutation POSTs with this retry path.
  Future<Map<String, dynamic>> protectedGet(String path) async {
    final generation = _generation;
    final pair = await vault.readPair();
    if (pair == null) throw ApiFailure(401, {});
    try { return await _send(path, 'GET', credential: pair['access_token']); }
    on ApiFailure catch (error) {
      if (error.status != 401) rethrow;
      final current = await vault.readPair();
      final replacement = current != null && current['access_token'] != pair['access_token']
          ? current : await _refresh();
      if (generation != _generation) throw StateError('Discarded stale read after logout');
      // No recursion: a second 401 is returned to UI for reauthentication.
      return _send(path, 'GET', credential: replacement['access_token']);
    }
  }

  Future<Map<String, dynamic>> protectedPost(String path, Map<String, dynamic> body) => _serialized(() async {
    final pair = await vault.readPair();
    if (pair == null) throw ApiFailure(401, {});
    final result = await _send(path, 'POST', body: body, credential: pair['access_token']);
    final data = result['data'];
    if (path == 'auth/change-password' || (data is Map && data['reauthentication_required'] == true)) {
      await _clearLocalAuth();
    }
    return result; // 422/429 do not clear the pair; caller presents fields/countdowns.
  });

  // Public password-reset endpoints: no access/refresh credential is sent.
  Future<Map<String, dynamic>> publicPost(String path, Map<String, dynamic> body) => _send(path, 'POST', body: body);

  Future<void> logout() => _serialized(() async {
    final pair = await vault.readPair();
    if (pair == null) return;
    await _send('auth/logout', 'POST', credential: pair['access_token']);
    await _clearLocalAuth(); // Only a confirmed success claims server-side Bearer revocation.
  });

  Future<void> clearLocalAuth() => _serialized(_clearLocalAuth);

  Future<void> _clearLocalAuth() async {
    _generation++;
    _rotationUncertain = false;
    await vault.clearPair();
  }
}
