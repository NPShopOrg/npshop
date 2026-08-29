import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../core/theme.dart';
import '../models/feed_item.dart';
import '../services/feed_service.dart';

/// Card de atividade do feed social, com toggle de reação (👍).
class FeedTile extends StatefulWidget {
  final FeedItem item;
  const FeedTile({super.key, required this.item});

  @override
  State<FeedTile> createState() => _FeedTileState();
}

class _FeedTileState extends State<FeedTile> {
  final _feed = FeedService();
  bool _busy = false;

  String _ago(DateTime? at) {
    if (at == null) return '';
    final d = DateTime.now().difference(at);
    if (d.inMinutes < 1) return 'agora';
    if (d.inMinutes < 60) return '${d.inMinutes} min';
    if (d.inHours < 24) return '${d.inHours} h';
    return '${d.inDays} d';
  }

  Future<void> _toggle() async {
    if (_busy) return;
    setState(() => _busy = true);
    final r = await _feed.react(widget.item.id, 'like');
    if (!mounted) return;
    setState(() {
      widget.item.reactionsCount = r.count;
      widget.item.viewerReaction = r.viewer;
      _busy = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    final item = widget.item;
    final liked = item.viewerReaction != null;
    return Card(
      margin: const EdgeInsets.fromLTRB(16, 0, 16, 12),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                Stack(
                  children: [
                    CircleAvatar(
                      radius: 18,
                      backgroundColor: Colors.black12,
                      backgroundImage: (item.actorAvatar != null && item.actorAvatar!.isNotEmpty)
                          ? CachedNetworkImageProvider(item.actorAvatar!)
                          : null,
                      child: (item.actorAvatar == null || item.actorAvatar!.isEmpty)
                          ? const Icon(Icons.person, size: 20)
                          : null,
                    ),
                    if (item.actorOnline)
                      Positioned(
                        right: 0,
                        bottom: 0,
                        child: Container(
                          width: 11,
                          height: 11,
                          decoration: BoxDecoration(
                            color: const Color(0xFF22C55E),
                            shape: BoxShape.circle,
                            border: Border.all(color: Theme.of(context).cardColor, width: 2),
                          ),
                        ),
                      ),
                  ],
                ),
                const SizedBox(width: 10),
                Expanded(
                  child: Text(item.actorName,
                      style: const TextStyle(fontWeight: FontWeight.w800, fontSize: 14)),
                ),
                Text(_ago(item.at), style: const TextStyle(color: Colors.grey, fontSize: 12)),
              ],
            ),
            const SizedBox(height: 8),
            Text(item.text, style: const TextStyle(fontSize: 14, height: 1.3)),
            if (item.game != null && item.game!.isNotEmpty) ...[
              const SizedBox(height: 6),
              Row(
                children: [
                  const Icon(Icons.sports_esports, size: 14, color: NpTheme.red),
                  const SizedBox(width: 5),
                  Expanded(
                    child: Text(item.game!,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: const TextStyle(fontSize: 12.5, fontWeight: FontWeight.w700, color: NpTheme.red)),
                  ),
                ],
              ),
            ],
            const SizedBox(height: 6),
            Align(
              alignment: Alignment.centerLeft,
              child: TextButton.icon(
                onPressed: _toggle,
                icon: Icon(liked ? Icons.thumb_up : Icons.thumb_up_outlined,
                    size: 18, color: liked ? NpTheme.red : Colors.grey),
                label: Text('${item.reactionsCount}',
                    style: TextStyle(color: liked ? NpTheme.red : Colors.grey, fontWeight: FontWeight.w700)),
                style: TextButton.styleFrom(
                  padding: const EdgeInsets.symmetric(horizontal: 8),
                  minimumSize: const Size(0, 36),
                  tapTargetSize: MaterialTapTargetSize.shrinkWrap,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
