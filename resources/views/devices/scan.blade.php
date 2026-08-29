@extends('layouts.admin')

@section('page-title')
    {{ __('Escanear QR Code') }}
@endsection

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Home') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('devices.index') }}">{{ __('Dispositivos') }}</a></li>
    <li class="breadcrumb-item active">{{ __('Escanear') }}</li>
@endsection

@section('content')
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <div class="card shadow-sm border-0">
            <div class="card-header bg-transparent border-0 pt-4 pb-0 text-center">
                <i class="fas fa-qrcode fa-3x text-primary mb-2"></i>
                <h5 class="card-title fw-bold">{{ __('Vincular Console') }}</h5>
                <p class="text-muted small">{{ __('Aponte a câmera para o QR Code exibido no seu Nintendo Switch') }}</p>
            </div>
            <div class="card-body p-4">
                <div id="reader" style="width: 100%; min-height: 300px; background: #f8f9fa; border-radius: 8px; overflow: hidden;"></div>
                
                <div id="scan-result" class="d-none mt-3">
                    <div class="alert alert-success d-flex align-items-center" role="alert">
                        <div class="spinner-border spinner-border-sm me-2" role="status"></div>
                        <div>
                            <strong>{{ __('Código detectado!') }}</strong> {{ __('Processando vinculação...') }}
                        </div>
                    </div>
                </div>

                <div class="mt-4 text-center">
                    <a href="{{ route('device.form') }}" class="btn btn-outline-secondary btn-sm">
                        {{ __('Digitar código manualmente') }}
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('script-page')
<script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        const html5QrCode = new Html5Qrcode("reader");
        const readerElement = document.getElementById('reader');
        const startBtn = document.createElement('button');
        
        // Configura UI inicial (Botão de iniciar)
        startBtn.className = 'btn btn-primary btn-lg w-100 mb-3';
        startBtn.innerHTML = '<i class="fas fa-camera me-2"></i> {{ __('Abrir Câmera') }}';
        startBtn.onclick = startScanning;
        
        // Insere botão antes do reader (que estará vazio inicialmente)
        readerElement.parentNode.insertBefore(startBtn, readerElement);

        function startScanning() {
            startBtn.disabled = true;
            startBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> {{ __('Carregando...') }}';

            const config = { fps: 10, qrbox: { width: 250, height: 250 } };
            
            // Preferência pela câmera traseira
            const cameraConfig = { facingMode: "environment" };

            html5QrCode.start(
                cameraConfig, 
                config, 
                onScanSuccess, 
                onScanFailure
            ).then(() => {
                // Sucesso ao iniciar
                startBtn.classList.add('d-none'); // Esconde botão
            }).catch(err => {
                // Erro ao iniciar (ex: Permissão negada)
                console.error("Erro ao iniciar câmera", err);
                startBtn.classList.remove('btn-primary');
                startBtn.classList.add('btn-danger');
                startBtn.disabled = false;
                startBtn.innerHTML = '<i class="fas fa-exclamation-triangle me-2"></i> {{ __('Erro: Permita o acesso à câmera') }}';
                toastr.error('{{ __('Não foi possível acessar a câmera. Verifique as permissões do navegador.') }}');
            });
        }

        const onScanSuccess = (decodedText, decodedResult) => {
            // Stop scanning
            html5QrCode.stop().then(() => {
                 // Show processing
                document.getElementById('scan-result').classList.remove('d-none');
                readerElement.classList.add('d-none'); // Esconde video
            }).catch(err => console.log("Failed to stop", err));

            console.log(`Code matched = ${decodedText}`, decodedResult);

            // Som de sucesso (opcional, vibração funciona melhor em mobile)
            if (navigator.vibrate) navigator.vibrate(200);

            try {
                // Try to extract 'code' param from URL
                let url = new URL(decodedText);
                let code = url.searchParams.get("code");
                
                if (code) {
                    window.location.href = "{{ route('device.qrauth') }}?code=" + code;
                } else {
                     window.location.href = "{{ route('device.qrauth') }}?code=" + encodeURIComponent(decodedText);
                }
            } catch (e) {
                window.location.href = "{{ route('device.qrauth') }}?code=" + encodeURIComponent(decodedText);
            }
        };

        const onScanFailure = (error) => {
            // Apenas loga ou ignora erros frame a frame
            // console.warn(`Code scan error = ${error}`);
        };
    });
</script>
@endpush
