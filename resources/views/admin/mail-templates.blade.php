@extends('layouts.admin')

@section('title', __('Templates & Avisos por E-mail'))
@section('breadcrumb', __('Relatórios / Conversões e Comunicados'))

@section('content')
    <div class="row justify-content-center">
        <div class="col-12 col-xl-10">
            <div class="card border-0 shadow-sm mb-4" style="border-radius: 16px;">
                <div class="card-body p-4">
                    <div class="d-flex align-items-start flex-column flex-md-row gap-3">
                        <div class="flex-grow-1">
                            <h4 class="mb-1">{{ __('Templates oficiais de avisos sobre doações') }}</h4>
                            <p class="text-muted mb-0">{{ __('Use este painel para manter mensagens consistentes, lembrar os apoiadores das vantagens do NPShop e mostrar como qualquer valor investido mantém o servidor e os recursos mais críticos funcionando.') }}</p>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <img src="{{ asset('assets/logo.png') }}" alt="NPShop" width="64" height="64" class="rounded-4 border border-2 border-white shadow-sm" />
                            <span class="badge bg-outline-dark text-dark py-2 px-3 fst-italic">Super Admin</span>
                        </div>
                    </div>
                    <div class="mt-3">
                        <p class="small text-muted">{{ __('Os disparos manuais abaixo usam os templates salvos e são enviados para usuários com e-mail válido. O template de agradecimento é automático por nova doação aprovada.') }}</p>
                    </div>
                </div>
            </div>

            <form action="{{ route('admin.settings.mail.update') }}" method="POST">
                @csrf
                @foreach($specs as $key => $spec)
                    @php
                        $subjectValue = old($spec['subject_field'], $settings[$spec['subject_field']] ?? $spec['default_subject']);
                        $bodyValue = old($spec['body_field'], $settings[$spec['body_field']] ?? $spec['default_body']);
                    @endphp
                    <div class="card border-0 shadow-sm mb-4" style="border-radius: 16px;">
                        <div class="card-header bg-gradient-{{ in_array($key, ['announcement', 'version']) ? 'primary' : (in_array($key, ['news', 'reminder']) ? 'info' : 'success') }} text-white py-3" style="border-radius: 16px 16px 0 0;">
                            <div class="d-flex align-items-start gap-3">
                                <div>
                                    <h5 class="mb-1 fw-bold">{{ $spec['label'] }}</h5>
                                    <p class="mb-0 text-white-75 small">{{ $spec['hint'] }}</p>
                                </div>
                                <span class="badge bg-white text-dark ms-auto">{{ ucfirst(str_replace('_', ' ', $key)) }}</span>
                            </div>
                        </div>
                        <div class="card-body p-4">
                            <div class="row g-3">
                                <div class="col-md-5">
                                    <label class="form-label small text-uppercase text-muted">{{ __('Assunto') }}</label>
                                    <input type="text" name="{{ $spec['subject_field'] }}" class="form-control border-0 bg-light" value="{{ $subjectValue }}">
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label small text-uppercase text-muted">{{ __('Corpo (HTML)') }}</label>
                                    <textarea name="{{ $spec['body_field'] }}" rows="5" class="form-control border-0 bg-light">{{ $bodyValue }}</textarea>
                                </div>
                                <div class="col-12">
                                    <small class="text-muted">{{ __('Personalize usando') }} <strong>{{ __('listagens, vantagens do app e planos futuros') }}</strong> {{ __('para manter clareza sobre o impacto das doações em') }} {{ now()->year }}.</small>
                                </div>
                            </div>
                        </div>
                    </div>
                @endforeach

                <div class="d-grid mb-4">
                    <button type="submit" class="btn btn-success shadow-sm py-3 fw-semibold" style="border-radius: 14px;">
                        <i class="fas fa-save me-2"></i> {{ __('Salvar templates e avisos') }}
                    </button>
                </div>
            </form>

            <div class="card border-0 shadow-sm" style="border-radius: 16px;">
                <div class="card-header bg-white border-0">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <h5 class="mb-1 fw-bold">{{ __('Disparo manual') }}</h5>
                            <p class="mb-0 small text-muted">{{ __('Envie os avisos já configurados para usuários com e-mail válido.') }}</p>
                        </div>
                        <span class="badge bg-outline-primary text-primary py-2 px-3">{{ __('Doações contínuas') }}</span>
                    </div>
                </div>
                <div class="card-body">
                    <div class="row g-3">
                        @foreach($specs as $key => $spec)
                            @if($key === 'thank_you')
                                @continue
                            @endif
                            <div class="col-md-6 col-lg-4">
                                <form action="{{ route('admin.settings.mail.send') }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="template" value="{{ $key }}">
                                    <button type="submit" class="btn btn-outline-primary w-100 py-2 rounded-pill">
                                        <i class="fas fa-paper-plane me-1"></i> {{ $spec['label'] }}
                                    </button>
                                </form>
                            </div>
                        @endforeach
                    </div>
                    <p class="small text-muted mt-3">{{ __('O e-mail de agradecimento não aparece aqui porque é disparado automaticamente e uma única vez por doação aprovada.') }}</p>
                </div>
            </div>
        </div>
    </div>
@endsection
