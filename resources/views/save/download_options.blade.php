@extends('layouts.admin')
@section('title', __('Escolher Download do Save'))

@section('content')
    <div class="container py-3">
        <div class="card">
            <div class="card-body">
                <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
                    <div>
                        <h5 class="mb-0">{{ __('Opções de Download') }}</h5>
                        <small class="text-muted">{{ __('Encontramos múltiplas fontes para este save. Escolha uma opção:') }}</small>
                    </div>
                    <a href="{{ route('save.index') }}" class="btn btn-sm btn-outline-secondary">{{ __('Voltar') }}</a>
                </div>

                <div class="table-responsive">
                    <table class="table table-sm align-middle">
                        <thead>
                        <tr>
                            <th>{{ __('Fonte') }}</th>
                            <th>{{ __('Detalhe') }}</th>
                            <th>{{ __('Tamanho') }}</th>
                            <th>{{ __('Data') }}</th>
                            <th></th>
                        </tr>
                        </thead>
                        <tbody>
                        @foreach($options as $opt)
                            <tr>
                                <td>
                                    <span class="badge {{ ($opt['source'] ?? '') === 'local' ? 'bg-secondary' : 'bg-primary' }}">
                                        {{ strtoupper((string)($opt['provider'] ?? 'n/a')) }}
                                    </span>
                                </td>
                                <td class="small">
                                    {{ $opt['label'] ?? '' }}
                                    @if(!empty($opt['path']))
                                        <div class="text-muted">{{ $opt['path'] }}</div>
                                    @endif
                                </td>
                                <td class="small">{{ \App\Models\Utility::human_bytes((int)($opt['size'] ?? 0)) }}</td>
                                <td class="small text-muted">{{ \Illuminate\Support\Carbon::parse($opt['created_at'] ?? now())->format('d/m/Y H:i:s') }}</td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-primary"
                                       href="{{ route('save.download', ['id' => $save->id, 'pick' => $opt['key']]) }}">
                                        <i class="bi bi-download"></i> {{ __('Baixar') }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="alert alert-info mt-3 mb-0 small">
                    {{ __('Se o save desejado não estiver nesta lista, verifique as pastas NPShop/Saves e NPShop/Saves/web nos providers e reenvie o ZIP pelo site.') }}
                </div>
            </div>
        </div>
    </div>
@endsection

