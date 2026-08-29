import 'package:flutter/foundation.dart';

import '../core/storage.dart';
import '../models/auth_user.dart';
import '../services/auth_service.dart';

enum AuthStatus { unknown, authenticated, unauthenticated }

/// Estado global de autenticação (provider).
class AuthController extends ChangeNotifier {
  final AuthService _service = AuthService();

  AuthStatus status = AuthStatus.unknown;
  AuthUser? user;
  bool busy = false;

  Future<void> bootstrap() async {
    final token = await SecureStore.getToken();
    status = (token != null && token.isNotEmpty)
        ? AuthStatus.authenticated
        : AuthStatus.unauthenticated;
    notifyListeners();
    if (status == AuthStatus.authenticated) {
      user = await _service.me();
      notifyListeners();
    }
  }

  Future<String?> login(String email, String password) async {
    busy = true;
    notifyListeners();
    final r = await _service.login(email.trim(), password);
    busy = false;
    if (r.ok && r.token != null) {
      await SecureStore.setToken(r.token!);
      user = r.user ?? await _service.me();
      status = AuthStatus.authenticated;
      notifyListeners();
      return null;
    }
    notifyListeners();
    return r.error ?? 'falha';
  }

  Future<void> logout() async {
    await _service.logout();
    await SecureStore.clear();
    user = null;
    status = AuthStatus.unauthenticated;
    notifyListeners();
  }
}
