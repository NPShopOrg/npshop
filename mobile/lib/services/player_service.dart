import '../core/api_client.dart';
import '../models/game.dart';
import '../models/player_profile.dart';

/// Biblioteca e perfil do jogador via API v1 (Sanctum).
class PlayerService {
  final _dio = ApiClient.instance.dio;

  /// Jogos vinculados ao usuário autenticado.
  Future<List<Game>> library() async {
    try {
      final res = await _dio.get('/v1/library');
      if (res.statusCode != 200 || res.data is! Map) return [];
      final items = res.data['data'];
      if (items is! List) return [];
      return items
          .whereType<Map>()
          .map((e) => Game.fromJson(Map<String, dynamic>.from(e)))
          .toList();
    } catch (_) {
      return [];
    }
  }

  /// Perfil público unificado (nível, conquistas, badges).
  Future<PlayerProfile?> profile(int userId) async {
    try {
      final res = await _dio.get('/v1/profile/$userId');
      if (res.statusCode != 200 || res.data is! Map) return null;
      final p = res.data['profile'];
      if (p is! Map) return null;
      return PlayerProfile.fromJson(Map<String, dynamic>.from(p));
    } catch (_) {
      return null;
    }
  }
}
