@extends('layouts.admin')

@section('title', __('Painel Social'))
@section('breadcrumb', __('Admin / Social'))

@section('content')
    <div class="row g-3 mb-4">
        <div class="col-12 d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h3 class="fw-bold mb-1">{{ __('Painel Social') }}</h3>
                <p class="text-muted mb-0">{{ __('Engajamento do feed, creators, reposts e inventário patrocinado.') }}</p>
            </div>
            <form method="GET" class="d-flex gap-2">
                <select name="days" class="form-select">
                    @foreach([7, 14, 30, 60, 90] as $days)
                        <option value="{{ $days }}" @selected($range === $days)>{{ $days }} {{ __('dias') }}</option>
                    @endforeach
                </select>
                <button class="btn btn-dark" type="submit">{{ __('Aplicar') }}</button>
            </form>
        </div>

        @foreach([
            ['label' => __('Posts no período'), 'value' => $metrics['posts_period'] ?? 0],
            ['label' => __('Views no período'), 'value' => $metrics['views_period'] ?? 0],
            ['label' => __('Reposts no período'), 'value' => $metrics['reposts_period'] ?? 0],
            ['label' => __('Follows no período'), 'value' => $metrics['follows_period'] ?? 0],
            ['label' => __('Push ativos'), 'value' => $metrics['push_devices_recent'] ?? 0],
            ['label' => __('ER por view'), 'value' => number_format((float) ($metrics['engagement_rate'] ?? 0), 2, ',', '.') . '%'],
            ['label' => __('Ads CTR'), 'value' => number_format((float) ($metrics['ads_ctr'] ?? 0), 2, ',', '.') . '%'],
        ] as $card)
            <div class="col-md-6 col-xl-2">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body">
                        <small class="text-muted text-uppercase d-block mb-2">{{ $card['label'] }}</small>
                        <div class="fs-4 fw-bold">{{ $card['value'] }}</div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-7">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">{{ __('Pulso do Feed') }}</h5>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                            <tr>
                                <th>{{ __('Dia') }}</th>
                                <th>{{ __('Posts') }}</th>
                                <th>{{ __('Likes') }}</th>
                                <th>{{ __('Comentários') }}</th>
                                <th>{{ __('Shares') }}</th>
                                <th>{{ __('Views') }}</th>
                            </tr>
                            </thead>
                            <tbody>
                            @foreach($dailyFeed as $day)
                                <tr>
                                    <td>{{ $day['date'] }}</td>
                                    <td>{{ $day['posts'] }}</td>
                                    <td>{{ $day['likes'] }}</td>
                                    <td>{{ $day['comments'] }}</td>
                                    <td>{{ $day['shares'] }}</td>
                                    <td>{{ $day['views'] }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-5">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">Top Creators</h5>
                    <div class="d-grid gap-3">
                        @forelse($topCreators as $creator)
                            <div class="d-flex justify-content-between align-items-center border rounded-4 p-3">
                                <div>
                                    <div class="fw-semibold">{{ $creator->name }}</div>
                                    <div class="small text-muted">
                                        {{ (int) $creator->posts_total }} posts ·
                                        {{ (int) $creator->likes_total }} likes ·
                                        {{ (int) $creator->comments_total }} {{ __('comentários') }} ·
                                        {{ (int) $creator->shares_total }} shares
                                    </div>
                                </div>
                                <span class="badge bg-dark">{{ (int) $creator->score_total }} pts</span>
                            </div>
                        @empty
                            <p class="text-muted mb-0">{{ __('Sem creators destacados no período.') }}</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">{{ __('Creators Contactáveis') }}</h5>
                    <div class="row g-3">
                        @forelse($contactableCreators as $creator)
                            <div class="col-md-6 col-xl-3">
                                <div class="border rounded-4 p-3 h-100">
                                    <div class="fw-semibold">{{ $creator->name }}</div>
                                    <div class="small text-muted mb-3">{{ $creator->posts_total }} {{ __('posts no período') }}</div>
                                    <div class="d-grid gap-2">
                                        <a class="btn btn-sm btn-outline-secondary" href="tel:+{{ preg_replace('/\D+/', '', (string) $creator->phone) }}">{{ __('Ligar') }}</a>
                                        <a class="btn btn-sm btn-outline-success" href="https://wa.me/{{ preg_replace('/\D+/', '', (string) $creator->phone) }}" target="_blank" rel="noopener">WhatsApp</a>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="col-12">
                                <p class="text-muted mb-0">{{ __('Nenhum creator com telefone disponível no período.') }}</p>
                            </div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">{{ __('Posts Mais Fortes') }}</h5>
                    <div class="d-grid gap-3">
                        @forelse($topPosts as $post)
                            <div class="border rounded-4 p-3">
                                <div class="fw-semibold">{{ $post->title }}</div>
                                <div class="small text-muted mb-2">{{ $post->user->name }}</div>
                                <div class="small text-muted">
                                    {{ (int) $post->like_count }} likes ·
                                    {{ (int) $post->comment_count }} {{ __('comentários') }} ·
                                    {{ (int) $post->share_count }} shares
                                </div>
                            </div>
                        @empty
                            <p class="text-muted mb-0">{{ __('Sem posts com destaque no período.') }}</p>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-6">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <h5 class="fw-bold mb-3">{{ __('Nova Campanha Patrocinada') }}</h5>
                    <form method="POST" action="{{ route('admin.social.ads.store') }}" class="row g-3">
                        @csrf
                        <div class="col-md-6">
                            <input type="text" name="name" class="form-control" placeholder="{{ __('Nome interno') }}" required>
                        </div>
                        <div class="col-md-6">
                            <input type="text" name="headline" class="form-control" placeholder="Headline" required>
                        </div>
                        <div class="col-12">
                            <textarea name="body" rows="3" class="form-control" placeholder="{{ __('Texto do anúncio') }}"></textarea>
                        </div>
                        <div class="col-md-6">
                            <input type="url" name="target_url" class="form-control" placeholder="{{ __('URL destino') }}" required>
                        </div>
                        <div class="col-md-6">
                            <input type="url" name="image_url" class="form-control" placeholder="{{ __('URL da imagem') }}">
                        </div>
                        <div class="col-md-4">
                            <input type="text" name="cta_label" class="form-control" placeholder="CTA" value="{{ __('Saiba mais') }}">
                        </div>
                        <div class="col-md-4">
                            <input type="number" name="frequency" class="form-control" min="2" max="24" value="6" placeholder="{{ __('Frequência') }}">
                        </div>
                        <div class="col-md-4 d-flex align-items-center">
                            <div class="form-check form-switch">
                                <input type="hidden" name="is_active" value="0">
                                <input class="form-check-input" type="checkbox" name="is_active" value="1" checked>
                                <label class="form-check-label">{{ __('Ativo') }}</label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <input type="datetime-local" name="starts_at" class="form-control">
                        </div>
                        <div class="col-md-6">
                            <input type="datetime-local" name="ends_at" class="form-control">
                        </div>
                        <div class="col-12 text-end">
                            <button class="btn btn-dark" type="submit">{{ __('Criar campanha') }}</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body">
            <h5 class="fw-bold mb-3">{{ __('Inventário Patrocinado') }}</h5>
            <div class="d-grid gap-3">
                @forelse($adSlots as $ad)
                    <div class="border rounded-4 p-3">
                    <form method="POST" action="{{ route('admin.social.ads.update', $ad) }}">
                        @csrf
                        @method('PATCH')
                        <div class="row g-3 align-items-end">
                            <div class="col-md-3">
                                <label class="form-label small text-muted">{{ __('Nome') }}</label>
                                <input type="text" name="name" class="form-control" value="{{ $ad->name }}" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small text-muted">Headline</label>
                                <input type="text" name="headline" class="form-control" value="{{ $ad->headline }}" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small text-muted">CTA</label>
                                <input type="text" name="cta_label" class="form-control" value="{{ $ad->cta_label }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small text-muted">{{ __('Frequência') }}</label>
                                <input type="number" name="frequency" class="form-control" min="2" max="24" value="{{ $ad->frequency }}">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small text-muted">Body</label>
                                <textarea name="body" rows="2" class="form-control">{{ $ad->body }}</textarea>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small text-muted">{{ __('Imagem') }}</label>
                                <input type="url" name="image_url" class="form-control" value="{{ $ad->image_url }}">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small text-muted">URL</label>
                                <input type="url" name="target_url" class="form-control" value="{{ $ad->target_url }}" required>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small text-muted">{{ __('Impressões') }}</label>
                                <input type="text" class="form-control" value="{{ $ad->impression_count }}" disabled>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small text-muted">{{ __('Cliques') }}</label>
                                <input type="text" class="form-control" value="{{ $ad->click_count }}" disabled>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small text-muted">CTR</label>
                                <input type="text" class="form-control" value="{{ number_format((float) $ad->ctr, 2, ',', '.') }}%" disabled>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small text-muted">{{ __('Início') }}</label>
                                <input type="datetime-local" name="starts_at" class="form-control" value="{{ optional($ad->starts_at)->format('Y-m-d\TH:i') }}">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small text-muted">{{ __('Fim') }}</label>
                                <input type="datetime-local" name="ends_at" class="form-control" value="{{ optional($ad->ends_at)->format('Y-m-d\TH:i') }}">
                            </div>
                            <div class="col-md-2 d-flex align-items-center">
                                <div class="form-check form-switch">
                                    <input type="hidden" name="is_active" value="0">
                                    <input class="form-check-input" type="checkbox" name="is_active" value="1" @checked($ad->is_active)>
                                    <label class="form-check-label">{{ __('Ativo') }}</label>
                                </div>
                            </div>
                            <div class="col-md-2 d-flex gap-2">
                                <button class="btn btn-dark w-100" type="submit">{{ __('Salvar') }}</button>
                            </div>
                        </div>
                    </form>
                    <form method="POST" action="{{ route('admin.social.ads.destroy', $ad) }}" class="mt-3">
                        @csrf
                        @method('DELETE')
                        <button class="btn btn-outline-danger" type="submit" onclick="return confirm('Remover esta campanha?')">{{ __('Remover') }}</button>
                    </form>
                    </div>
                @empty
                    <p class="text-muted mb-0">{{ __('Nenhuma campanha criada.') }}</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
