<div class="tab-pane fade show active p-4 {{ $canUserOpsManage ? '' : 'admin-readonly' }}" id="badges" role="tabpanel">
    <div class="row g-3 mb-3">
        <div class="col-md-6">
            <form action="{{ route('admin.users.badges.attach', $user->id) }}" method="POST" class="border rounded p-3">
                @csrf
                <label class="form-label fw-semibold">{{ __('Vincular badge') }}</label>
                <div class="row g-2">
                    <div class="col-12"><select name="badge_id" class="form-select form-select-sm" required><option value="">{{ __('Selecione um badge') }}</option>@foreach($allBadges as $badge)<option value="{{ $badge->id }}">{{ $badge->name }} ({{ $badge->slug }})</option>@endforeach</select></div>
                    <div class="col-8"><input type="datetime-local" name="earned_at" class="form-control form-control-sm"></div>
                    <div class="col-4 d-grid"><button type="submit" class="btn btn-sm btn-primary">{{ __('Adicionar') }}</button></div>
                </div>
            </form>
        </div>
        <div class="col-md-6">
            <form action="{{ route('admin.users.badges.primary', $user->id) }}" method="POST" class="border rounded p-3">
                @csrf
                @method('PATCH')
                <label class="form-label fw-semibold">{{ __('Badge principal') }}</label>
                <div class="row g-2">
                    <div class="col-8"><select name="badge_id" class="form-select form-select-sm"><option value="">{{ __('Sem badge principal') }}</option>@foreach($user->badges as $badge)<option value="{{ $badge->id }}" @selected((int)$user->primary_badge_id === (int)$badge->id)>{{ $badge->name }}</option>@endforeach</select></div>
                    <div class="col-4 d-grid"><button type="submit" class="btn btn-sm btn-outline-primary">{{ __('Definir') }}</button></div>
                </div>
            </form>
        </div>
    </div>

    <div class="table-responsive d-none d-md-block">
        <table class="table table-hover align-middle"><thead class="table-light"><tr><th>{{ __('Badge') }}</th><th>{{ __('Descrição') }}</th><th>{{ __('Obtido em') }}</th><th>{{ __('Prioridade') }}</th><th class="text-end">{{ __('Ações') }}</th></tr></thead><tbody>
            @forelse($user->badges as $badge)
                <tr><td><span class="badge-chip" style="background: {{ $badge->bg_color ?: '#eff6ff' }}; color: {{ $badge->color ?: '#1d4ed8' }};"><i class="bi {{ $badge->icon ?: 'bi-award' }}"></i> {{ $badge->name }}</span>@if((int)$user->primary_badge_id === (int)$badge->id)<span class="badge bg-primary ms-2">{{ __('Principal') }}</span>@endif</td><td>{{ $badge->description ?: '-' }}</td><td>{{ optional($badge->pivot->earned_at)->format('d/m/Y H:i') ?: '-' }}</td><td>{{ $badge->priority }}</td><td class="text-end"><form action="{{ route('admin.users.badges.detach', [$user->id, $badge->id]) }}" method="POST" class="d-inline">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger" onclick="return confirm('{{ __('Remover badge deste usuário?') }}')">{{ __('Remover') }}</button></form></td></tr>
            @empty
                <tr><td colspan="5" class="text-center py-5 text-muted">{{ __('Nenhum badge vinculado.') }}</td></tr>
            @endforelse
        </tbody></table>
    </div>
    <div class="d-md-none">
        @forelse($user->badges as $badge)
            <div class="mobile-entity-card mb-3"><div class="d-flex justify-content-between align-items-start mb-2"><div class="mobile-card-title"><span class="badge-chip" style="background: {{ $badge->bg_color ?: '#eff6ff' }}; color: {{ $badge->color ?: '#1d4ed8' }};"><i class="bi {{ $badge->icon ?: 'bi-award' }}"></i> {{ $badge->name }}</span></div>@if((int)$user->primary_badge_id === (int)$badge->id)<span class="badge bg-primary">{{ __('Principal') }}</span>@endif</div><div class="mobile-card-subtitle mb-2">{{ optional($badge->pivot->earned_at)->format('d/m/Y H:i') ?: '-' }}</div><div class="small mb-2">{{ $badge->description ?: '-' }}</div><form action="{{ route('admin.users.badges.detach', [$user->id, $badge->id]) }}" method="POST">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-outline-danger w-100" onclick="return confirm('{{ __('Remover badge deste usuário?') }}')">{{ __('Remover') }}</button></form></div>
        @empty
            <div class="text-center py-4 text-muted">{{ __('Nenhum badge vinculado.') }}</div>
        @endforelse
    </div>
</div>
