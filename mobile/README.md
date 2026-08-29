# NPShop — App (Flutter, Android & iOS)

Base comunitaria do app mobile do NPShop, mantida no export publico saneado de
29 de agosto de 2026.

Este diretório contém **o código do app** (`lib/`, `pubspec.yaml`). As pastas
nativas `android/` e `ios/` são geradas pelo Flutter (não versionadas por padrão).

## 1. Pré-requisitos
- Flutter SDK **3.22+** (stable). Verifique com `flutter --version`.
- Android Studio / Xcode para emuladores/dispositivos.

## 2. Gerar as plataformas (android/ ios/)
Dentro de `mobile/`:

```bash
flutter create . --platforms=android,ios --org org.npshop --project-name npshop
# O comando acima pode sobrescrever pubspec.yaml e lib/main.dart com templates.
# Restaure os arquivos do repositório (eles são a fonte da verdade):
git checkout -- pubspec.yaml lib/main.dart
flutter pub get
```

> Alternativa sem git: faça backup de `pubspec.yaml` e `lib/` antes de rodar
> `flutter create` e restaure depois.

## 3. Rodar
```bash
# Emulador Android apontando para o backend local (php artisan serve):
flutter run --dart-define=NPSHOP_API_BASE=http://10.0.2.2:8000/api

# Exemplo apontando para uma API publicada pela comunidade:
flutter run
```

A base da API é configurável por `--dart-define=NPSHOP_API_BASE=...`
(ver `lib/core/config.dart`). O fallback padrao foi trocado para
`https://community.example.invalid` para evitar chamadas acidentais a
infraestrutura antiga.

## 4. Arquitetura
```
lib/
  core/        config, tema (NPShop), api_client (Dio + token), storage (token seguro)
  models/      Game, AuthUser
  services/    AuthService (login Sanctum), CatalogService (jogos)
  state/       AuthController (provider: login/logout/bootstrap)
  screens/     splash, login, shell (nav), home, discover, library, profile, game_detail
  widgets/     GameCard, GameRail, SectionTitle
  router.dart  go_router + guarda de auth
  main.dart    bootstrap + MaterialApp.router
```

- **Auth**: `POST /api/auth/login` → `access_token` (Sanctum). Token guardado em
  `flutter_secure_storage` e injetado como `Authorization: Bearer` pelo Dio.
- **Estado**: `provider` (ChangeNotifier). **Rotas**: `go_router` com redirect
  automático para `/login` quando não autenticado.

## 5. Endpoints da API (v1, Sanctum) — **implementados e em uso**
Login: `POST /api/auth/login` → `{ ok, access_token }`. O token é enviado em
`Authorization: Bearer` por todas as chamadas v1 (interceptor do `ApiClient`).

| Método | Rota | Uso | Controller |
|---|---|---|---|
| GET | `/api/v1/user` | usuário logado (nome, avatar) | `Api\V1\MeController@user` |
| GET | `/api/v1/discover` | trilhas (em alta, novidades, recomendados, gêneros) | `CatalogController@discover` |
| GET | `/api/v1/games?q=&page=` | catálogo paginado/buscável | `CatalogController@games` |
| GET | `/api/v1/games/{titleId}` | detalhe (capa, screenshots, tamanho total, updates/DLCs) | `CatalogController@game` |
| GET | `/api/v1/library` | biblioteca do usuário | `MeController@library` |
| GET | `/api/v1/profile/{user}` | perfil (nível, conquistas, badges, atividade) | `MeController@profile` |
| GET | `/api/v1/feed?offset=` | feed de atividade social | `FeedController@index` |
| POST | `/api/v1/activity/{event}/react` | reação no feed (`{type}`) | `FeedController@react` |

Todas as superfícies do 2.0 web (hub, descoberta, perfil, biblioteca) estão
espelhadas. As telas **Home (feed)**, **Descobrir**, **Biblioteca**, **Perfil** e
**Detalhe** consomem dados reais via os serviços em `lib/services/`.

## 6. Marca / ícones
Adicione o logo em `assets/` e configure o ícone do app (sugestão:
pacote `flutter_launcher_icons`). Cor primária: `#E60012`.
