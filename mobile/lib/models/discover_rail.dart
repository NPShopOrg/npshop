import 'game.dart';

/// Trilha de descoberta (Em alta, Novidades, por gênero…).
class DiscoverRail {
  final String key;
  final String title;
  final List<Game> games;

  const DiscoverRail({required this.key, required this.title, required this.games});

  factory DiscoverRail.fromJson(Map<String, dynamic> j) {
    final raw = j['games'];
    return DiscoverRail(
      key: (j['key'] ?? '').toString(),
      title: (j['title'] ?? '').toString(),
      games: (raw is List ? raw : const [])
          .whereType<Map>()
          .map((e) => Game.fromJson(Map<String, dynamic>.from(e)))
          .toList(),
    );
  }
}
