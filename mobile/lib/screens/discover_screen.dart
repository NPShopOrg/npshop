import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../models/discover_rail.dart';
import '../services/catalog_service.dart';
import '../widgets/game_card.dart';

class DiscoverScreen extends StatefulWidget {
  const DiscoverScreen({super.key});

  @override
  State<DiscoverScreen> createState() => _DiscoverScreenState();
}

class _DiscoverScreenState extends State<DiscoverScreen> {
  final _catalog = CatalogService();
  late Future<List<DiscoverRail>> _future;

  @override
  void initState() {
    super.initState();
    _future = _catalog.discover();
  }

  IconData _iconFor(String key) {
    if (key == 'trending') return Icons.local_fire_department;
    if (key == 'new') return Icons.auto_awesome;
    if (key == 'recommended') return Icons.favorite;
    return Icons.sports_esports;
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Descobrir'),
        actions: [
          IconButton(
            icon: const Icon(Icons.search),
            tooltip: 'Buscar',
            onPressed: () => context.push('/buscar'),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () async => setState(() => _future = _catalog.discover()),
        child: FutureBuilder<List<DiscoverRail>>(
          future: _future,
          builder: (context, snap) {
            if (snap.connectionState == ConnectionState.waiting) {
              return const Center(child: CircularProgressIndicator());
            }
            final rails = snap.data ?? [];
            if (rails.isEmpty) {
              return ListView(
                children: const [
                  SizedBox(height: 120),
                  Center(child: Text('Nada para descobrir agora.', style: TextStyle(color: Colors.grey))),
                ],
              );
            }
            return ListView.builder(
              itemCount: rails.length + 1,
              itemBuilder: (context, i) {
                if (i == rails.length) return const SizedBox(height: 24);
                final rail = rails[i];
                return _RailView(rail: rail, icon: _iconFor(rail.key));
              },
            );
          },
        ),
      ),
    );
  }
}

class _RailView extends StatelessWidget {
  final DiscoverRail rail;
  final IconData icon;
  const _RailView({required this.rail, required this.icon});

  @override
  Widget build(BuildContext context) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        SectionTitle(rail.title, icon: icon),
        SizedBox(
          height: 196,
          child: ListView.separated(
            scrollDirection: Axis.horizontal,
            padding: const EdgeInsets.symmetric(horizontal: 16),
            itemCount: rail.games.length,
            separatorBuilder: (_, __) => const SizedBox(width: 12),
            itemBuilder: (_, i) => GameCard(
              game: rail.games[i],
              onTap: () => context.push('/jogo/${rail.games[i].titleId}'),
            ),
          ),
        ),
      ],
    );
  }
}
