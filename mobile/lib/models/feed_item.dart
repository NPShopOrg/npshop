/// Item do feed social (atividade de quem o usuário segue).
class FeedItem {
  final int id;
  final String type;
  final String text;
  final String actorName;
  final String? actorAvatar;
  final bool actorOnline;
  final String? game;
  final DateTime? at;
  int reactionsCount;
  String? viewerReaction;

  FeedItem({
    required this.id,
    required this.type,
    required this.text,
    required this.actorName,
    this.actorAvatar,
    this.actorOnline = false,
    this.game,
    this.at,
    this.reactionsCount = 0,
    this.viewerReaction,
  });

  static int _int(dynamic v) => v is num ? v.toInt() : int.tryParse('${v ?? ''}') ?? 0;

  factory FeedItem.fromJson(Map<String, dynamic> j) {
    final actor = j['actor'] is Map ? Map<String, dynamic>.from(j['actor']) : const {};
    return FeedItem(
      id: _int(j['id']),
      type: (j['type'] ?? 'post').toString(),
      text: (j['text'] ?? '').toString(),
      actorName: (actor['name'] ?? 'Jogador').toString(),
      actorAvatar: actor['avatar_url']?.toString(),
      actorOnline: actor['online'] == true,
      game: j['game']?.toString(),
      at: j['at'] != null ? DateTime.tryParse(j['at'].toString()) : null,
      reactionsCount: _int(j['reactions_count']),
      viewerReaction: j['viewer_reaction']?.toString(),
    );
  }
}
