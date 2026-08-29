@extends('layouts.admin')

@section('title', __('Governança / Acessos Admin'))
@section('breadcrumb', __('Governança / Acessos Admin'))

@section('content')
    @php
        $roleCatalog = collect($adminRoles)->values();
        $roleCatalogByName = $roleCatalog->keyBy('name');
        $effectiveAccessLabelsForRoles = function ($adminRoleNames) use ($roleCatalogByName) {
            return collect($adminRoleNames)
                ->flatMap(function ($roleName) use ($roleCatalogByName) {
                    $roleDefinition = $roleCatalogByName->get($roleName);
                    $capabilityGroups = collect((array) ($roleDefinition['capability_groups'] ?? []));

                    if ($capabilityGroups->isNotEmpty()) {
                        return $capabilityGroups
                            ->pluck('label')
                            ->filter()
                            ->values();
                    }

                    return collect((array) ($roleDefinition['permissions'] ?? []))
                        ->filter()
                        ->values();
                })
                ->sort()
                ->unique()
                ->values();
        };
    @endphp

    <style>
        .governance-shell {
            display: grid;
            gap: 1.5rem;
        }

        .governance-card {
            border: 0;
            border-radius: 24px;
            background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
            box-shadow: 0 20px 45px rgba(15, 23, 42, 0.08);
        }

        .governance-card .card-body {
            padding: 1.5rem;
        }

        .governance-search {
            display: grid;
            grid-template-columns: minmax(0, 1fr) auto;
            gap: .75rem;
        }

        .governance-table thead th {
            border-bottom: 0;
            color: #64748b;
            font-size: .78rem;
            letter-spacing: .04em;
            text-transform: uppercase;
        }

        .governance-table tbody td {
            padding-top: 1rem;
            padding-bottom: 1rem;
            vertical-align: top;
        }

        .governance-user-name {
            font-weight: 700;
            color: #0f172a;
        }

        .governance-user-meta {
            color: #64748b;
            font-size: .85rem;
        }

        .governance-badges {
            display: flex;
            flex-wrap: wrap;
            gap: .4rem;
        }

        .governance-badge {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            border-radius: 999px;
            padding: .3rem .65rem;
            font-size: .75rem;
            font-weight: 600;
            background: #e2e8f0;
            color: #0f172a;
        }

        .governance-badge.is-permission {
            background: #eef2ff;
            color: #312e81;
        }

        .governance-badge.is-domain {
            background: #dcfce7;
            color: #166534;
        }

        .governance-empty {
            color: #94a3b8;
            font-size: .85rem;
        }

        .governance-mobile-card {
            border: 1px solid #e2e8f0;
            border-radius: 18px;
            background: #fff;
            padding: 1rem;
        }

        .governance-mobile-row {
            display: grid;
            gap: .45rem;
            padding: .85rem 0;
            border-top: 1px solid #e2e8f0;
        }

        .governance-mobile-row:first-of-type {
            border-top: 0;
            padding-top: 0;
        }

        .governance-mobile-label {
            color: #64748b;
            font-size: .78rem;
            font-weight: 700;
            letter-spacing: .04em;
            text-transform: uppercase;
        }

        .governance-modal .modal-content {
            border: 0;
            border-radius: 24px;
            overflow: hidden;
            max-height: calc(100vh - 2rem);
        }

        .governance-modal .modal-header {
            background: linear-gradient(135deg, #0f172a 0%, #1d4ed8 100%);
            color: #fff;
            border-bottom: 0;
            padding: 1.25rem 1.5rem;
        }

        .governance-modal .btn-close {
            filter: invert(1);
        }

        .governance-modal .modal-body {
            max-height: calc(100vh - 220px);
            overflow-y: auto;
            overflow-x: hidden;
            -webkit-overflow-scrolling: touch;
        }

        .governance-modal .modal-footer {
            position: sticky;
            bottom: 0;
            background: #fff;
            z-index: 2;
        }

        .governance-role-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
            gap: 1rem;
        }

        .governance-role-card {
            position: relative;
            border: 1px solid #dbeafe;
            border-radius: 18px;
            background: #fff;
            padding: 1rem;
            transition: border-color .2s ease, box-shadow .2s ease, transform .2s ease;
        }

        .governance-role-card.is-active {
            border-color: #2563eb;
            box-shadow: 0 12px 28px rgba(37, 99, 235, 0.14);
            transform: translateY(-1px);
        }

        .governance-role-card .form-check-input {
            width: 1.15rem;
            height: 1.15rem;
        }

        .governance-role-title {
            font-weight: 700;
            color: #0f172a;
        }

        .governance-role-description {
            color: #64748b;
            font-size: .85rem;
            min-height: 2.6rem;
        }

        .governance-role-section-label {
            font-size: .74rem;
            letter-spacing: .04em;
            text-transform: uppercase;
            color: #64748b;
            font-weight: 700;
            margin-bottom: .45rem;
        }

        .governance-permission-list {
            display: grid;
            gap: .45rem;
        }

        .governance-capability-group {
            display: grid;
            gap: .5rem;
            margin-bottom: .9rem;
        }

        .governance-capability-group:last-child {
            margin-bottom: 0;
        }

        .governance-capability-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: .5rem;
        }

        .governance-capability-title {
            font-size: .82rem;
            font-weight: 700;
            color: #0f172a;
        }

        .governance-permission-item {
            display: flex;
            align-items: flex-start;
            gap: .5rem;
            border-radius: 12px;
            background: #f8fafc;
            padding: .55rem .7rem;
        }

        .governance-permission-item input {
            margin-top: .15rem;
        }

        @media (max-width: 767.98px) {
            .governance-search {
                grid-template-columns: 1fr;
            }

            .governance-card .card-body {
                padding: 1rem;
            }

            .governance-modal .modal-dialog {
                margin: .5rem;
            }

            .governance-modal .modal-content {
                max-height: calc(100vh - 1rem);
            }

            .governance-modal .modal-body {
                max-height: calc(100vh - 190px);
                padding: 1rem;
            }

            .governance-role-grid {
                grid-template-columns: 1fr;
            }

            .governance-role-description {
                min-height: 0;
            }
        }
    </style>

    <div class="governance-shell">
        @if(session('success'))
            <div class="alert alert-success mb-0">{{ session('success') }}</div>
        @endif

        @if(isset($errors) && $errors->any())
            <div class="alert alert-danger mb-0">
                <ul class="mb-0">
                    @foreach($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="card governance-card">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-4">
                    <div>
                        <h4 class="mb-1">{{ __('Acessos administrativos') }}</h4>
                        <p class="text-muted mb-0">{{ __('Edite roles `admin.*` por usuário e visualize, no mesmo modal, as permissões liberadas por cada perfil.') }}</p>
                    </div>
                    <div class="governance-badges">
                        <span class="governance-badge">{{ $usersWithAccess->total() + $usersWithoutAccess->total() }} {{ __('usuários') }}</span>
                        <span class="governance-badge">{{ $usersWithAccess->total() }} {{ __('com acesso') }}</span>
                        <span class="governance-badge">{{ $usersWithoutAccess->total() }} {{ __('sem acesso') }}</span>
                        <span class="governance-badge">{{ $roleCatalog->count() }} {{ __('roles admin') }}</span>
                    </div>
                </div>

                <form method="GET" action="{{ route('admin.governance.access') }}" class="governance-search">
                    <input type="text" name="q" class="form-control" value="{{ $query }}" placeholder="{{ __('Buscar por nome, e-mail ou username') }}">
                    <button type="submit" class="btn btn-primary">{{ __('Buscar') }}</button>
                </form>
            </div>
        </div>

        @php
            $sections = [
                [
                    'title' => 'Usuários com acesso administrativo',
                    'subtitle' => 'Estes já possuem alguma role `admin.*` e aparecem primeiro para edição.',
                    'users' => $usersWithAccess,
                    'empty' => 'Nenhum usuário com acesso administrativo encontrado.',
                ],
                [
                    'title' => 'Usuários sem acesso administrativo',
                    'subtitle' => 'Lista secundária para conceder acesso quando necessário.',
                    'users' => $usersWithoutAccess,
                    'empty' => 'Nenhum usuário sem acesso administrativo encontrado.',
                ],
            ];
        @endphp

        @foreach($sections as $section)
            <div class="card governance-card">
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-3 mb-3">
                        <div>
                            <h5 class="mb-1">{{ $section['title'] }}</h5>
                            <p class="text-muted mb-0">{{ $section['subtitle'] }}</p>
                        </div>
                        <span class="governance-badge">{{ $section['users']->total() }} usuários</span>
                    </div>
                </div>

                <div class="card-body p-0 pt-0">
                    <div class="table-responsive d-none d-lg-block">
                        <table class="table table-hover governance-table mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th>{{ __('Usuário') }}</th>
                                    <th>{{ __('Roles admin') }}</th>
                                    <th>{{ __('Permissões efetivas') }}</th>
                                    <th class="text-end">{{ __('Ação') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($section['users'] as $user)
                                    @php
                                        $adminRoleNames = $user->roles
                                            ->pluck('name')
                                            ->filter(fn ($name) => str_starts_with($name, 'admin.'))
                                            ->values();
                                        $effectiveAccessLabels = $effectiveAccessLabelsForRoles($adminRoleNames);
                                    @endphp
                                    <tr>
                                        <td>
                                            <div class="governance-user-name">{{ $user->name }}</div>
                                            <div class="governance-user-meta">{{ $user->email }}</div>
                                            <div class="governance-user-meta">{{ $user->username ?: 'sem username' }} · {{ $user->type_label }}</div>
                                        </td>
                                        <td>
                                            <div class="governance-badges">
                                                @forelse($adminRoleNames as $roleName)
                                                    <span class="governance-badge">{{ $roleName }}</span>
                                                @empty
                                                    <span class="governance-empty">{{ __('Sem role admin atribuída') }}</span>
                                                @endforelse
                                            </div>
                                        </td>
                                        <td>
                                            <div class="governance-badges">
                                                @forelse($effectiveAccessLabels as $accessLabel)
                                                    <span class="governance-badge is-permission">{{ $accessLabel }}</span>
                                                @empty
                                                    <span class="governance-empty">{{ __('Sem permissão admin efetiva') }}</span>
                                                @endforelse
                                            </div>
                                        </td>
                                        <td class="text-end">
                                            <a
                                                href="{{ route('admin.governance.access.edit', ['user' => $user->id]) }}"
                                                class="btn btn-outline-primary btn-sm"
                                            >
                                                {{ __('Editar acessos') }}
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-5">{{ $section['empty'] }}</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="d-lg-none p-3">
                        @forelse($section['users'] as $user)
                            @php
                                $adminRoleNames = $user->roles
                                    ->pluck('name')
                                    ->filter(fn ($name) => str_starts_with($name, 'admin.'))
                                    ->values();
                                $effectiveAccessLabels = $effectiveAccessLabelsForRoles($adminRoleNames);
                            @endphp
                            <div class="governance-mobile-card mb-3">
                                <div class="governance-mobile-row">
                                    <div class="governance-mobile-label">{{ __('Usuário') }}</div>
                                    <div class="governance-user-name">{{ $user->name }}</div>
                                    <div class="governance-user-meta">{{ $user->email }}</div>
                                    <div class="governance-user-meta">{{ $user->username ?: 'sem username' }} · {{ $user->type_label }}</div>
                                </div>

                                <div class="governance-mobile-row">
                                    <div class="governance-mobile-label">{{ __('Roles admin') }}</div>
                                    <div class="governance-badges">
                                        @forelse($adminRoleNames as $roleName)
                                            <span class="governance-badge">{{ $roleName }}</span>
                                        @empty
                                            <span class="governance-empty">{{ __('Sem role admin atribuída') }}</span>
                                        @endforelse
                                    </div>
                                </div>

                                <div class="governance-mobile-row">
                                    <div class="governance-mobile-label">{{ __('Permissões efetivas') }}</div>
                                    <div class="governance-badges">
                                        @forelse($effectiveAccessLabels as $accessLabel)
                                            <span class="governance-badge is-permission">{{ $accessLabel }}</span>
                                        @empty
                                            <span class="governance-empty">{{ __('Sem permissão admin efetiva') }}</span>
                                        @endforelse
                                    </div>
                                </div>

                                <div class="governance-mobile-row pb-0">
                                    <a
                                        href="{{ route('admin.governance.access.edit', ['user' => $user->id]) }}"
                                        class="btn btn-outline-primary btn-sm w-100"
                                    >
                                        {{ __('Editar acessos') }}
                                    </a>
                                </div>
                            </div>
                        @empty
                            <div class="text-center text-muted py-4">{{ $section['empty'] }}</div>
                        @endforelse
                    </div>
                </div>

                @if($section['users']->hasPages())
                    <div class="card-footer bg-white border-0">
                        {{ $section['users']->links() }}
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endsection
