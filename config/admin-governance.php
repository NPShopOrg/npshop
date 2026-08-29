<?php

return [
    'domains' => [
        'governance' => [
            'label' => 'Governança',
            'description' => 'Controle administrativo, painéis executivos e configurações globais.',
            'permissions' => [
                'view' => 'admin.governance.view',
                'manage' => 'admin.governance.manage',
            ],
        ],
        'finance' => [
            'label' => 'Financeiro',
            'description' => 'Doações, metas, premium, custos e relatórios financeiros.',
            'permissions' => [
                'view' => 'admin.finance.view',
                'manage' => 'admin.finance.manage',
            ],
        ],
        'catalog' => [
            'label' => 'Catálogo',
            'description' => 'Jogos, metadados, forwarders e qualidade de catálogo.',
            'permissions' => [
                'view' => 'admin.catalog.view',
                'manage' => 'admin.catalog.manage',
            ],
        ],
        'infra' => [
            'label' => 'Infraestrutura',
            'description' => 'Storage, imports, torrents, releases e operações técnicas.',
            'permissions' => [
                'view' => 'admin.infra.view',
                'manage' => 'admin.infra.manage',
            ],
        ],
        'user_ops' => [
            'label' => 'Usuários',
            'description' => 'Usuários, consoles, saves, shares e badges.',
            'permissions' => [
                'view' => 'admin.user_ops.view',
                'manage' => 'admin.user_ops.manage',
            ],
        ],
        'support' => [
            'label' => 'Suporte',
            'description' => 'Tickets de suporte e notificações push.',
            'permissions' => [
                'view' => 'admin.support.view',
                'manage' => 'admin.support.manage',
            ],
        ],
    ],

    'menu_sections' => [
        [
            'domain' => 'governance',
            'title' => 'Governança',
            'items' => [
                ['label' => 'Painel Executivo', 'route' => 'admin.dashboard', 'icon' => 'bar-chart-2'],
                ['label' => 'Acessos Admin', 'route' => 'admin.governance.access', 'icon' => 'lock'],
                ['label' => 'Templates de E-mail', 'route' => 'admin.settings.mail', 'icon' => 'mail'],
                ['label' => 'Manutenção', 'route' => 'admin.maintenance.index', 'icon' => 'alert-circle'],
            ],
        ],
        [
            'domain' => 'finance',
            'title' => 'Financeiro',
            'items' => [
                ['label' => 'Financeiro Executivo', 'route' => 'admin.finance.dashboard', 'icon' => 'trending-up'],
                ['label' => 'Custos & Transparência', 'route' => 'admin.settings', 'icon' => 'dollar-sign'],
                ['label' => 'Doadores & Conversão', 'route' => 'admin.donors.report', 'icon' => 'pie-chart'],
                ['label' => 'Premium & Cotas', 'route' => 'admin.premium-download-quotas', 'icon' => 'award'],
            ],
        ],
        [
            'domain' => 'catalog',
            'title' => 'Catálogo',
            'items' => [
                ['label' => 'Jogos', 'route' => 'admin.games.manage', 'icon' => 'grid'],
                ['label' => 'Operações de Catálogo', 'route' => 'admin.catalog.operations', 'icon' => 'layers'],
                ['label' => 'Forwarders', 'route' => 'admin.catalog.forwarders.index', 'icon' => 'cpu'],
                ['label' => 'Arquivos Locais', 'route' => 'admin.games.local', 'icon' => 'hard-drive'],
                ['label' => 'Curadoria', 'route' => 'admin.catalog.curation', 'icon' => 'award'],
            ],
        ],
        [
            'domain' => 'infra',
            'title' => 'Infraestrutura',
            'items' => [
                ['label' => 'Storage & Imports', 'route' => 'admin.infra.storage', 'icon' => 'server'],
                ['label' => 'Torrents', 'route' => 'admin.torrents.index', 'icon' => 'download-cloud'],
                ['label' => 'Updates Homebrew', 'route' => 'admin.app-updates.index', 'icon' => 'refresh-cw'],
                ['label' => 'Mod Packs', 'route' => 'admin.mod-packs.index', 'icon' => 'package'],
                ['label' => 'Forwarder RetroArch', 'route' => 'admin.infra.retroarch-forwarder.index', 'icon' => 'cpu'],
            ],
        ],
        [
            'domain' => 'user_ops',
            'title' => 'Usuários',
            'items' => [
                ['label' => 'Usuários', 'route' => 'admin.users.index', 'icon' => 'users'],
                ['label' => 'Usuários Fantasma', 'route' => 'admin.users.phantoms', 'icon' => 'user-x'],
            ],
        ],
        [
            'domain' => 'support',
            'title' => 'Suporte',
            'items' => [
                ['label' => 'Tickets de Suporte', 'route' => 'admin.support.tickets.index', 'icon' => 'life-buoy'],
                ['label' => 'Push Subscriptions', 'route' => 'admin.push.subscriptions.index', 'icon' => 'bell'],
            ],
        ],
    ],

    'route_permissions' => [
        // Governança
        'admin.dashboard' => ['domain' => 'governance', 'ability' => 'view'],
        'admin.governance.access' => ['domain' => 'governance', 'ability' => 'manage'],
        'admin.governance.access.assign' => ['domain' => 'governance', 'ability' => 'manage'],
        'admin.settings.mail' => ['domain' => 'governance', 'ability' => 'view'],
        'admin.settings.mail.update' => ['domain' => 'governance', 'ability' => 'manage'],
        'admin.settings.mail.send' => ['domain' => 'governance', 'ability' => 'manage'],
        'admin.maintenance.index' => ['domain' => 'governance', 'ability' => 'manage'],
        'admin.maintenance.run' => ['domain' => 'governance', 'ability' => 'manage'],

        // Financeiro
        'admin.finance.dashboard' => ['domain' => 'finance', 'ability' => 'view'],
        'admin.donors.report' => ['domain' => 'finance', 'ability' => 'view'],
        'admin.premium-download-quotas' => ['domain' => 'finance', 'ability' => 'view'],
        'admin.premium-download-quotas.rebalance' => ['domain' => 'finance', 'ability' => 'manage'],
        'admin.settings' => ['domain' => 'finance', 'ability' => 'view'],
        'admin.settings.update' => ['domain' => 'finance', 'ability' => 'manage'],
        'admin.settings.lock-month' => ['domain' => 'finance', 'ability' => 'manage'],

        // Catálogo
        'admin.games.manage' => ['domain' => 'catalog', 'ability' => 'view'],
        'admin.catalog.operations' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.forwarders.index' => ['domain' => 'catalog', 'ability' => 'view'],
        'admin.catalog.forwarders.create' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.forwarders.store' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.forwarders.edit' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.forwarders.update' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.forwarders.reapply' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.forwarders.destroy' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.games.local' => ['domain' => 'catalog', 'ability' => 'view'],
        'admin.games.verify-provider' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.curation' => ['domain' => 'catalog', 'ability' => 'view'],
        'admin.catalog.curation.dm' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.integrity.games.edit' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.integrity.games.metadata' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.integrity.games.assets.update' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.integrity.games.source-check' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.games.bulk' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.games.toggle-active' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.games.rechunk' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.games.cache-images' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.sync-forwarders' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.enrich-forwarders' => ['domain' => 'catalog', 'ability' => 'manage'],
        'admin.catalog.enrich-switch-igdb' => ['domain' => 'catalog', 'ability' => 'manage'],
        'game.purchase-links.store' => ['domain' => 'catalog', 'ability' => 'manage'],
        'game.purchase-links.destroy' => ['domain' => 'catalog', 'ability' => 'manage'],

        // Infraestrutura
        'admin.infra.storage' => ['domain' => 'infra', 'ability' => 'view'],
        'admin.infra.storage.queues.metrics' => ['domain' => 'infra', 'ability' => 'view'],
        'admin.infra.storage.b2.uploader.start' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.infra.storage.b2.uploader.sign-part' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.infra.storage.b2.uploader.complete' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.infra.storage.b2.uploader.abort' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.infra.retroarch-forwarder.index' => ['domain' => 'infra', 'ability' => 'view'],
        'admin.infra.retroarch-forwarder.suggest-metadata' => ['domain' => 'infra', 'ability' => 'view'],
        'admin.infra.retroarch-forwarder.core-upload' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.infra.retroarch-forwarder.build' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.import-b2' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.import-b2-only-new' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.app-updates.index' => ['domain' => 'infra', 'ability' => 'view'],
        'admin.app-updates.releases.store' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.app-updates.releases.update' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.app-updates.import-github' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.app-updates.beta-access.store' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.app-updates.beta-access.destroy' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.mod-packs.index' => ['domain' => 'infra', 'ability' => 'view'],
        'admin.mod-packs.store' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.mod-packs.toggle' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.mod-packs.destroy' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.torrents.index' => ['domain' => 'infra', 'ability' => 'view'],
        'admin.torrents.feed' => ['domain' => 'infra', 'ability' => 'view'],
        'admin.torrents.upload' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.torrents.sync' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.torrents.archive-completed' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.torrents.retry' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.torrents.archive' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.torrents.restore' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.torrents.destroy' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.torrents.bulk' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.torrents.files' => ['domain' => 'infra', 'ability' => 'view'],
        'admin.torrents.files.set' => ['domain' => 'infra', 'ability' => 'manage'],
        // Alias do index legado sob outra URL (aponta para TorrentController::index).
        'admin.torrents.ingest-legacy' => ['domain' => 'infra', 'ability' => 'view'],

        // Repositorio de torrents do CATALOGO (GameTorrentController). Ficaram fora
        // do mapa quando foram criadas e, como routeAccess() nega o que nao esta
        // mapeado, so super admin conseguia usar: o admin de infra abria
        // /admin/torrents e tomava 403 ao enviar, porque o form posta em
        // admin.catalog.torrents.store.
        'admin.catalog.torrents.index' => ['domain' => 'infra', 'ability' => 'view'],
        'admin.catalog.torrents.store' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.catalog.torrents.toggle' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.catalog.torrents.republish' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.catalog.torrents.health' => ['domain' => 'infra', 'ability' => 'manage'],
        'admin.catalog.torrents.destroy' => ['domain' => 'infra', 'ability' => 'manage'],

        // Usuários
        'admin.users.index' => ['domain' => 'user_ops', 'ability' => 'view'],
        'admin.users.phantoms' => ['domain' => 'user_ops', 'ability' => 'view'],
        'admin.users.show' => ['permissions' => ['admin.user_ops.view', 'admin.finance.view', 'admin.support.view']],
        'admin.users.account.update' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.account.destroy' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.grants.premium-global' => ['domain' => 'finance', 'ability' => 'manage'],
        'admin.users.toggle-status' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.consoles.update' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.consoles.destroy' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.games.update' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.games.destroy' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.saves.update' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.saves.destroy' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.folders.update' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.folders.destroy' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.shares.update' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.shares.destroy' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.badges.attach' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.badges.detach' => ['domain' => 'user_ops', 'ability' => 'manage'],
        'admin.users.badges.primary' => ['domain' => 'user_ops', 'ability' => 'manage'],

        // Suporte
        'admin.support.tickets.index' => ['domain' => 'support', 'ability' => 'view'],
        'admin.support.tickets.show' => ['domain' => 'support', 'ability' => 'view'],
        'admin.support.tickets.update' => ['domain' => 'support', 'ability' => 'manage'],
        'admin.support.tickets.reply' => ['domain' => 'support', 'ability' => 'manage'],
        'admin.push.broadcast' => ['domain' => 'support', 'ability' => 'manage'],
        'admin.push.subscriptions.index' => ['domain' => 'support', 'ability' => 'view'],
        'admin.push.subscriptions.remove' => ['domain' => 'support', 'ability' => 'manage'],
    ],
];
