import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../core/theme.dart';
import '../models/player_profile.dart';
import '../services/player_service.dart';
import '../state/auth_controller.dart';

class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key});

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  final _player = PlayerService();
  Future<PlayerProfile?>? _future;
  int? _loadedFor;

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthController>();
    final user = auth.user;

    if (user != null && _loadedFor != user.id) {
      _loadedFor = user.id;
      _future = _player.profile(user.id);
    }

    return Scaffold(
      appBar: AppBar(title: const Text('Perfil')),
      body: FutureBuilder<PlayerProfile?>(
        future: _future,
        builder: (context, snap) {
          final profile = snap.data;
          return ListView(
            padding: const EdgeInsets.all(20),
            children: [
              _Header(
                name: profile?.name ?? user?.name ?? 'Jogador',
                email: user?.email,
                avatarUrl: profile?.avatarUrl ?? user?.avatarUrl,
                level: profile?.level ?? 0,
                rank: profile?.rank ?? '',
                xpPercent: profile?.xpPercent ?? 0,
              ),
              const SizedBox(height: 20),
              if (snap.connectionState == ConnectionState.waiting)
                const Padding(
                  padding: EdgeInsets.all(24),
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (profile != null) ...[
                _StatsGrid(profile: profile),
                if (profile.badges.isNotEmpty) ...[
                  const SizedBox(height: 24),
                  const _SectionLabel('Badges'),
                  const SizedBox(height: 10),
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: profile.badges.map((b) => _BadgeChip(badge: b)).toList(),
                  ),
                ],
                if (profile.recentAchievements.isNotEmpty) ...[
                  const SizedBox(height: 24),
                  const _SectionLabel('Conquistas recentes'),
                  const SizedBox(height: 6),
                  ...profile.recentAchievements.map((a) => _AchievementTile(a: a)),
                ],
              ],
              const SizedBox(height: 28),
              OutlinedButton.icon(
                onPressed: () => context.read<AuthController>().logout(),
                icon: const Icon(Icons.logout),
                label: const Text('Sair'),
                style: OutlinedButton.styleFrom(foregroundColor: NpTheme.red),
              ),
            ],
          );
        },
      ),
    );
  }
}

class _Header extends StatelessWidget {
  final String name;
  final String? email;
  final String? avatarUrl;
  final int level;
  final String rank;
  final int xpPercent;

  const _Header({
    required this.name,
    required this.email,
    required this.avatarUrl,
    required this.level,
    required this.rank,
    required this.xpPercent,
  });

  @override
  Widget build(BuildContext context) {
    final hasAvatar = avatarUrl != null && avatarUrl!.isNotEmpty;
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(22),
        gradient: const LinearGradient(
          colors: [NpTheme.red, Color(0xFF7A0A13), Color(0xFF0F172A)],
          begin: Alignment.topLeft,
          end: Alignment.bottomRight,
        ),
      ),
      child: Column(
        children: [
          Row(
            children: [
              CircleAvatar(
                radius: 36,
                backgroundColor: Colors.white24,
                backgroundImage: hasAvatar ? CachedNetworkImageProvider(avatarUrl!) : null,
                child: hasAvatar ? null : const Icon(Icons.person, color: Colors.white, size: 34),
              ),
              const SizedBox(width: 16),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(name,
                        style: const TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.w800)),
                    if (email != null)
                      Text(email!, style: const TextStyle(color: Colors.white70, fontSize: 13)),
                    if (level > 0) ...[
                      const SizedBox(height: 4),
                      Text('Nível $level · $rank',
                          style: const TextStyle(color: Colors.white, fontSize: 13, fontWeight: FontWeight.w700)),
                    ],
                  ],
                ),
              ),
            ],
          ),
          if (level > 0) ...[
            const SizedBox(height: 14),
            ClipRRect(
              borderRadius: BorderRadius.circular(8),
              child: LinearProgressIndicator(
                value: (xpPercent.clamp(0, 100)) / 100,
                minHeight: 8,
                backgroundColor: Colors.white24,
                valueColor: const AlwaysStoppedAnimation(Colors.white),
              ),
            ),
          ],
        ],
      ),
    );
  }
}

class _StatsGrid extends StatelessWidget {
  final PlayerProfile profile;
  const _StatsGrid({required this.profile});

  @override
  Widget build(BuildContext context) {
    final items = <(String, int, IconData)>[
      ('Jogos', profile.stat('library'), Icons.sports_esports),
      ('Saves', profile.stat('saves'), Icons.save),
      ('Conquistas', profile.stat('achievements'), Icons.emoji_events),
      ('Badges', profile.stat('badges'), Icons.workspace_premium),
      ('Seguidores', profile.stat('followers'), Icons.group),
      ('Posts', profile.stat('posts'), Icons.article),
    ];
    return GridView.count(
      crossAxisCount: 3,
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      mainAxisSpacing: 10,
      crossAxisSpacing: 10,
      childAspectRatio: 1.05,
      children: items
          .map((it) => Container(
                decoration: BoxDecoration(
                  color: Theme.of(context).cardColor,
                  borderRadius: BorderRadius.circular(16),
                ),
                child: Column(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Icon(it.$3, color: NpTheme.red, size: 22),
                    const SizedBox(height: 6),
                    Text('${it.$2}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
                    Text(it.$1, style: TextStyle(fontSize: 11.5, color: Colors.grey[600])),
                  ],
                ),
              ))
          .toList(),
    );
  }
}

class _BadgeChip extends StatelessWidget {
  final ProfileBadge badge;
  const _BadgeChip({required this.badge});

  @override
  Widget build(BuildContext context) {
    Color color = NpTheme.red;
    final raw = badge.color;
    if (raw != null && raw.startsWith('#') && (raw.length == 7)) {
      color = Color(int.parse('FF${raw.substring(1)}', radix: 16));
    }
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.14),
        borderRadius: BorderRadius.circular(20),
        border: Border.all(color: color.withValues(alpha: 0.4)),
      ),
      child: Text(badge.name,
          style: TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: color)),
    );
  }
}

class _AchievementTile extends StatelessWidget {
  final RecentAchievement a;
  const _AchievementTile({required this.a});

  Color _tierColor() {
    switch (a.tier) {
      case 'platinum':
        return const Color(0xFF7DD3FC);
      case 'gold':
        return const Color(0xFFEAB308);
      case 'silver':
        return const Color(0xFF94A3B8);
      default:
        return const Color(0xFFB45309);
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListTile(
      contentPadding: EdgeInsets.zero,
      leading: Icon(Icons.emoji_events, color: _tierColor()),
      title: Text(a.title, style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 14)),
      subtitle: a.game.isNotEmpty ? Text(a.game, style: const TextStyle(fontSize: 12)) : null,
    );
  }
}

class _SectionLabel extends StatelessWidget {
  final String text;
  const _SectionLabel(this.text);

  @override
  Widget build(BuildContext context) {
    return Text(text, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w800));
  }
}
