@extends('layouts.admin')

@section('title', 'Editar Acessos Admin')
@section('breadcrumb', 'Governança / Acessos Admin / Editar')

@section('content')
    <style>
        .governance-edit-shell {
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
            .governance-card .card-body {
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

    <div class="governance-edit-shell">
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
                <a href="{{ route('admin.governance.access') }}" class="btn btn-light btn-sm mb-3">&larr; {{ __('Voltar') }}</a>

                <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                    <div>
                        <h4 class="mb-1">{{ __('Editar acessos administrativos') }}</h4>
                        <div class="governance-user-name">{{ $user->name }}</div>
                        <div class="governance-user-meta">{{ $user->email }}</div>
                        <div class="governance-user-meta">{{ $user->username ?: __('sem username') }} · {{ $user->type_label }}</div>
                    </div>
                </div>
            </div>
        </div>

        <form method="POST" action="{{ route('admin.governance.access.assign') }}">
            @csrf
            <input type="hidden" name="user_id" value="{{ $user->id }}">

            <div class="card governance-card">
                <div class="card-body">
                    <div class="alert alert-light border mb-4">
                        <div class="fw-semibold mb-1">{{ __('Como funciona') }}</div>
                        <div class="small text-muted mb-0">{{ __('As checkboxes definem exatamente quais roles `admin.*` o usuário terá. As permissões listadas abaixo de cada role são herdadas automaticamente e ficam disponíveis só para visualização.') }}</div>
                    </div>

                    <div class="governance-role-grid">
                        @foreach($roleCatalog as $role)
                            <label class="governance-role-card js-governance-role-card" data-role-name="{{ $role['name'] }}">
                                <div class="d-flex align-items-start gap-2 mb-3">
                                    <input
                                        class="form-check-input js-governance-role-input"
                                        type="checkbox"
                                        name="roles[]"
                                        value="{{ $role['name'] }}"
                                        data-role-name="{{ $role['name'] }}"
                                        id="role-{{ \Illuminate\Support\Str::slug($role['name']) }}"
                                        @checked($assignedRoleNames->contains($role['name']))
                                    >
                                    <div class="min-w-0">
                                        <div class="governance-role-title">{{ $role['label'] }}</div>
                                        <div class="small text-muted">{{ $role['name'] }}</div>
                                    </div>
                                </div>

                                @if(!empty($role['description']))
                                    <div class="governance-role-description mb-3">{{ $role['description'] }}</div>
                                @endif

                                @if(!empty($role['domains']))
                                    <div class="mb-3">
                                        <div class="governance-role-section-label">{{ __('Domínios') }}</div>
                                        <div class="governance-badges">
                                            @foreach($role['domains'] as $domain)
                                                <span class="governance-badge is-domain">{{ $domain['label'] }}</span>
                                            @endforeach
                                        </div>
                                    </div>
                                @endif

                                <div>
                                    <div class="governance-role-section-label">{{ __('Escopo liberado') }}</div>

                                    @forelse(($role['capability_groups'] ?? []) as $capabilityGroup)
                                        <div class="governance-capability-group">
                                            <div class="governance-capability-head">
                                                <div class="governance-capability-title">{{ $capabilityGroup['label'] }}</div>
                                                <span class="governance-badge is-domain">{{ count($capabilityGroup['items'] ?? []) }}</span>
                                            </div>

                                            <div class="governance-permission-list">
                                                @foreach(($capabilityGroup['items'] ?? []) as $capability)
                                                    <div class="governance-permission-item">
                                                        <input class="form-check-input js-governance-capability-input" type="checkbox" disabled>
                                                        <div class="small">
                                                            {{ $capability['label'] }}
                                                            @if(($capability['kind'] ?? '') === 'action')
                                                                <span class="text-muted">· {{ __('ação') }}</span>
                                                            @endif
                                                        </div>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @empty
                                        <div class="governance-permission-list">
                                            @foreach($role['permissions'] as $permissionName)
                                                <div class="governance-permission-item">
                                                    <input class="form-check-input js-governance-capability-input" type="checkbox" disabled>
                                                    <div class="small">{{ $permissionName }}</div>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endforelse
                                </div>
                            </label>
                        @endforeach
                    </div>
                </div>

                <div class="card-footer bg-white border-0 d-flex justify-content-end gap-2">
                    <a href="{{ route('admin.governance.access') }}" class="btn btn-light">{{ __('Cancelar') }}</a>
                    <button type="submit" class="btn btn-primary">{{ __('Salvar acessos') }}</button>
                </div>
            </div>
        </form>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const roleInputs = Array.from(document.querySelectorAll('.js-governance-role-input'));
            if (!roleInputs.length) {
                return;
            }

            const superRoleName = 'admin.super';

            const normalizeRoleSelection = function (changedInput) {
                const changedRoleName = changedInput ? changedInput.value : null;
                const superInput = roleInputs.find(function (input) {
                    return input.value === superRoleName;
                });

                if (!superInput) {
                    return;
                }

                if (changedRoleName === superRoleName && superInput.checked) {
                    roleInputs.forEach(function (input) {
                        if (input !== superInput) {
                            input.checked = false;
                        }
                    });

                    return;
                }

                if (changedRoleName !== superRoleName && changedInput && changedInput.checked) {
                    superInput.checked = false;
                }

                const hasNonSuperSelected = roleInputs.some(function (input) {
                    return input.value !== superRoleName && input.checked;
                });

                if (hasNonSuperSelected) {
                    superInput.checked = false;
                }
            };

            const syncRoleCardState = function () {
                roleInputs.forEach(function (input) {
                    const card = input.closest('.js-governance-role-card');
                    if (!card) {
                        return;
                    }

                    card.classList.toggle('is-active', input.checked);

                    card.querySelectorAll('.js-governance-capability-input').forEach(function (capabilityInput) {
                        capabilityInput.checked = input.checked;
                    });
                });
            };

            roleInputs.forEach(function (input) {
                input.addEventListener('change', function () {
                    normalizeRoleSelection(input);
                    syncRoleCardState();
                });
            });

            syncRoleCardState();
        });
    </script>
@endsection
