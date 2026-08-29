<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class AdminGovernance
{
    public static function domains(): array
    {
        return (array) config('admin-governance.domains', []);
    }

    public static function menuSections(): array
    {
        return (array) config('admin-governance.menu_sections', []);
    }

    public static function roleDefinitions(): Collection
    {
        $domainDefinitions = collect(self::domains());

        $roles = collect([
            [
                'name' => 'admin.super',
                'label' => 'Admin Super',
                'description' => 'Acesso completo a todos os domínios administrativos.',
                'permissions' => self::allPermissions(),
                'domains' => $domainDefinitions->keys()->values()->all(),
                'capability_groups' => $domainDefinitions->keys()
                    ->map(fn (string $domain) => self::capabilityGroupForDomain($domain))
                    ->filter(fn (?array $group) => !empty($group['items']))
                    ->values()
                    ->all(),
            ],
        ]);

        return $roles->concat(
            $domainDefinitions->map(function (array $domain, string $key) {
                $permissions = collect((array) ($domain['permissions'] ?? []))
                    ->filter()
                    ->values()
                    ->all();

                return [
                    'name' => 'admin.' . $key,
                    'label' => 'Admin ' . self::domainLabel($key),
                    'description' => (string) ($domain['description'] ?? ''),
                    'permissions' => $permissions,
                    'domains' => [$key],
                    'capability_groups' => array_values(array_filter([
                        self::capabilityGroupForDomain($key),
                    ])),
                ];
            })->values()
        )->values();
    }

    public static function roleDefinition(string $roleName): ?array
    {
        return self::roleDefinitions()
            ->first(fn (array $role) => $role['name'] === $roleName);
    }

    public static function routePermissions(): array
    {
        return (array) config('admin-governance.route_permissions', []);
    }

    public static function routeAccess(?string $routeName): ?array
    {
        if (!$routeName) {
            return null;
        }

        $access = self::routePermissions()[$routeName] ?? null;
        if (!$access) {
            return null;
        }

        if (!empty($access['permissions']) && is_array($access['permissions'])) {
            $permissions = collect($access['permissions'])
                ->map(fn ($permission) => trim((string) $permission))
                ->filter()
                ->values()
                ->all();

            if ($permissions === []) {
                return null;
            }

            return [
                'permissions' => $permissions,
                'domain' => (string) ($access['domain'] ?? ''),
                'ability' => (string) ($access['ability'] ?? 'view'),
                'domain_label' => self::domainLabel((string) ($access['domain'] ?? '')),
            ];
        }

        $domain = (string) ($access['domain'] ?? '');
        $ability = (string) ($access['ability'] ?? 'view');
        $permission = self::permissionFor($domain, $ability);

        if (!$permission) {
            return null;
        }

        return [
            'domain' => $domain,
            'ability' => $ability,
            'permission' => $permission,
            'domain_label' => self::domainLabel($domain),
        ];
    }

    public static function permissionFor(string $domain, string $ability): ?string
    {
        return Arr::get(self::domains(), "{$domain}.permissions.{$ability}");
    }

    public static function allPermissions(): array
    {
        return collect(self::domains())
            ->flatMap(function (array $domain) {
                return array_values((array) ($domain['permissions'] ?? []));
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public static function domainLabel(string $domain): string
    {
        return (string) Arr::get(self::domains(), "{$domain}.label", $domain);
    }

    public static function capabilityGroupForDomain(string $domain): ?array
    {
        $menuItems = collect(self::menuSections())
            ->filter(fn (array $section) => (string) ($section['domain'] ?? '') === $domain)
            ->flatMap(fn (array $section) => (array) ($section['items'] ?? []))
            ->map(fn (array $item) => [
                'label' => (string) ($item['label'] ?? ''),
                'kind' => 'area',
            ])
            ->filter(fn (array $item) => $item['label'] !== '')
            ->unique('label')
            ->values();

        $actionItems = collect(self::routePermissions())
            ->filter(function (array $access, string $routeName) use ($domain) {
                return (string) ($access['domain'] ?? '') === $domain
                    && !in_array((string) ($access['ability'] ?? 'view'), ['view', ''], true);
            })
            ->map(fn (array $access, string $routeName) => [
                'label' => self::routeLabel($routeName),
                'kind' => 'action',
            ])
            ->filter(fn (array $item) => $item['label'] !== '')
            ->reject(fn (array $item) => $menuItems->contains('label', $item['label']))
            ->unique('label')
            ->values();

        $items = $menuItems->concat($actionItems)->values()->all();
        if ($items === []) {
            return null;
        }

        return [
            'domain' => $domain,
            'label' => self::domainLabel($domain),
            'items' => $items,
        ];
    }

    public static function routeLabel(string $routeName): string
    {
        $menuLabel = collect(self::menuSections())
            ->flatMap(fn (array $section) => (array) ($section['items'] ?? []))
            ->first(fn (array $item) => (string) ($item['route'] ?? '') === $routeName);

        if (is_array($menuLabel) && !empty($menuLabel['label'])) {
            return (string) $menuLabel['label'];
        }

        $cleaned = str_replace('admin.', '', $routeName);
        $segments = collect(explode('.', $cleaned))
            ->filter()
            ->values();

        $translated = $segments->map(function (string $segment) {
            $segment = str_replace('-', ' ', $segment);

            return match ($segment) {
                'governance' => 'Governança',
                'access' => 'Acessos',
                'assign' => 'Atribuir',
                'settings' => 'Configurações',
                'mail' => 'E-mail',
                'maintenance' => 'Manutenção',
                'finance' => 'Financeiro',
                'donors' => 'Doadores',
                'report' => 'Relatório',
                'premium download quotas' => 'Cotas premium',
                'premium-download-quotas' => 'Cotas premium',
                'device errors' => 'Device Errors',
                'device-errors' => 'Device Errors',
                'device logs' => 'Device Logs',
                'device-logs' => 'Device Logs',
                'broken links' => 'Links quebrados',
                'broken-links' => 'Links quebrados',
                'push' => 'Push',
                'subscriptions' => 'Inscrições',
                'broadcast' => 'Disparo',
                'realtime' => 'Realtime',
                'request stats' => 'Request Stats',
                'request-stats' => 'Request Stats',
                'games' => 'Jogos',
                'catalog' => 'Catálogo',
                'operations' => 'Operações',
                'local' => 'Locais',
                'verify provider' => 'Validar provider',
                'verify-provider' => 'Validar provider',
                'integrity' => 'Integridade',
                'cache images' => 'Cache de imagens',
                'cache-images' => 'Cache de imagens',
                'sync forwarders' => 'Sincronizar forwarders',
                'sync-forwarders' => 'Sincronizar forwarders',
                'enrich forwarders' => 'Enriquecer forwarders',
                'enrich-forwarders' => 'Enriquecer forwarders',
                'enrich switch igdb' => 'Enriquecer Switch IGDB',
                'enrich-switch-igdb' => 'Enriquecer Switch IGDB',
                'infra' => 'Infra',
                'storage' => 'Storage',
                'run' => 'Executar',
                'verify pfs0' => 'Validar PFS0',
                'verify-pfs0' => 'Validar PFS0',
                'import b2' => 'Importar B2',
                'import-b2' => 'Importar B2',
                'import b2 only new' => 'Importar B2 Apenas Novos',
                'import-b2-only-new' => 'Importar B2 Apenas Novos',
                'torrents' => 'Torrents',
                'feed' => 'Feed',
                'upload' => 'Upload',
                'sync' => 'Sincronizar',
                'retry' => 'Reprocessar',
                'destroy' => 'Excluir',
                'users' => 'Usuários',
                'phantoms' => 'Fantasmas',
                'show' => 'Visualizar',
                'account' => 'Conta',
                'update' => 'Atualizar',
                'grants' => 'Concessões',
                'toggle status' => 'Alternar status',
                'toggle-status' => 'Alternar status',
                'consoles' => 'Consoles',
                'saves' => 'Saves',
                'folders' => 'Pastas',
                'shares' => 'Shares',
                'badges' => 'Badges',
                'attach' => 'Vincular',
                'detach' => 'Remover',
                'primary' => 'Principal',
                'offers' => 'Ofertas',
                'monitoring' => 'Monitoramento',
                'store' => 'Criar',
                'import defaults' => 'Importar padrões',
                'import-defaults' => 'Importar padrões',
                default => ucfirst($segment),
            };
        });

        return $translated->join(' / ');
    }

    public static function canAccessRoute(?User $user, ?string $routeName): bool
    {
        if (!$user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }
        
        if (str_starts_with($routeName ?? '', 'log-viewer.')) {
            return self::userPermissionNames($user)->contains('admin.support.view');
        }

        $access = self::routeAccess($routeName);
        if (!$access) {
            return false;
        }

        $permissionNames = self::userPermissionNames($user);

        if (!empty($access['permissions']) && is_array($access['permissions'])) {
            return $permissionNames->intersect($access['permissions'])->isNotEmpty();
        }

        return $permissionNames->contains((string) $access['permission']);
    }

    public static function canAccessDomain(?User $user, string $domain): bool
    {
        if (!$user) {
            return false;
        }

        if ($user->isSuperAdmin()) {
            return true;
        }

        $permissions = collect((array) Arr::get(self::domains(), "{$domain}.permissions"))
            ->values()
            ->filter();

        if ($permissions->isEmpty()) {
            return false;
        }

        return self::userPermissionNames($user)->intersect($permissions)->isNotEmpty();
    }

    public static function sectionsForUser(?User $user): Collection
    {
        return collect(self::menuSections())
            ->map(function (array $section) use ($user) {
                $items = collect((array) ($section['items'] ?? []))
                    ->filter(fn (array $item) => self::canAccessRoute($user, (string) ($item['route'] ?? null)))
                    ->values();

                if ($items->isEmpty()) {
                    return null;
                }

                $section['items'] = $items->all();

                return $section;
            })
            ->filter()
            ->values();
    }

    private static function userPermissionNames(User $user): Collection
    {
        static $cache = [];

        $cacheKey = (int) $user->id;
        if (!array_key_exists($cacheKey, $cache)) {
            $cache[$cacheKey] = $user->getAllPermissions()->pluck('name')->values();
        }

        return collect($cache[$cacheKey]);
    }
}
