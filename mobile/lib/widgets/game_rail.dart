import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../models/game.dart';
import 'game_card.dart';

/// Trilha horizontal de jogos a partir de um Future (estilo hub Switch).
class GameRail extends StatelessWidget {
  final String title;
  final IconData? icon;
  final Future<List<Game>> future;

  const GameRail({super.key, required this.title, required this.future, this.icon});

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SectionTitle(title, icon: icon),
        SizedBox(
          height: 196,
          child: FutureBuilder<List<Game>>(
            future: future,
            builder: (context, snap) {
              if (snap.connectionState == ConnectionState.waiting) {
                return const Center(child: CircularProgressIndicator());
              }
              final games = snap.data ?? [];
              if (games.isEmpty) {
                return const Padding(
                  padding: EdgeInsets.symmetric(horizontal: 16),
                  child: Text('Nada por aqui ainda.', style: TextStyle(color: Colors.grey)),
                );
              }
              return ListView.separated(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: 16),
                itemCount: games.length,
                separatorBuilder: (_, __) => const SizedBox(width: 12),
                itemBuilder: (_, i) => GameCard(
                  game: games[i],
                  onTap: () => context.push('/jogo/${games[i].titleId}'),
                ),
              );
            },
          ),
        ),
      ],
    );
  }
}
