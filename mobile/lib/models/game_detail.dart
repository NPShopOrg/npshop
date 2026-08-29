import 'game.dart';

/// Detalhe completo do jogo (estilo eShop): mídia, metadados e "o que você leva".
class GameDetail {
  final Game game;
  final String? description;
  final String? genre;
  final String? publisher;
  final String? developer;
  final String? releaseYear;
  final String? rating;
  final String? banner;
  final List<String> screenshots;
  final int totalSize;
  final int baseSize;
  final int updatesCount;
  final int updatesSize;
  final int dlcsCount;
  final int dlcsSize;
  final int sources;
  final String? requiredFirmware;
  final String? version;

  const GameDetail({
    required this.game,
    this.description,
    this.genre,
    this.publisher,
    this.developer,
    this.releaseYear,
    this.rating,
    this.banner,
    this.screenshots = const [],
    this.totalSize = 0,
    this.baseSize = 0,
    this.updatesCount = 0,
    this.updatesSize = 0,
    this.dlcsCount = 0,
    this.dlcsSize = 0,
    this.sources = 0,
    this.requiredFirmware,
    this.version,
  });

  static int _int(dynamic v) => v is num ? v.toInt() : int.tryParse('${v ?? ''}') ?? 0;
  static String? _str(dynamic v) {
    final s = v?.toString();
    return (s == null || s.isEmpty) ? null : s;
  }

  factory GameDetail.fromJson(Map<String, dynamic> j) {
    final shots = j['screenshots'];
    return GameDetail(
      game: Game.fromJson(j),
      description: _str(j['description']),
      genre: _str(j['genre']),
      publisher: _str(j['publisher']),
      developer: _str(j['developer']),
      releaseYear: _str(j['release_year']),
      rating: _str(j['rating']),
      banner: _str(j['banner']),
      screenshots: (shots is List ? shots : const [])
          .map((e) => e.toString())
          .where((e) => e.isNotEmpty)
          .toList(),
      totalSize: _int(j['total_size']),
      baseSize: _int(j['base_size']),
      updatesCount: _int(j['updates_count']),
      updatesSize: _int(j['updates_size']),
      dlcsCount: _int(j['dlcs_count']),
      dlcsSize: _int(j['dlcs_size']),
      sources: _int(j['sources']),
      requiredFirmware: _str(j['required_firmware']),
      version: _str(j['version']),
    );
  }
}
