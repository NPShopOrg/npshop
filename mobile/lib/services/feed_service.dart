import '../core/api_client.dart';
import '../models/feed_item.dart';

/// Feed social via API v1 (Sanctum).
class FeedService {
  final _dio = ApiClient.instance.dio;

  Future<List<FeedItem>> feed({int offset = 0}) async {
    try {
      final res = await _dio.get('/v1/feed', queryParameters: {'offset': offset});
      if (res.statusCode != 200 || res.data is! Map) return [];
      final items = res.data['data'];
      if (items is! List) return [];
      return items
          .whereType<Map>()
          .map((e) => FeedItem.fromJson(Map<String, dynamic>.from(e)))
          .toList();
    } catch (_) {
      return [];
    }
  }

  /// Alterna a reação do usuário num evento. Retorna {count, viewer_reaction}.
  Future<({int count, String? viewer})> react(int eventId, String type) async {
    try {
      final res = await _dio.post('/v1/activity/$eventId/react', data: {'type': type});
      if (res.statusCode == 200 && res.data is Map) {
        final d = res.data as Map;
        return (
          count: d['count'] is num ? (d['count'] as num).toInt() : 0,
          viewer: d['viewer_reaction']?.toString(),
        );
      }
    } catch (_) {}
    return (count: 0, viewer: null);
  }
}
