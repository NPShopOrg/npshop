import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Armazenamento seguro do token de acesso (Sanctum).
class SecureStore {
  static const _storage = FlutterSecureStorage();
  static const _tokenKey = 'np_access_token';

  static Future<void> setToken(String token) =>
      _storage.write(key: _tokenKey, value: token);

  static Future<String?> getToken() => _storage.read(key: _tokenKey);

  static Future<void> clear() => _storage.delete(key: _tokenKey);
}
