@extends('layouts.admin')
@section('title', __('Autorizar Nintendo Switch'))

@section('content')
    <div class="page-narrow" style="max-width: 640px; margin: 0 auto;">
        <a href="{{ route('devices.index') }}" class="btn btn-sm btn-light border mb-3">
            <i class="fas fa-arrow-left me-1"></i>{{ __('Voltar aos consoles') }}
        </a>

        <form method="POST" action="{{ route('devices.approve.alias') }}" class="card border-0 shadow-sm">
            @csrf
            <div class="card-header text-white" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);">
                <h5 class="mb-0">
                    <i class="fas fa-gamepad me-2"></i>{{ __('Autorizar Nintendo Switch') }}
                </h5>
            </div>

            <div class="card-body">
                @if ($errors->has('user_code'))
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle me-2"></i>{{ $errors->first('user_code') }}
                    </div>
                @endif
                @if (session('ok'))
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>{{ session('ok') }}
                    </div>
                @endif

                <div class="alert alert-info">
                    <i class="fas fa-info-circle me-2"></i>
                     {{ __('No app NPShop do seu Switch, vá em') }} <strong>{{ __('Autorizar dispositivo') }}</strong> {{ __('para exibir o código.') }}
                </div>

                <label for="user_code" class="form-label fw-semibold">{{ __('Código exibido pelo console') }}</label>
                <input id="user_code"
                       name="user_code"
                       value="{{ old('user_code') }}"
                       class="form-control form-control-lg text-center"
                       placeholder="ABCD-EFGH"
                       inputmode="latin"
                       autocomplete="one-time-code"
                       autocapitalize="characters"
                       spellcheck="false"
                       required
                       maxlength="9"
                       style="letter-spacing: 2px; font-family: monospace; font-size: 1.5rem;">
                <div class="form-text text-center mt-2">
                    {{ __('Formato:') }} <strong>ABCD-EFGH</strong>
                </div>

                <div class="text-center mt-3">
                    <button type="button" id="openQrScannerBtn" class="btn btn-outline-primary">
                        <i class="fas fa-qrcode me-2"></i>{{ __('Ler QR Code') }}
                    </button>
                </div>

                <div id="inlineQrScannerWrap" class="mt-3 d-none">
                    <div id="inlineQrScanner" style="width:100%; min-height:280px; border-radius: 12px; overflow:hidden;"></div>
                    <div class="small text-muted text-center mt-2">
                        {{ __('Aponte a câmera para o QR exibido no app do console.') }}
                    </div>
                </div>
            </div>

            <div class="card-footer d-flex justify-content-end gap-2">
                <a href="{{ route('devices.index') }}" class="btn btn-secondary">{{ __('Cancelar') }}</a>
                <button class="btn btn-gradient" type="submit">
                    <i class="fas fa-check me-2"></i>{{ __('Autorizar') }}
                </button>
            </div>
        </form>
    </div>
@endsection

@push('script-page')
    <script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
    <script>
        (function () {
            const userCodeInput = document.getElementById('user_code');
            const approveForm = document.querySelector('form[action="{{ route('devices.approve.alias') }}"]');
            const openQrScannerBtn = document.getElementById('openQrScannerBtn');
            const qrWrap = document.getElementById('inlineQrScannerWrap');
            const qrReaderId = 'inlineQrScanner';
            let qrReader = null;
            let isQrRunning = false;

            function notifyError(message) {
                if (window.toastr && typeof window.toastr.error === 'function') {
                    window.toastr.error(message);
                    return;
                }
                console.error(message);
            }

            function normalizeUserCode(raw) {
                const clean = String(raw || '')
                    .toUpperCase()
                    .replace(/[^A-Z0-9]/g, '')
                    .slice(0, 8);
                if (clean.length <= 4) return clean;
                return clean.slice(0, 4) + '-' + clean.slice(4);
            }

            function setCodeValue(raw) {
                if (!userCodeInput) return;
                userCodeInput.value = normalizeUserCode(raw);
            }

            async function stopQrScanner() {
                if (!qrReader || !isQrRunning) return;
                try {
                    await qrReader.stop();
                } catch (_) {
                }
                isQrRunning = false;
            }

            async function handleQrCode(decodedText) {
                let code = '';
                try {
                    const parsed = new URL(decodedText, window.location.origin);
                    code = parsed.searchParams.get('code') || '';
                } catch (_) {
                    code = '';
                }

                if (!code) {
                    code = decodedText;
                }

                const normalizedCode = normalizeUserCode(code);
                setCodeValue(normalizedCode);
                await stopQrScanner();
                if (qrWrap) qrWrap.classList.add('d-none');
                if (openQrScannerBtn) {
                    openQrScannerBtn.disabled = false;
                    openQrScannerBtn.innerHTML = '<i class="fas fa-qrcode me-2"></i>{{ __('Ler QR Code') }}';
                }
                if (navigator.vibrate) navigator.vibrate(120);

                if (approveForm && normalizedCode.length === 9) {
                    const submitBtn = approveForm.querySelector('button[type="submit"]');
                    if (submitBtn) {
                        submitBtn.disabled = true;
                        submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>{{ __('Autorizando...') }}';
                    }
                    approveForm.submit();
                    return;
                }

                notifyError('{{ __('QR lido, mas o código parece incompleto. Complete manualmente e toque em Autorizar.') }}');
            }

            async function startQrScanner() {
                if (!window.Html5Qrcode) {
                    notifyError('{{ __('Leitor QR indisponível no momento.') }}');
                    return;
                }
                if (!qrReader) {
                    qrReader = new Html5Qrcode(qrReaderId);
                }
                if (isQrRunning) return;

                if (qrWrap) qrWrap.classList.remove('d-none');
                if (openQrScannerBtn) {
                    openQrScannerBtn.disabled = true;
                    openQrScannerBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>{{ __('Abrindo câmera...') }}';
                }

                try {
                    await qrReader.start(
                        {facingMode: 'environment'},
                        {fps: 10, qrbox: {width: 240, height: 240}},
                        function (decodedText) {
                            handleQrCode(decodedText);
                        },
                        function () {
                        }
                    );
                    isQrRunning = true;
                    if (openQrScannerBtn) {
                        openQrScannerBtn.disabled = false;
                        openQrScannerBtn.innerHTML = '<i class="fas fa-camera-slash me-2"></i>{{ __('Parar leitor QR') }}';
                    }
                } catch (_) {
                    isQrRunning = false;
                    if (openQrScannerBtn) {
                        openQrScannerBtn.disabled = false;
                        openQrScannerBtn.innerHTML = '<i class="fas fa-qrcode me-2"></i>{{ __('Ler QR Code') }}';
                    }
                    if (qrWrap) qrWrap.classList.add('d-none');
                    notifyError('{{ __('Não foi possível acessar a câmera. Verifique as permissões do navegador.') }}');
                }
            }

            if (userCodeInput) {
                userCodeInput.addEventListener('input', function () {
                    setCodeValue(userCodeInput.value);
                });
                userCodeInput.addEventListener('blur', function () {
                    setCodeValue(userCodeInput.value);
                });
            }

            if (approveForm) {
                approveForm.addEventListener('submit', function () {
                    if (userCodeInput) {
                        setCodeValue(userCodeInput.value);
                    }
                });
            }

            if (openQrScannerBtn) {
                openQrScannerBtn.addEventListener('click', function () {
                    if (isQrRunning) {
                        stopQrScanner().then(function () {
                            if (qrWrap) qrWrap.classList.add('d-none');
                            openQrScannerBtn.innerHTML = '<i class="fas fa-qrcode me-2"></i>{{ __('Ler QR Code') }}';
                        });
                        return;
                    }
                    startQrScanner();
                });
            }
        })();
    </script>
@endpush
