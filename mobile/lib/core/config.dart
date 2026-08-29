/// Configuração central do app NPShop.
class AppConfig {
  /// Base da API. Troque para o seu ambiente (ex.: http://10.0.2.2:8000 no
  /// emulador Android apontando para `php artisan serve`).
  static const String apiBaseUrl = String.fromEnvironment(
    'NPSHOP_API_BASE',
    defaultValue: 'https://community.example.invalid/api',
  );

  /// Base do site (para links/CDN de imagens quando necessário).
  static const String siteBaseUrl = String.fromEnvironment(
    'NPSHOP_SITE_BASE',
    defaultValue: 'https://community.example.invalid',
  );

  static const String appName = 'NPShop';
}
