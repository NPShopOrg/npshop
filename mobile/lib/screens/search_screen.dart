import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../models/game.dart';
import '../services/catalog_service.dart';
import '../widgets/game_card.dart';

/// Busca no catálogo (consome GET /v1/games?q=&page=), com debounce e
/// paginação por scroll infinito. Espelha a busca fulltext da web.
class SearchScreen extends StatefulWidget {
  const SearchScreen({super.key});

  @override
  State<SearchScreen> createState() => _SearchScreenState();
}

class _SearchScreenState extends State<SearchScreen> {
  static const _pageSize = 40;

  final _catalog = CatalogService();
  final _input = TextEditingController();
  final _scroll = ScrollController();

  Timer? _debounce;
  String _query = '';
  final List<Game> _games = [];
  int _page = 1;
  bool _loading = false;
  bool _hasMore = false;
  // Sequência para descartar respostas de buscas antigas (race de digitação).
  int _reqId = 0;

  @override
  void initState() {
    super.initState();
    _scroll.addListener(_onScroll);
    _runSearch(''); // catálogo inicial (mais recentes)
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _input.dispose();
    _scroll.removeListener(_onScroll);
    _scroll.dispose();
    super.dispose();
  }

  void _onQueryChanged(String value) {
    setState(() {}); // atualiza o botão de limpar (X) na hora
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 350), () => _runSearch(value.trim()));
  }

  void _onScroll() {
    if (!_hasMore || _loading) return;
    if (_scroll.position.pixels >= _scroll.position.maxScrollExtent - 400) {
      _loadMore();
    }
  }

  Future<void> _runSearch(String q) async {
    final reqId = ++_reqId;
    setState(() {
      _query = q;
      _loading = true;
      _page = 1;
      _games.clear();
      _hasMore = false;
    });
    final batch = await _catalog.games(q: q, page: 1);
    if (!mounted || reqId != _reqId) return;
    setState(() {
      _games.addAll(batch);
      _hasMore = batch.length == _pageSize;
      _loading = false;
    });
  }

  Future<void> _loadMore() async {
    final reqId = _reqId;
    setState(() => _loading = true);
    final next = _page + 1;
    final batch = await _catalog.games(q: _query, page: next);
    if (!mounted || reqId != _reqId) return;
    setState(() {
      _page = next;
      _games.addAll(batch);
      _hasMore = batch.length == _pageSize;
      _loading = false;
    });
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        titleSpacing: 0,
        title: TextField(
          controller: _input,
          autofocus: true,
          textInputAction: TextInputAction.search,
          onChanged: _onQueryChanged,
          onSubmitted: (v) => _runSearch(v.trim()),
          decoration: InputDecoration(
            hintText: 'Buscar jogos…',
            border: InputBorder.none,
            suffixIcon: _input.text.isEmpty
                ? null
                : IconButton(
                    icon: const Icon(Icons.close),
                    onPressed: () {
                      _input.clear();
                      _runSearch('');
                    },
                  ),
          ),
        ),
      ),
      body: _buildBody(),
    );
  }

  Widget _buildBody() {
    if (_loading && _games.isEmpty) {
      return const Center(child: CircularProgressIndicator());
    }
    if (_games.isEmpty) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(32),
          child: Text(
            _query.isEmpty
                ? 'Comece a digitar para buscar no catálogo.'
                : 'Nenhum jogo encontrado para "$_query".',
            textAlign: TextAlign.center,
            style: const TextStyle(color: Colors.grey),
          ),
        ),
      );
    }
    return GridView.builder(
      controller: _scroll,
      padding: const EdgeInsets.all(16),
      gridDelegate: const SliverGridDelegateWithMaxCrossAxisExtent(
        maxCrossAxisExtent: 150,
        mainAxisSpacing: 16,
        crossAxisSpacing: 12,
        childAspectRatio: 0.66,
      ),
      itemCount: _games.length + (_hasMore ? 1 : 0),
      itemBuilder: (_, i) {
        if (i >= _games.length) {
          return const Center(child: Padding(padding: EdgeInsets.all(8), child: CircularProgressIndicator()));
        }
        return GameCard(
          game: _games[i],
          width: double.infinity,
          onTap: () => context.push('/jogo/${_games[i].titleId}'),
        );
      },
    );
  }
}
