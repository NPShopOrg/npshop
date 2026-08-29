import '../core/api_client.dart';
import '../models/auth_user.dart';

class AuthResult {
  final bool ok;
  final String? error;
  final String? token;
  final AuthUser? user;
  const AuthResult({required this.ok, this.error, this.token, this.user});
}

/// Auth via API (Sanctum). Login real em POST /api/auth/login.
class AuthService {
  final _dio = ApiClient.instance.dio;

  Future<AuthResult> login(String email, String password) async {
    try {
      final res = await _dio.post('/auth/login', data: {
        'email': email,
        'password': password,
      });
      final data = res.data is Map ? Map<String, dynamic>.from(res.data) : {};
      if (res.statusCode == 200 && data['ok'] == true && data['access_token'] != null) {
        return AuthResult(
          ok: true,
          token: data['access_token'].toString(),
          user: data['user'] is Map ? AuthUser.fromJson(Map<String, dynamic>.from(data['user'])) : null,
        );
      }
      return AuthResult(ok: false, error: (data['error'] ?? 'invalid_credentials').toString());
    } catch (_) {
      return const AuthResult(ok: false, error: 'network_error');
    }
  }

  /// Revoga o token atual no servidor (best-effort).
  Future<void> logout() async {
    try {
      await _dio.post('/v1/logout');
    } catch (_) {}
  }

  /// Carrega o usuário autenticado (GET /api/v1/user, Sanctum).
  Future<AuthUser?> me() async {
    try {
      final res = await _dio.get('/v1/user');
      if (res.statusCode == 200 && res.data is Map && res.data['user'] is Map) {
        return AuthUser.fromJson(Map<String, dynamic>.from(res.data['user']));
      }
    } catch (_) {}
    return null;
  }
}
