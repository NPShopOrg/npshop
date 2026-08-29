import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';
import 'package:shimmer/shimmer.dart';

import '../core/theme.dart';
import '../models/game.dart';

class GameCard extends StatelessWidget {
  final Game game;
  final VoidCallback? onTap;
  final double width;

  const GameCard({super.key, required this.game, this.onTap, this.width = 130});

  @override
  Widget build(BuildContext context) {
    return GestureDetector(
      onTap: onTap,
      child: SizedBox(
        width: width,
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            ClipRRect(
              borderRadius: BorderRadius.circular(16),
              child: AspectRatio(
                aspectRatio: 1,
                child: (game.imageUrl == null || game.imageUrl!.isEmpty)
                    ? Container(color: Colors.black12, child: const Icon(Icons.videogame_asset, size: 32))
                    : CachedNetworkImage(
                        imageUrl: game.imageUrl!,
                        fit: BoxFit.cover,
                        placeholder: (_, __) => Shimmer.fromColors(
                          baseColor: Colors.black12,
                          highlightColor: Colors.black26,
                          child: Container(color: Colors.black12),
                        ),
                        errorWidget: (_, __, ___) =>
                            Container(color: Colors.black12, child: const Icon(Icons.broken_image)),
                      ),
              ),
            ),
            const SizedBox(height: 6),
            Text(
              game.title,
              maxLines: 2,
              overflow: TextOverflow.ellipsis,
              style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 12.5),
            ),
          ],
        ),
      ),
    );
  }
}

/// Cabeçalho de seção (rótulo do hub).
class SectionTitle extends StatelessWidget {
  final String text;
  final IconData? icon;
  const SectionTitle(this.text, {super.key, this.icon});

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.fromLTRB(16, 18, 16, 10),
      child: Row(
        children: [
          if (icon != null) ...[Icon(icon, size: 18, color: NpTheme.red), const SizedBox(width: 8)],
          Text(text, style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 16)),
        ],
      ),
    );
  }
}
