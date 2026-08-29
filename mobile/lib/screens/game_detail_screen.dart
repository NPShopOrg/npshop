import 'package:cached_network_image/cached_network_image.dart';
import 'package:flutter/material.dart';

import '../core/format.dart';
import '../core/theme.dart';
import '../models/game_detail.dart';
import '../services/catalog_service.dart';

/// Detalhe do jogo (estilo eShop): capa, screenshots, metadados e "o que você leva".
class GameDetailScreen extends StatefulWidget {
  final String titleId;
  const GameDetailScreen({super.key, required this.titleId});

  @override
  State<GameDetailScreen> createState() => _GameDetailScreenState();
}

class _GameDetailScreenState extends State<GameDetailScreen> {
  final _catalog = CatalogService();
  late Future<GameDetail?> _future;

  @override
  void initState() {
    super.initState();
    _future = _catalog.detail(widget.titleId);
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: FutureBuilder<GameDetail?>(
        future: _future,
        builder: (context, snap) {
          if (snap.connectionState == ConnectionState.waiting) {
            return const Center(child: CircularProgressIndicator());
          }
          final d = snap.data;
          if (d == null) {
            return _ErrorState(titleId: widget.titleId, onRetry: () {
              setState(() => _future = _catalog.detail(widget.titleId));
            });
          }
          return _DetailBody(detail: d);
        },
      ),
    );
  }
}

class _DetailBody extends StatelessWidget {
  final GameDetail detail;
  const _DetailBody({required this.detail});

  @override
  Widget build(BuildContext context) {
    final g = detail.game;
    final hero = detail.banner ?? g.imageUrl;
    return CustomScrollView(
      slivers: [
        SliverAppBar(
          expandedHeight: 220,
          pinned: true,
          flexibleSpace: FlexibleSpaceBar(
            background: hero != null && hero.isNotEmpty
                ? CachedNetworkImage(imageUrl: hero, fit: BoxFit.cover)
                : Container(color: Colors.black26),
          ),
        ),
        SliverToBoxAdapter(
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(g.title, style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
                const SizedBox(height: 6),
                Wrap(
                  spacing: 8,
                  runSpacing: 6,
                  children: [
                    if (detail.genre != null) _Chip(detail.genre!),
                    if (detail.publisher != null) _Chip(detail.publisher!),
                    if (detail.releaseYear != null) _Chip(detail.releaseYear!),
                    if (detail.rating != null) _Chip(detail.rating!),
                  ],
                ),
                if (detail.screenshots.isNotEmpty) ...[
                  const SizedBox(height: 18),
                  SizedBox(
                    height: 150,
                    child: ListView.separated(
                      scrollDirection: Axis.horizontal,
                      itemCount: detail.screenshots.length,
                      separatorBuilder: (_, __) => const SizedBox(width: 10),
                      itemBuilder: (_, i) => ClipRRect(
                        borderRadius: BorderRadius.circular(12),
                        child: CachedNetworkImage(
                          imageUrl: detail.screenshots[i],
                          width: 260,
                          fit: BoxFit.cover,
                          errorWidget: (_, __, ___) => Container(width: 260, color: Colors.black12),
                        ),
                      ),
                    ),
                  ),
                ],
                if (detail.description != null) ...[
                  const SizedBox(height: 18),
                  Text(detail.description!, style: const TextStyle(height: 1.4)),
                ],
                const SizedBox(height: 18),
                _WhatYouGet(detail: detail),
                const SizedBox(height: 22),
                FilledButton.icon(
                  onPressed: () {},
                  icon: const Icon(Icons.download),
                  label: Text('Baixar  ·  ${formatBytes(detail.totalSize)}'),
                ),
                const SizedBox(height: 24),
              ],
            ),
          ),
        ),
      ],
    );
  }
}

class _WhatYouGet extends StatelessWidget {
  final GameDetail detail;
  const _WhatYouGet({required this.detail});

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.all(16),
      decoration: BoxDecoration(
        color: Theme.of(context).cardColor,
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        children: [
          _row('Base', formatBytes(detail.baseSize)),
          if (detail.updatesCount > 0)
            _row('Atualizações (${detail.updatesCount})', formatBytes(detail.updatesSize)),
          if (detail.dlcsCount > 0)
            _row('DLCs (${detail.dlcsCount})', formatBytes(detail.dlcsSize)),
          if (detail.requiredFirmware != null) _row('Firmware', detail.requiredFirmware!),
          if (detail.version != null) _row('Versão', detail.version!),
          const Divider(height: 22),
          _row('Total', formatBytes(detail.totalSize), bold: true),
        ],
      ),
    );
  }

  Widget _row(String label, String value, {bool bold = false}) {
    return Padding(
      padding: const EdgeInsets.symmetric(vertical: 4),
      child: Row(
        mainAxisAlignment: MainAxisAlignment.spaceBetween,
        children: [
          Text(label, style: TextStyle(color: Colors.grey[600], fontWeight: bold ? FontWeight.w800 : null)),
          Text(value, style: TextStyle(fontWeight: bold ? FontWeight.w800 : FontWeight.w600)),
        ],
      ),
    );
  }
}

class _Chip extends StatelessWidget {
  final String text;
  const _Chip(this.text);

  @override
  Widget build(BuildContext context) {
    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 5),
      decoration: BoxDecoration(
        color: NpTheme.red.withValues(alpha: 0.12),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(text,
          style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700, color: NpTheme.red)),
    );
  }
}

class _ErrorState extends StatelessWidget {
  final String titleId;
  final VoidCallback onRetry;
  const _ErrorState({required this.titleId, required this.onRetry});

  @override
  Widget build(BuildContext context) {
    return SafeArea(
      child: Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const Icon(Icons.error_outline, size: 48, color: Colors.grey),
              const SizedBox(height: 12),
              Text('Não foi possível carregar $titleId.',
                  textAlign: TextAlign.center, style: const TextStyle(color: Colors.grey)),
              const SizedBox(height: 12),
              OutlinedButton(onPressed: onRetry, child: const Text('Tentar de novo')),
            ],
          ),
        ),
      ),
    );
  }
}
