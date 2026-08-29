import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../models/game.dart';
import '../services/player_service.dart';
import '../widgets/game_card.dart';

class LibraryScreen extends StatefulWidget {
  const LibraryScreen({super.key});

  @override
  State<LibraryScreen> createState() => _LibraryScreenState();
}

class _LibraryScreenState extends State<LibraryScreen> {
  final _player = PlayerService();
  late Future<List<Game>> _future;

  @override
  void initState() {
    super.initState();
    _future = _player.library();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Text('Biblioteca'),
        actions: [
          IconButton(
            icon: const Icon(Icons.search),
            tooltip: 'Buscar',
            onPressed: () => context.push('/buscar'),
          ),
        ],
      ),
      body: RefreshIndicator(
        onRefresh: () async => setState(() => _future = _player.library()),
        child: FutureBuilder<List<Game>>(
          future: _future,
          builder: (context, snap) {
            if (snap.connectionState == ConnectionState.waiting) {
              return const Center(child: CircularProgressIndicator());
            }
            final games = snap.data ?? [];
            if (games.isEmpty) {
              return ListView(
                children: const [
                  SizedBox(height: 100),
                  Icon(Icons.grid_view, size: 48, color: Colors.grey),
                  SizedBox(height: 12),
                  Center(
                    child: Padding(
                      padding: EdgeInsets.symmetric(horizontal: 32),
                      child: Text(
                        'Sua biblioteca está vazia.\nJogos vinculados ao seu console aparecem aqui.',
                        textAlign: TextAlign.center,
                        style: TextStyle(color: Colors.grey),
                      ),
                    ),
                  ),
                ],
              );
            }
            return GridView.builder(
              padding: const EdgeInsets.all(16),
              gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
                maxCrossAxisExtent: 150,
                mainAxisSpacing: 16,
                crossAxisSpacing: 12,
                childAspectRatio: 0.66,
              ),
              itemCount: games.length,
              itemBuilder: (_, i) => GameCard(
                game: games[i],
                width: double.infinity,
                onTap: () => context.push('/jogo/${games[i].titleId}'),
              ),
            );
          },
        ),
      ),
    );
  }
}
