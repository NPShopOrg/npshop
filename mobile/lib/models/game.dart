/// Modelo leve de jogo do catálogo NPShop.
class Game {
  final String titleId;
  final String title;
  final String? console;
  final String? imageUrl;
  final int? fileSize;

  const Game({
    required this.titleId,
    required this.title,
    this.console,
    this.imageUrl,
    this.fileSize,
  });

  factory Game.fromJson(Map<String, dynamic> j) {
    return Game(
      titleId: (j['titleid'] ?? j['title_id'] ?? '').toString(),
      title: (j['title'] ?? j['name'] ?? j['filename'] ?? '—').toString(),
      console: j['console']?.toString(),
      imageUrl: (j['image_url'] ?? j['image'] ?? j['icon'] ?? j['cover_url'])?.toString(),
      fileSize: (j['file_size'] ?? j['fileSize']) is num
          ? ((j['file_size'] ?? j['fileSize']) as num).toInt()
          : null,
    );
  }
}
