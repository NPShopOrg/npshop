# NPShop

Exportacao publica saneada do backend Laravel do NPShop, preparada para colaboracao comunitaria em 29 de agosto de 2026.

## PT-BR

### Escopo

Este repositorio contem o backend Laravel principal, assets web, testes, integracoes de storage/OAuth e um app Flutter em `mobile/` preservado como parte da base comunitaria.

O export removeu:

- credenciais, `.env`, chaves, certificados e dumps operacionais privados
- rotas internas, telas exclusivas e dependencias obrigatorias da infraestrutura antiga
- artefatos locais, backups e seeds com dados pessoais

### Requisitos

- `PHP 8.1+`
- `Composer`
- `MySQL` ou `MariaDB`
- `Node.js 18+`
- opcional: `Redis` para filas/cache proximos do ambiente real

### Setup Local

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
npm install
npm run dev
php artisan serve
```

Se voce for trabalhar com filas, rode tambem:

```bash
php artisan queue:work
```

### Testes

```bash
php artisan test
```

Para checagens rapidas de sintaxe em arquivos alterados:

```bash
php -l app/Http/Controllers/GoogleDriveController.php
php -l app/Http/Controllers/GameController.php
```

### Configuracao

Nenhuma credencial real acompanha este repositorio. Preencha manualmente o `.env` para qualquer integracao que voce for habilitar.

Variaveis normalmente necessarias:

- `APP_URL`
- `DB_*`
- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, `GOOGLE_PICKER_API_KEY`
- `ONEDRIVE_CLIENT_ID`, `ONEDRIVE_CLIENT_SECRET`, `ONEDRIVE_REDIRECT_URI`
- `DISCORD_*`, `GITHUB_*` e outros OAuths que a comunidade decidir usar
- `HOMEBREW_GITHUB_REPO`, `HOMEBREW_CDN_BASE`
- `NSP_MANIFEST_CDN_BASE_URL`, `NSP_MANIFEST_KEYS_PATH`

Observacoes:

- o app Flutter em `mobile/` usa `--dart-define=NPSHOP_API_BASE=...`; veja `mobile/README.md`
- ferramentas de manifest/chunk que dependem de chaves locais agora exigem configuracao explicita; nenhuma chave acompanha o export

### Colaboracao

- mantenha segredos apenas em `.env`, cofres ou infraestrutura externa
- nao commite dumps de banco, tokens OAuth, certificados, `prod.keys`, configs de deploy ou backups reais
- prefira PRs pequenos, com migracoes isoladas e descricao objetiva do comportamento alterado
- documente mudancas de API usadas pelo app Switch e pelo app Flutter
- quando remover integracoes privadas, preserve interfaces publicas ou documente claramente o breaking change

### Estrutura Relevante

- `app/`, `routes/`, `config/`: backend Laravel
- `resources/`: views e assets fonte
- `tests/`: suites de teste
- `mobile/`: app Flutter companion
- `protocol/`: notas e material tecnico preservado

## EN

### Scope

This repository contains the main Laravel backend, web assets, tests, storage/OAuth integrations, and a Flutter app in `mobile/` preserved as part of the community codebase.

This public export removes:

- credentials, `.env`, keys, certificates, and private operational dumps
- internal routes, exclusive admin flows, and mandatory ties to the previous infrastructure
- local artifacts, backups, and seeded personal data

### Requirements

- `PHP 8.1+`
- `Composer`
- `MySQL` or `MariaDB`
- `Node.js 18+`
- optional: `Redis` for queue/cache behavior closer to production

### Local Setup

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
npm install
npm run dev
php artisan serve
```

If you need queue workers, also run:

```bash
php artisan queue:work
```

### Tests

```bash
php artisan test
```

Quick syntax checks for commonly touched files:

```bash
php -l app/Http/Controllers/GoogleDriveController.php
php -l app/Http/Controllers/GameController.php
```

### Configuration

No real credentials ship with this repository. Fill `.env` manually for every integration you want to enable.

Common variables:

- `APP_URL`
- `DB_*`
- `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI`, `GOOGLE_PICKER_API_KEY`
- `ONEDRIVE_CLIENT_ID`, `ONEDRIVE_CLIENT_SECRET`, `ONEDRIVE_REDIRECT_URI`
- `DISCORD_*`, `GITHUB_*`, and any other OAuth integrations the community decides to use
- `HOMEBREW_GITHUB_REPO`, `HOMEBREW_CDN_BASE`
- `NSP_MANIFEST_CDN_BASE_URL`, `NSP_MANIFEST_KEYS_PATH`

Notes:

- the Flutter companion app in `mobile/` uses `--dart-define=NPSHOP_API_BASE=...`; see `mobile/README.md`
- manifest/chunk tooling that depends on local keys now requires explicit configuration; no keys are bundled in this export

### Collaboration

- keep secrets in `.env`, secret managers, or external infrastructure only
- do not commit database dumps, OAuth tokens, certificates, `prod.keys`, deployment configs, or real backups
- prefer small PRs with isolated migrations and a direct description of behavior changes
- document API changes used by the Switch app and the Flutter app
- when removing private integrations, preserve public interfaces where possible or document the breaking change clearly

### Relevant Layout

- `app/`, `routes/`, `config/`: Laravel backend
- `resources/`: views and source assets
- `tests/`: test suites
- `mobile/`: companion Flutter app
- `protocol/`: preserved technical notes and materials
