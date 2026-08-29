/// Perfil de jogador unificado (nível, conquistas, badges, atividade).
class PlayerProfile {
  final int id;
  final String name;
  final String? avatarUrl;
  final int level;
  final String rank;
  final int xpPercent;
  final Map<String, int> stats;
  final List<ProfileBadge> badges;
  final List<RecentAchievement> recentAchievements;

  const PlayerProfile({
    required this.id,
    required this.name,
    this.avatarUrl,
    this.level = 1,
    this.rank = 'Rookie',
    this.xpPercent = 0,
    this.stats = const {},
    this.badges = const [],
    this.recentAchievements = const [],
  });

  int stat(String key) => stats[key] ?? 0;

  static int _int(dynamic v) => v is num ? v.toInt() : int.tryParse('${v ?? ''}') ?? 0;

  factory PlayerProfile.fromJson(Map<String, dynamic> j) {
    final rawStats = j['stats'];
    final stats = <String, int>{};
    if (rawStats is Map) {
      rawStats.forEach((k, v) => stats[k.toString()] = _int(v));
    }
    final badges = (j['badges'] is List ? j['badges'] as List : const [])
        .whereType<Map>()
        .map((e) => ProfileBadge.fromJson(Map<String, dynamic>.from(e)))
        .toList();
    final achievements = (j['recent_achievements'] is List ? j['recent_achievements'] as List : const [])
        .whereType<Map>()
        .map((e) => RecentAchievement.fromJson(Map<String, dynamic>.from(e)))
        .toList();

    return PlayerProfile(
      id: _int(j['id']),
      name: (j['name'] ?? 'Jogador').toString(),
      avatarUrl: (j['avatar_url'])?.toString(),
      level: _int(j['level']),
      rank: (j['rank'] ?? 'Rookie').toString(),
      xpPercent: _int(j['xp_percent']),
      stats: stats,
      badges: badges,
      recentAchievements: achievements,
    );
  }
}

class ProfileBadge {
  final String name;
  final String? icon;
  final String? color;
  const ProfileBadge({required this.name, this.icon, this.color});

  factory ProfileBadge.fromJson(Map<String, dynamic> j) => ProfileBadge(
        name: (j['name'] ?? '').toString(),
        icon: j['icon']?.toString(),
        color: j['color']?.toString(),
      );
}

class RecentAchievement {
  final String title;
  final String tier;
  final String game;
  const RecentAchievement({required this.title, required this.tier, required this.game});

  factory RecentAchievement.fromJson(Map<String, dynamic> j) => RecentAchievement(
        title: (j['title'] ?? '').toString(),
        tier: (j['tier'] ?? 'bronze').toString(),
        game: (j['game'] ?? '').toString(),
      );
}
