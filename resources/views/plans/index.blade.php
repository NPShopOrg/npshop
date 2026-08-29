@php
    $logo = url('assets/logo.png');
@endphp
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    @include('partials.analytics.gtag')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>NPShop - {{ __('Conheça nossas formas de apoio') }}</title>
    <link rel="icon" type="image/png" href="{{ $logo }}">

    <!-- Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">

    <style>
        :root {
            --primary: #6366f1;
            --primary-dark: #4f46e5;
            --secondary: #a855f7;
            --accent: #f43f5e;
            --glass: rgba(255, 255, 255, 0.08);
            --glass-border: rgba(255, 255, 255, 0.12);
            --toad: #ec4899;
            --yoshi: #22c55e;
            --mario: #ef4444;
            --star: #eab308;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            background: radial-gradient(circle at top left, #1e1b4b 0%, #0f172a 100%);
            color: #f8fafc;
            min-height: 100vh;
            margin: 0;
            padding: 40px 20px;
            overflow-x: hidden;
        }

        .ambient-orb {
            position: absolute;
            width: 600px;
            height: 600px;
            filter: blur(100px);
            z-index: -1;
            opacity: 0.2;
            border-radius: 50%;
        }
        .orb-1 { background: var(--primary); top: -200px; left: -200px; }
        .orb-2 { background: var(--secondary); bottom: -200px; right: 20%; }

        .container-custom {
            max-width: 1200px;
            margin: 0 auto;
        }

        .hero-section {
            text-align: center;
            padding: 60px 0;
            animation: fadeInDown 0.8s ease-out;
        }

        @keyframes fadeInDown {
            from { opacity: 0; transform: translateY(-20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        h1 {
            font-weight: 800;
            font-size: 3.5rem;
            letter-spacing: -2px;
            margin-bottom: 20px;
            background: linear-gradient(135deg, #fff 0%, #94a3b8 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .hero-desc {
            font-size: 1.25rem;
            color: #94a3b8;
            max-width: 800px;
            margin: 0 auto 40px;
            line-height: 1.6;
        }

        /* Comparison Table */
        .comparison-container {
            background: var(--glass);
            backdrop-filter: blur(20px);
            -webkit-backdrop-filter: blur(20px);
            border: 1px solid var(--glass-border);
            border-radius: 32px;
            padding: 40px;
            margin-bottom: 80px;
            overflow-x: auto;
        }

        .table {
            color: white;
            border-color: var(--glass-border);
            margin-bottom: 0;
        }

        .table th {
            border-top: none;
            padding: 30px 20px;
            font-size: 1.2rem;
            font-weight: 800;
            text-align: center;
            vertical-align: middle;
        }

        .table td {
            padding: 20px;
            text-align: center;
            vertical-align: middle;
            border-color: var(--glass-border);
            font-weight: 500;
            color: #cbd5e1;
        }

        .feature-name {
            text-align: left !important;
            font-weight: 700 !important;
            color: #fff !important;
            width: 30%;
        }

        .check-icon { color: var(--yoshi); font-size: 1.2rem; }
        .times-icon { color: var(--mario); font-size: 1.2rem; }

        .plan-header-icon {
            font-size: 2.5rem;
            display: block;
            margin-bottom: 10px;
        }

        /* Cards for Mobile */
        .plan-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
            gap: 25px;
            margin-bottom: 60px;
        }

        .plan-card {
            background: var(--glass);
            border: 1px solid var(--glass-border);
            border-radius: 24px;
            padding: 35px;
            transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        }

        .plan-card:hover {
            transform: translateY(-10px);
            border-color: rgba(255,255,255,0.2);
            background: rgba(255,255,255,0.05);
        }

        .plan-card.featured {
            border-color: var(--primary);
            background: rgba(99, 102, 241, 0.1);
        }

        .btn-subscribe {
            display: inline-block;
            width: 100%;
            padding: 15px;
            border-radius: 14px;
            font-weight: 700;
            text-transform: uppercase;
            text-decoration: none;
            transition: all 0.3s;
            margin-top: 20px;
            text-align: center;
        }

        .btn-free { background: rgba(255,255,255,0.1); color: white; border: 1px solid var(--glass-border); }
        .btn-paid { background: linear-gradient(135deg, var(--primary), var(--primary-dark)); color: white; border: none; }

        .btn-subscribe:hover {
            transform: scale(1.02);
            filter: brightness(1.1);
            color: white;
        }

        /* Detailed Section */
        .detail-section {
            padding: 80px 0;
            border-top: 1px solid var(--glass-border);
        }

        .detail-row {
            display: flex;
            align-items: center;
            gap: 60px;
            margin-bottom: 100px;
        }

        .detail-row:nth-child(even) { flex-direction: row-reverse; }

        .detail-img {
            flex: 1;
            background: var(--glass);
            border-radius: 32px;
            padding: 40px;
            border: 1px solid var(--glass-border);
            text-align: center;
        }

        .detail-img i {
            font-size: 8rem;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .detail-content { flex: 1; }

        .detail-content h2 {
            font-weight: 800;
            font-size: 2.5rem;
            margin-bottom: 25px;
        }

        .detail-content p {
            font-size: 1.1rem;
            color: #94a3b8;
            line-height: 1.8;
            margin-bottom: 30px;
        }

        .feature-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: rgba(255,255,255,0.05);
            border: 1px solid var(--glass-border);
            padding: 8px 16px;
            border-radius: 100px;
            font-size: 0.9rem;
            font-weight: 600;
            margin-right: 10px;
            margin-bottom: 10px;
        }

        .footer {
            text-align: center;
            padding: 60px 0;
            color: #64748b;
            border-top: 1px solid var(--glass-border);
        }

        @media (max-width: 991px) {
            .detail-row { flex-direction: column !important; gap: 40px; }
            h1 { font-size: 2.5rem; }
        }
    </style>
</head>
<body>
    <div class="ambient-orb orb-1"></div>
    <div class="ambient-orb orb-2"></div>

    <div class="container-custom">
        <div class="hero-section">
            <img src="{{ $logo }}" alt="NPShop" width="80" class="mb-4">
            <h1>{{ __('Escolha como apoiar a NPShop') }}</h1>
            <p class="hero-desc">{{ __('Esta página apresenta formas de contribuição para sustentar a NPShop. Não representa venda de download, promessa de suporte individual ou inclusão imediata de jogos no catálogo.') }}</p>
        </div>

        <!-- Comparison Table -->
        <div class="comparison-container d-none d-lg-block">
            <table class="table">
                <thead>
                    <tr>
                        <th class="feature-name">{{ __('Funcionalidades') }}</th>
                        <th>
                            <span class="plan-header-icon">🍄</span>
                            <span class="color-toad">{{ __('Plano Toad') }}</span>
                        </th>
                        <th>
                            <span class="plan-header-icon">🦖</span>
                            <span class="color-yoshi">{{ __('Plano Yoshi') }}</span>
                        </th>
                        <th>
                            <span class="plan-header-icon">👨‍🔧</span>
                            <span class="color-mario">{{ __('Plano Mario') }}</span>
                        </th>
                        <th>
                            <span class="plan-header-icon">⭐</span>
                            <span class="color-star">{{ __('Super Star') }}</span>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td class="feature-name">{{ __('Formato') }}</td>
                        <td>{{ __('Uso livre') }}</td>
                        <td>{{ __('Contribuição anual') }}</td>
                        <td>{{ __('Contribuição anual') }}</td>
                        <td>{{ __('Contribuição anual') }}</td>
                    </tr>
                    <tr>
                        <td class="feature-name">{{ __('Perfil sugerido') }}</td>
                        <td>{{ __('Conhecer a plataforma') }}</td>
                        <td>{{ __('Apoio essencial') }}</td>
                        <td>{{ __('Apoio recorrente') }}</td>
                        <td>{{ __('Apoio mantenedor') }}</td>
                    </tr>
                    <tr>
                        <td class="feature-name">{{ __('O que representa') }}</td>
                        <td>{{ __('Sem contribuição') }}</td>
                        <td>{{ __('Apoio à continuidade') }}</td>
                        <td>{{ __('Apoio à operação') }}</td>
                        <td>{{ __('Apoio reforçado') }}</td>
                    </tr>
                    <tr>
                        <td class="feature-name">{{ __('Reconhecimento') }}</td>
                        <td>{{ __('Comunidade') }}</td>
                        <td>{{ __('Nível Toad') }}</td>
                        <td>{{ __('Nível Yoshi') }}</td>
                        <td>{{ __('Nível Super Star') }}</td>
                    </tr>
                    <tr>
                        <td class="feature-name">{{ __('Cobrança automática') }}</td>
                        <td>{{ __('Não') }}</td>
                        <td>{{ __('Não') }}</td>
                        <td>{{ __('Não') }}</td>
                        <td>{{ __('Não') }}</td>
                    </tr>
                    <tr>
                        <td class="feature-name">{{ __('Investimento') }}</td>
                        <td>{{ __('Totalmente Grátis') }}</td>
                        <td>{{ __('19,90 coins / ano') }}</td>
                        <td>{{ __('49,90 coins / ano') }}</td>
                        <td>{{ __('99,90 coins / ano') }}</td>
                    </tr>
                    <tr>
                        <td class="feature-name"></td>
                        <td><a href="{{ route('home') }}" class="btn-subscribe btn-free">{{ __('Usar Agora') }}</a></td>
                        <td><a href="{{ route('donate.public') }}" class="btn-subscribe btn-paid">{{ __('Contribuir') }}</a></td>
                        <td><a href="{{ route('donate.public') }}" class="btn-subscribe btn-paid">{{ __('Contribuir') }}</a></td>
                        <td><a href="{{ route('donate.public') }}" class="btn-subscribe btn-paid">{{ __('Contribuir') }}</a></td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Detail Sections -->
        <div class="detail-section">
            <div class="detail-row">
                <div class="detail-img">
                    <i class="fas fa-hand-holding-heart"></i>
                </div>
                <div class="detail-content">
                    <div class="feature-pill"><i class="fas fa-heart"></i> {{ __('Apoio real') }}</div>
                    <h2>{{ __('Contribuição para manter a NPShop') }}</h2>
                    <p>{{ __('Os valores desta página existem para sustentar operação, manutenção, armazenamento, organização da plataforma e evolução do projeto. Eles não representam compra de download nem promessa de atendimento individual.') }}</p>
                    <div class="d-flex flex-wrap">
                        <span class="feature-pill">{{ __('Comunidade') }}</span>
                        <span class="feature-pill">{{ __('Continuidade') }}</span>
                        <span class="feature-pill">{{ __('Custo real') }}</span>
                    </div>
                </div>
            </div>

            <div class="detail-row">
                <div class="detail-img">
                    <i class="fas fa-users"></i>
                </div>
                <div class="detail-content">
                    <div class="feature-pill"><i class="fas fa-eye"></i> {{ __('Transparência') }}</div>
                    <h2>{{ __('Contribuição, não venda de catálogo') }}</h2>
                    <p>{{ __('O objetivo aqui é apoio comunitário. No momento, criação de catálogo, inclusão de jogos e registros ligados a downloads funcionam apenas como referência informativa, sem garantia de processamento imediato.') }}</p>
                    <div class="d-flex flex-wrap">
                        <span class="feature-pill">{{ __('Sem lucro') }}</span>
                        <span class="feature-pill">{{ __('Reinvestimento') }}</span>
                        <span class="feature-pill">{{ __('Comunidade') }}</span>
                    </div>
                </div>
            </div>

            <div class="detail-row">
                <div class="detail-img">
                    <i class="fas fa-shield-alt"></i>
                </div>
                <div class="detail-content">
                    <div class="feature-pill"><i class="fas fa-calendar-check"></i> {{ __('Sem surpresa') }}</div>
                    <h2>{{ __('Apoio simples e seguro') }}</h2>
                    <p>{{ __('Você escolhe contribuir de forma anual ou mensal, com pagamento processado por Mercado Pago ou Stripe conforme disponibilidade. O foco é apoio à plataforma, com controle claro sobre a cobrança.') }}</p>
                    <div class="d-flex flex-wrap">
                        <span class="feature-pill">{{ __('Pagamento seguro') }}</span>
                        <span class="feature-pill">{{ __('Anual ou mensal') }}</span>
                        <span class="feature-pill">{{ __('Controle total') }}</span>
                    </div>
                </div>
            </div>
        </div>

        <div class="text-center mb-5">
            <h2 class="fw-bold fs-1 mb-4">{{ __('Quer apoiar a NPShop?') }}</h2>
            <div class="d-flex justify-content-center gap-3">
                <a href="{{ route('donate.public') }}" class="btn btn-primary btn-lg px-5 py-3 rounded-pill fw-bold">{{ __('Ver formas de apoio') }}</a>
                <a href="{{ route('home') }}" class="btn btn-outline-light btn-lg px-5 py-3 rounded-pill fw-bold">{{ __('Voltar ao Início') }}</a>
            </div>
        </div>

        <div class="footer">
            <p>&copy; 2023 - 2026 NPShop. {{ __('Todos os direitos reservados.') }} {{ __('Feito com') }} <i class="fas fa-heart text-danger"></i> {{ __('pela comunidade.') }}</p>
        </div>
    </div>
</body>
</html>

