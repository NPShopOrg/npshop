import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../models/feed_item.dart';
import '../services/catalog_service.dart';
import '../services/feed_service.dart';
import '../state/auth_controller.dart';
import '../widgets/feed_tile.dart';
import '../widgets/game_card.dart';
import '../widgets/game_rail.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});

  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  final _catalog = CatalogService();
  final _feed = FeedService();
  late Future<List<FeedItem>> _feedFuture;

  @override
  void initState() {
    super.initState();
    _feedFuture = _feed.feed();
  }

  Future<void> _refresh() async {
    setState(() => _feedFuture = _feed.feed());
    await _feedFuture;
  }

  @override
  Widget build(BuildContext context) {
    final user = context.watch<AuthController>().user;
    return Scaffold(
      appBar: AppBar(title: const Text('NPShop')),
      body: RefreshIndicator(
        onRefresh: _refresh,
        child: CustomScrollView(
          slivers: [
            SliverToBoxAdapter(
              child: Padding(
                padding: const EdgeInsets.fromLTRB(16, 10, 16, 0),
                child: Text(
                  'Olá, ${user?.name ?? 'jogador'} 👋',
                  style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800),
                ),
              ),
            ),
            SliverToBoxAdapter(
              child: GameRail(
                title: 'Em alta',
                icon: Icons.local_fire_department,
                future: _catalog.games(page: 1),
              ),
            ),
            const SliverToBoxAdapter(child: SectionTitle('Atividade', icon: Icons.dynamic_feed)),
            FutureBuilder<List<FeedItem>>(
              future: _feedFuture,
              builder: (context, snap) {
                if (snap.connectionState == ConnectionState.waiting) {
                  return const SliverToBoxAdapter(
                    child: Padding(
                      padding: EdgeInsets.all(32),
                      child: Center(child: CircularProgressIndicator()),
                    ),
                  );
                }
                final items = snap.data ?? [];
                if (items.isEmpty) {
                  return const SliverToBoxAdapter(
                    child: Padding(
                      padding: EdgeInsets.fromLTRB(16, 8, 16, 0),
                      child: Text(
                        'Siga outros jogadores para ver a atividade deles aqui.',
                        style: TextStyle(color: Colors.grey),
                      ),
                    ),
                  );
                }
                return SliverList(
                  delegate: SliverChildBuilderDelegate(
                    (_, i) => FeedTile(item: items[i]),
                    childCount: items.length,
                  ),
                );
              },
            ),
            const SliverToBoxAdapter(child: SizedBox(height: 24)),
          ],
        ),
      ),
    );
  }
}
