<div class="tab-pane fade show active p-4 {{ $canUserOpsManage ? '' : 'admin-readonly' }}" id="games" role="tabpanel">
    @if(($user->games_count ?? $user->games->count()) > ($previewLimit ?? 100))
        <div class="alert alert-warning py-2">{{ __('Exibindo apenas os jogos mais recentes nesta tela.') }}</div>
    @endif
    <div class="table-responsive d-none d-md-block">
        <table class="table table-hover align-middle">
            <thead class="table-light">
            <tr>
                <th>{{ __('Título') }}</th>
                <th>Title ID</th>
                <th>{{ __('Tipo') }}</th>
                <th>Provider</th>
                <th class="text-end">{{ __('Ações') }}</th>
            </tr>
            </thead>
            <tbody>
            @forelse($user->games as $game)
                <tr>
                    <td class="fw-bold">{{ $game->title }}</td>
                    <td><code>{{ $game->titleid }}</code></td>
                    <td>{!! $game->type_badge !!}</td>
                    <td><span class="badge bg-light text-dark border">{{ strtoupper($game->storage_provider) }}</span>
                    </td>
                    <td class="text-end">
                        <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse"
                                data-bs-target="#game-edit-{{ $game->id }}">{{ __('Editar') }}
                        </button>
                        <form action="{{ route('admin.users.games.destroy', [$user->id, $game->id]) }}" method="POST"
                              class="d-inline">@csrf @method('DELETE')
                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                    onclick="return confirm('Remover este jogo?')">{{ __('Remover') }}
                            </button>
                        </form>
                    </td>
                </tr>
                <tr class="collapse" id="game-edit-{{ $game->id }}">
                    <td colspan="5" class="bg-light">
                        <form action="{{ route('admin.users.games.update', [$user->id, $game->id]) }}"
                              method="POST">@csrf @method('PATCH')
                            <div class="row g-2">
                                <div class="col-md-4"><input type="text" name="title" value="{{ $game->title }}"
                                                             class="form-control form-control-sm" placeholder="{{ __('Título') }}">
                                </div>
                                <div class="col-md-2"><input type="text" name="titleid" value="{{ $game->titleid }}"
                                                             class="form-control form-control-sm"
                                                             placeholder="Title ID"></div>
                                <div class="col-md-2"><input type="text" name="console" value="{{ $game->console }}"
                                                             class="form-control form-control-sm" placeholder="Console">
                                </div>
                                <div class="col-md-3"><input type="text" name="filename" value="{{ $game->filename }}"
                                                             class="form-control form-control-sm" placeholder="{{ __('Arquivo') }}">
                                </div>
                                <div class="col-md-3"><select name="storage_provider"
                                                              class="form-select form-select-sm">
                                        <option value="">Provider
                                        </option>@foreach(['google', 'onedrive', 'b2'] as $provider)
                                            <option value="{{ $provider }}" @selected($game->storage_provider === $provider)>{{ strtoupper($provider) }}</option>
                                        @endforeach</select></div>
                                <div class="col-md-2 d-grid">
                                    <button type="submit" class="btn btn-sm btn-primary">{{ __('Salvar') }}</button>
                                </div>
                            </div>
                        </form>
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="5" class="text-center py-5 text-muted">{{ __('Nenhum jogo na biblioteca.') }}</td>
                </tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="d-md-none">
        @forelse($user->games as $game)
            <div class="mobile-entity-card mb-3" id="game-card-mobile-{{ $game->id }}">
                <div class="mobile-card-title mb-1">{{ $game->title }}</div>
                <div class="mobile-card-subtitle mb-2"><code>{{ $game->titleid }}</code></div>
                <div class="d-flex align-items-center gap-2 mb-3">{!! $game->type_badge !!}<span
                            class="badge bg-light text-dark border">{{ strtoupper($game->storage_provider) }}</span>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-sm btn-outline-secondary flex-fill" type="button" data-bs-toggle="collapse"
                            data-bs-target="#game-meta-mobile-{{ $game->id }}">{{ __('Detalhes') }}
                    </button>
                    <button class="btn btn-sm btn-outline-primary flex-fill" type="button" data-bs-toggle="collapse"
                            data-bs-target="#game-edit-mobile-{{ $game->id }}">{{ __('Editar') }}
                    </button>
                    <form action="{{ route('admin.users.games.destroy', [$user->id, $game->id]) }}" method="POST"
                          class="flex-fill">@csrf @method('DELETE')
                        <button type="submit" class="btn btn-sm btn-outline-danger w-100"
                                onclick="return confirm('Remover este jogo?')">{{ __('Remover') }}
                        </button>
                    </form>
                </div>
                <div class="collapse mt-3" id="game-meta-mobile-{{ $game->id }}"
                     data-bs-parent="#game-card-mobile-{{ $game->id }}">
                    <div class="small text-muted mb-1">Console/Status</div>
                    <div class="mb-2">{{ $game->console ?: '-' }} / {{ $game->status ?: '-' }}</div>
                    <div class="small text-muted mb-1">{{ __('Arquivo') }}</div>
                    <div><code>{{ $game->filename ?: '-' }}</code></div>
                </div>
                <div class="collapse mt-3" id="game-edit-mobile-{{ $game->id }}"
                     data-bs-parent="#game-card-mobile-{{ $game->id }}">
                    <form action="{{ route('admin.users.games.update', [$user->id, $game->id]) }}"
                          method="POST">@csrf @method('PATCH')
                        <div class="row g-2">
                            <div class="col-12"><input type="text" name="title" value="{{ $game->title }}"
                                                       class="form-control form-control-sm" placeholder="{{ __('Título') }}"></div>
                            <div class="col-6"><input type="text" name="titleid" value="{{ $game->titleid }}"
                                                      class="form-control form-control-sm" placeholder="Title ID"></div>
                            <div class="col-6"><input type="text" name="console" value="{{ $game->console }}"
                                                      class="form-control form-control-sm" placeholder="Console"></div>
                            <div class="col-12"><input type="text" name="filename" value="{{ $game->filename }}"
                                                       class="form-control form-control-sm" placeholder="{{ __('Arquivo') }}"></div>
                            <div class="col-12"><select name="storage_provider" class="form-select form-select-sm">
                                    <option value="">Provider
                                    </option>@foreach(['google', 'onedrive', 'b2'] as $provider)
                                        <option value="{{ $provider }}" @selected($game->storage_provider === $provider)>{{ strtoupper($provider) }}</option>
                                    @endforeach</select></div>
                            <div class="col-12 d-grid">
                                <button type="submit" class="btn btn-sm btn-primary">{{ __('Salvar') }}</button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        @empty
            <div class="text-center py-4 text-muted">{{ __('Nenhum jogo na biblioteca.') }}</div>
        @endforelse
    </div>
</div>
