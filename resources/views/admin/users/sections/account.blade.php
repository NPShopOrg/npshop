<div class="tab-pane fade show active p-4" id="account" role="tabpanel">
    @if($errors->any())
        <div class="alert alert-danger">
            <strong>{{ __('Não foi possível salvar:') }}</strong>
            <ul class="mb-0 mt-2">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif
    @php($access = $user->admin_access ?? ['key' => 'padrao', 'is_premium' => false, 'label' => 'Padrão', 'detail' => 'Sem premium ativo', 'badge_class' => 'bg-secondary'])
    <div class="alert alert-light border d-flex justify-content-between align-items-start gap-3 flex-wrap">
        <div>
            <div class="small text-muted mb-1">{{ __('Acesso efetivo atual') }}</div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <span class="badge {{ $access['badge_class'] }}">{{ $access['label'] }}</span>
                <span class="badge {{ $user->normalized_type === 'super admin' ? 'bg-danger' : 'bg-info text-dark' }}">{{ $user->type_label }}</span>
            </div>
            <div class="small text-muted mt-2">{{ $access['detail'] }}</div>
        </div>
        @if(!empty($user->admin_device_id))
            <div>
                <div class="small text-muted mb-1">{{ __('Device principal') }}</div>
                <code>{{ $user->admin_device_id }}</code>
            </div>
        @endif
    </div>
    <form id="user-account-form" action="{{ route('admin.users.account.update', $user->id) }}" method="POST" data-user-type="{{ strtolower((string) $user->type) }}">
        @csrf
        @method('PATCH')
        <fieldset {{ $canUserOpsManage ? '' : 'disabled' }}>
        <div class="row g-3">
            <div class="col-md-6"><label class="form-label">{{ __('Nome') }}</label><input type="text" name="name" value="{{ $user->name }}" class="form-control" required></div>
            <div class="col-md-6"><label class="form-label">{{ __('Username') }}</label><input type="text" name="username" value="{{ $user->username }}" class="form-control" required></div>
            <div class="col-md-6"><label class="form-label">{{ __('E-mail') }}</label><input type="email" name="email" value="{{ $user->email }}" class="form-control" required></div>
            <div class="col-md-3">
                <label class="form-label">{{ __('Tipo') }}</label>
                <select name="type" class="form-select" required>
                    @foreach(['padrao' => 'Padrao', 'premium' => 'Premium', 'divulgador' => 'Divulgador', 'apoiador' => 'Apoiador'] as $typeValue => $typeLabel)
                        <option value="{{ $typeValue }}" @selected((string) $user->type === (string) $typeValue)>{{ $typeLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3"><label class="form-label">{{ __('Idioma') }}</label><input type="text" name="lang" value="{{ $user->lang }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">{{ __('Título') }}</label><input type="text" name="title" value="{{ $user->title }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">{{ __('Telefone') }}</label><input type="text" name="phone" value="{{ $user->phone }}" class="form-control"></div>
            <div class="col-md-2"><label class="form-label">{{ __('Plano') }}</label><input type="number" min="0" name="plan" value="{{ $user->plan }}" class="form-control"></div>
            <div class="col-md-2"><label class="form-label">{{ __('Expira em') }}</label><input type="date" name="plan_expire_date" value="{{ $user->plan_expire_date ? \Illuminate\Support\Carbon::parse($user->plan_expire_date)->format('Y-m-d') : '' }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">{{ __('Código Referral') }}</label><input type="text" name="referral_code" value="{{ $user->referral_code }}" class="form-control" maxlength="32"></div>
            <div class="col-md-4"><label class="form-label">{{ __('Indicado por (ID)') }}</label><input type="number" min="1" name="referred_by_user_id" value="{{ $user->referred_by_user_id }}" class="form-control"></div>
            <div class="col-md-4"><label class="form-label">{{ __('Comissão acumulada') }}</label><input type="text" class="form-control" value="R$ {{ number_format((float) ($user->referral_commission_balance ?? 0), 2, ',', '.') }}" readonly></div>
            <div class="col-md-3"><label class="form-label">{{ __('Premium manual de') }}</label><input type="date" name="premium_granted_from" value="{{ !empty($user->premium_granted_from) ? \Illuminate\Support\Carbon::parse($user->premium_granted_from)->format('Y-m-d') : '' }}" class="form-control"></div>
            <div class="col-md-3"><label class="form-label">{{ __('Premium manual até') }}</label><input type="date" name="premium_granted_until" value="{{ !empty($user->premium_granted_until) ? \Illuminate\Support\Carbon::parse($user->premium_granted_until)->format('Y-m-d') : '' }}" class="form-control"></div>
            <div class="col-md-3">
                <label class="form-label">{{ __('Plano premium manual') }}</label>
                @php($annualPlans = (array) config('npshop_products.annual_plans', []))
                <select name="premium_grant_plan_code" class="form-select">
                    <option value="">{{ __('Padrão (toad)') }}</option>
                    @foreach($annualPlans as $planCode => $planMeta)
                        <option value="{{ $planCode }}" @selected((string) $user->premium_grant_plan_code === (string) $planCode)>{{ $planMeta['name'] ?? strtoupper((string) $planCode) }} ({{ $planCode }})</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-3"><label class="form-label">{{ __('Fonte do grant') }}</label><input type="text" name="premium_grant_source" value="{{ $user->premium_grant_source }}" class="form-control" placeholder="manual/referral/campaign"></div>
            <div class="col-md-3"><label class="form-label">{{ __('Nota do grant') }}</label><input type="text" name="premium_grant_note" value="{{ $user->premium_grant_note }}" class="form-control" maxlength="255"></div>
            <div class="col-md-6">
                <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active" @checked($user->is_active)><label class="form-check-label" for="is_active">{{ __('Usuário ativo') }}</label></div>
                <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="is_certified" value="1" id="is_certified" @checked($user->is_certified)><label class="form-check-label" for="is_certified">{{ __('Usuário certificado') }}</label></div>
                <div class="form-check form-switch mt-2"><input class="form-check-input" type="checkbox" name="premium_grant_lifetime" value="1" id="premium_grant_lifetime" @checked((bool) $user->premium_grant_lifetime)><label class="form-check-label" for="premium_grant_lifetime">{{ __('Premium manual vitalício') }}</label></div>
            </div>
            @if($canUserOpsManage)
                <div class="col-12 d-flex justify-content-end"><button class="btn btn-primary" type="submit">{{ __('Salvar Conta') }}</button></div>
            @endif
        </div>
        </fieldset>
    </form>
    @if($canUserOpsManage && !$user->isSuperAdmin() && (int) auth()->id() !== (int) $user->id && \Illuminate\Support\Facades\Route::has('admin.users.account.destroy'))
        <div class="border border-danger rounded p-3 mt-4">
            <div class="d-flex justify-content-between align-items-start gap-3 flex-wrap">
                <div>
                    <h6 class="text-danger mb-1">{{ __('Excluir conta') }}</h6>
                    <p class="text-muted small mb-0">
                        {{ __('Remove permanentemente este usuário e os dados relacionados da NPShop, incluindo consoles, jogos, saves, shares, doações, badges, posts, tokens e sessões.') }}
                    </p>
                </div>
                <button type="button" class="btn btn-outline-danger" data-bs-toggle="collapse" data-bs-target="#admin-delete-user-account">
                    <i class="fas fa-trash-alt me-1"></i>{{ __('Excluir usuário') }}
                </button>
            </div>
            <div class="collapse mt-3" id="admin-delete-user-account">
                <form action="{{ route('admin.users.account.destroy', $user->id) }}" method="POST">
                    @csrf
                    @method('DELETE')
                    <div class="alert alert-danger mb-3">
                        {{ __('Esta ação não pode ser desfeita. Arquivos externos em Google Drive/OneDrive não são apagados, mas o acesso e metadados da NPShop serão removidos.') }}
                    </div>
                    <div class="form-check mb-3">
                        <input class="form-check-input" type="checkbox" name="confirm_user_deletion" value="1" id="confirm_user_deletion" required>
                        <label class="form-check-label" for="confirm_user_deletion">
                            {{ __('Confirmo que desejo excluir permanentemente esta conta e dados relacionados.') }}
                        </label>
                    </div>
                    <div class="mb-3">
                        <label for="delete_user_ticket_number" class="form-label">{{ __('Ticket de referência') }}</label>
                        <input type="text" name="ticket_number" id="delete_user_ticket_number" class="form-control" maxlength="64" placeholder="SUP-...">
                    </div>
                    <button type="submit" class="btn btn-danger" onclick="return confirm('Excluir permanentemente esta conta e tudo relacionado?')">
                        {{ __('Excluir permanentemente') }}
                    </button>
                </form>
            </div>
        </div>
    @endif
</div>
