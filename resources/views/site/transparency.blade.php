@extends('layouts.landing')

@section('title', 'Transparência | NPShop')
@section('meta_description', 'Página pública com a meta mensal de arrecadação do NPShop.')
@section('canonical', route('site.transparency'))

@section('landing_content')
@php
    $fmtMoney = static fn (float $value): string => 'R$ ' . number_format($value, 2, ',', '.');
    $estimatedCost = (float) ($monthSummary['estimated_cost'] ?? 0);
@endphp

<section class="section">
    <div class="landing-page-container">
        <h1 class="nintendo-title mb-2">{{ __('Transparência financeira') }}</h1>
        <p class="nintendo-subtitle mb-4">{{ __('Exibição pública apenas da meta de arrecadação, sem detalhamento de valores operacionais.') }}</p>

        <div class="landing-card nintendo-card mb-4">
            <form method="GET" action="{{ route('site.transparency') }}" class="row g-2 align-items-end">
                <div class="col-md-8">
                    <label for="month" class="form-label fw-semibold mb-1">{{ __('Mês') }}</label>
                    <select id="month" name="month" class="form-select">
                        @foreach($months as $month)
                            <option value="{{ $month['month_key'] }}" {{ $selectedMonth === $month['month_key'] ? 'selected' : '' }}>
                                {{ $month['month_label'] ?? $month['month_key'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-4 d-grid">
                    <button type="submit" class="btn btn-success">{{ __('Atualizar meta') }}</button>
                </div>
            </form>
        </div>

        <div class="landing-card nintendo-card">
            <div class="mb-3">
                <h2 class="h5 fw-bold mb-0">{{ __('Meta de arrecadação do mês') }} {{ $monthSummary['month_label'] ?? $selectedMonth }}</h2>
            </div>
            <div class="display-6 fw-bold text-success">{{ $fmtMoney($estimatedCost) }}</div>
            <p class="text-muted mb-0">{{ __('Somente a meta mensal é exibida nesta página.') }}</p>
        </div>
    </div>
</section>
@endsection
