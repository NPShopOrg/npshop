@extends('layouts.admin')

@section('title', 'Histórico de Banda')
@section('breadcrumb', 'Histórico de Banda')

@section('content')
    @php
        $formatBytes = static function ($bytes) {
            $bytes = (float) $bytes;
            $units = ['B', 'KB', 'MB', 'GB', 'TB', 'PB'];
            $power = $bytes > 0 ? min((int) floor(log($bytes, 1024)), count($units) - 1) : 0;
            $value = $bytes > 0 ? ($bytes / (1024 ** $power)) : 0;
            return number_format($value, $power === 0 ? 0 : 2, ',', '.') . ' ' . $units[$power];
        };

        $limit = max(0, (int) ($usageWindow->bytes_limit ?? 0));
        $used = max(0, (int) ($usageWindow->bytes_used ?? 0));
        $bonus = max(0, (int) ($usageWindow->bonus_bytes ?? 0));
        $remaining = max(0, $limit - $used);
        $totalRemaining = max(0, (int) ($usageWindow->bytes_total_available ?? ($remaining + $bonus)));

        $fairUseEnabled = (bool) ($fairUse['enabled'] ?? true);
        $fairUseNumerator = max(0, (int) ($fairUse['numerator'] ?? 1));
        $fairUseDenominator = max(1, (int) ($fairUse['denominator'] ?? 3));
        $fairUseLabel = $fairUseEnabled ? ($fairUseNumerator . '/' . $fairUseDenominator) : '1/1';

        $usagePct = $limit > 0 ? min(100, round(($used / $limit) * 100, 2)) : 0;
        $remainingPct = $limit > 0 ? min(100, round(($remaining / $limit) * 100, 2)) : 0;
        $usageRatio = max(0, min(1, $usagePct / 100));
        $mixColor = static function (array $from, array $to, float $t): array {
            return [
                'r' => (int) round($from['r'] + (($to['r'] - $from['r']) * $t)),
                'g' => (int) round($from['g'] + (($to['g'] - $from['g']) * $t)),
                'b' => (int) round($from['b'] + (($to['b'] - $from['b']) * $t)),
            ];
        };
        $toHex = static function (array $rgb): string {
            return sprintf('#%02x%02x%02x', $rgb['r'], $rgb['g'], $rgb['b']);
        };
        $semaphoreColor = static function (float $ratio) use ($mixColor): array {
            $ratio = max(0, min(1, $ratio));
            $green = ['r' => 34, 'g' => 197, 'b' => 94];
            $yellow = ['r' => 245, 'g' => 191, 'b' => 36];
            $red = ['r' => 239, 'g' => 68, 'b' => 68];

            if ($ratio <= 0.5) {
                return $mixColor($green, $yellow, $ratio / 0.5);
            }

            return $mixColor($yellow, $red, ($ratio - 0.5) / 0.5);
        };
        $progressGradient = static function (float $ratio) use ($semaphoreColor, $mixColor, $toHex): string {
            $base = $semaphoreColor($ratio);
            $highlight = $mixColor($base, ['r' => 255, 'g' => 255, 'b' => 255], 0.18);
            return 'linear-gradient(90deg, ' . $toHex($highlight) . ' 0%, ' . $toHex($base) . ' 100%)';
        };
        $consumedProgressGradient = $progressGradient($usageRatio);
        $availableProgressGradient = $progressGradient($usageRatio);

        $resolveAccountingSource = static function (?string $source): array {
            return match ($source ?: 'none') {
                'bunny' => ['label' => 'B2/CDN legado', 'badge' => 'bg-success'],
                'client_report' => ['label' => 'App', 'badge' => 'bg-primary'],
                'fallback_expected', 'fallback_plausible' => ['label' => 'Estimado', 'badge' => 'bg-warning text-dark'],
                default => ['label' => 'Pendente', 'badge' => 'bg-light text-muted'],
            };
        };
        $quotaDebitForDownloaded = static function (int $downloadedBytes) use ($fairUseEnabled, $fairUseNumerator, $fairUseDenominator): int {
            $downloadedBytes = max(0, $downloadedBytes);
            if (!$fairUseEnabled) {
                return $downloadedBytes;
            }
            if ($fairUseNumerator <= 0) {
                return 0;
            }
            $q = intdiv($downloadedBytes, $fairUseDenominator);
            $r = $downloadedBytes % $fairUseDenominator;
            return ($q * $fairUseNumerator) + intdiv($r * $fairUseNumerator, $fairUseDenominator);
        };
    @endphp

    <div class="d-flex flex-column flex-lg-row justify-content-between gap-3 mb-3">
        <div>
            <h3 class="mb-1">{{ __('Histórico de banda') }}</h3>
            <p class="text-muted mb-0">
                {{ __('Janela selecionada:') }} <strong>{{ $monthStart->format('d/m/Y') }}</strong> {{ __('até') }} <strong>{{ $monthEnd->format('d/m/Y') }}</strong>
            </p>
        </div>
        <form method="get" class="row g-2 align-items-end">
            <div class="col-auto">
                <label class="form-label mb-1" for="window">{{ __('Mês') }}</label>
                <select class="form-select" id="window" name="window" onchange="this.form.submit()">
                    @foreach($windowOptions as $key => $label)
                        <option value="{{ $key }}" @selected($windowKey === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </form>
    </div>

    <div class="alert alert-warning border-0 shadow-sm mb-4">
        <h6 class="mb-1">{{ __('Painel legado / informativo') }}</h6>
        <p class="mb-0">
            {{ __('Os downloads da NPShop estão desativados no momento. Esta página permanece apenas para consulta histórica dos registros antigos desta janela.') }}
        </p>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Limite histórico do período') }}</small>
                    <h4 class="fw-bold mb-2">{{ $formatBytes($limit) }}</h4>
                    <p class="text-muted mb-0 mt-2 small">{{ __('Valor de referência preservado neste período.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Consumo registrado') }}</small>
                    <h4 class="fw-bold mb-2">{{ $formatBytes($used) }}</h4>
                    <div class="progress" style="height: 10px;">
                        <div class="progress-bar" style="width: {{ $usagePct }}%; background-image: {{ $consumedProgressGradient }}; transition: width .5s ease, background-image .5s ease, background-color .5s ease;"></div>
                    </div>
                    <p class="text-muted mb-0 mt-2 small">{{ number_format($usagePct, 2, ',', '.') }}% {{ __('do limite histórico do período.') }}</p>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Saldo calculado') }}</small>
                    <h4 class="fw-bold mb-2">{{ $formatBytes($totalRemaining) }}</h4>
                    <div class="progress" style="height: 10px;">
                        <div class="progress-bar" style="width: {{ $remainingPct }}%; background-image: {{ $availableProgressGradient }}; transition: width .5s ease, background-image .5s ease, background-color .5s ease;"></div>
                    </div>
                    <p class="text-muted mb-0 mt-2 small">
                        {{ $formatBytes($remaining) }} {{ __('base') }} + {{ $formatBytes($bonus) }} {{ __('ajuste histórico.') }}
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-body">
            <h5 class="mb-3">{{ __('Como ler este painel legado') }}</h5>
            <ol class="mb-0">
                <li>{{ __('Mostramos aqui apenas o volume histórico registrado no período:') }} <strong>{{ $formatBytes($monthDownloadedBytes) }}</strong>.</li>
                <li>{{ __('Os dados permanecem para conferência, mesmo sem operação ativa de downloads.') }}</li>
                <li>{{ __('O débito histórico calculado nesta janela foi:') }} <strong>{{ $formatBytes($monthDebitByPolicy) }}</strong>.</li>
                <li>{{ __('O saldo exibido abaixo é apenas um referencial legado desta política.') }}</li>
            </ol>
        </div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Registros no mês') }}</small>
                    <h4 class="fw-bold mb-1">{{ number_format((int) ($monthTotals->count_all ?? 0), 0, ',', '.') }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Volume registrado (mês)') }}</small>
                    <h4 class="fw-bold mb-1">{{ $formatBytes((int) ($monthTotals->bytes_accounted ?? 0)) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Débito histórico') }}</small>
                    <h4 class="fw-bold mb-1">{{ $formatBytes($monthDebitByPolicy) }}</h4>
                </div>
            </div>
        </div>
        <div class="col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <small class="text-muted text-uppercase">{{ __('Total acumulado') }}</small>
                    <h4 class="fw-bold mb-1">{{ $formatBytes((int) ($lifetimeTotals->bytes_accounted ?? 0)) }}</h4>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 mb-4">
        <div class="card-header bg-white border-0">
            <h5 class="mb-0">{{ __('Histórico do período') }}</h5>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th>{{ __('Data') }}</th>
                        <th>{{ __('Conteúdo') }}</th>
                        <th>{{ __('Origem') }}</th>
                        <th>{{ __('Volume registrado') }}</th>
                        <th>{{ __('Débito histórico') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($grants as $grant)
                        @php($resolved = $grant->resolved_game)
                        @php($sourceMeta = $resolveAccountingSource($grant->accounting_source))
                        <tr>
                            <td>{{ optional($grant->created_at)->format('d/m/Y H:i') }}</td>
                            <td>
                                @if($resolved)
                                    <strong>{{ $resolved['title'] }}</strong>
                                    <div class="small text-muted">TID {{ $resolved['titleid'] ?: '-' }}</div>
                                @else
                                    <span class="text-muted">{{ __('Não identificado') }}</span>
                                @endif
                            </td>
                            <td><span class="badge {{ $sourceMeta['badge'] }}">{{ $sourceMeta['label'] }}</span></td>
                            <td>{{ $formatBytes((int) $grant->bytes_accounted) }}</td>
                            <td>{{ $formatBytes($quotaDebitForDownloaded((int) $grant->bytes_accounted)) }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center py-4 text-muted">{{ __('Sem registros nesta janela.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer d-flex justify-content-end">{{ $grants->links() }}</div>
    </div>
@endsection
