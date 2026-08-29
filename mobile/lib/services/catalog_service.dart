import '../core/api_client.dart';
import '../models/discover_rail.dart';
import '../models/game.dart';
import '../models/game_detail.dart';

/// Catálogo de jogos via API v1 (Sanctum).
class CatalogService {
  final _dio = ApiClient.instance.dio;

  /// Trilhas de descoberta (Em alta, Novidades, recomendados, por gênero).
  Future<List<DiscoverRail>> discover() async {
    try {
      final res = await _dio.get('/v1/discover');
      if (res.statusCode != 200 || res.data is! Map) return [];
      final rails = res.data['rails'];
      if (rails is! List) return [];
      return rails
          .whereType<Map>()
          .map((e) => DiscoverRail.fromJson(Map<String, dynamic>.from(e)))
          .where((r) => r.games.isNotEmpty)
          .toList();
    } catch (_) {
      return [];
    }
  }

  /// Catálogo paginado/buscável.
  Future<List<Game>> games({String? q, int page = 1}) async {
    try {
      final res = await _dio.get('/v1/games', queryParameters: {
        if (q != null && q.isNotEmpty) 'q': q,
        'page': page,
      });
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

  /// Detalhe do jogo (estilo eShop).
  Future<GameDetail?> detail(String titleId) async {
    try {
      final res = await _dio.get('/v1/games/$titleId');
      if (res.statusCode != 200 || res.data is! Map) return null;
      final game = res.data['game'];
      if (game is! Map) return null;
      return GameDetail.fromJson(Map<String, dynamic>.from(game));
    } catch (_) {
      return null;
    }
  }
}
