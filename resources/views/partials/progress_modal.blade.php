<!-- Modal de Progresso Nintendo-Like -->
<div id="progressModal" class="modal fade hidden" tabindex="-1" aria-hidden="true" style="display:none; z-index: 9999;">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 15px; overflow: hidden;">
            <div class="modal-header border-bottom-0 bg-nintendo text-white p-4">
                <div class="d-flex align-items-center gap-3 w-100">
                    <div class="spinner-border spinner-border-sm text-white-50" role="status"></div>
                    <h5 class="modal-title fw-bold m-0 flex-grow-1"
                        style="letter-spacing: 0.5px; color: white !important;">
                        {{ __('IMPORTAÇÃO') }}
                    </h5>
                    <div class="text-white small fw-bold">
                        <span id="progressCount">0</span> / <span id="progressTotal">0</span>
                    </div>
                </div>
            </div>

            <div class="modal-body p-4 bg-light">
                <!-- Custom Progress Bar (Nintendo Style) -->
                <div class="mb-4">
                    <div class="d-flex justify-content-between mb-2">
                        <div class="d-flex flex-column">
                            <span class="small fw-bold text-muted text-uppercase" style="font-size: 0.7rem;">{{ __('Status da Operação') }}</span>
                            <span id="progressStatusLabel" class="fw-bold text-dark">{{ __('Pronto para iniciar') }}</span>
                        </div>
                        <div class="text-end">
                            <div id="progressPercent" class="h4 fw-bold text-primary mb-0">0%</div>
                            <div id="progressETA" class="small text-muted italic" style="font-size: 0.75rem;">ETA:
                                --:--
                            </div>
                        </div>
                    </div>
                    <div class="nintendo-progress-container" style="height: 18px;">
                        <div id="progressBar" class="nintendo-progress-bar" style="width:0%;"></div>
                    </div>
                </div>

                <div class="row g-3 mb-2">
                    <div class="col-12">
                        <div class="bg-white rounded-3 p-3 border shadow-sm">
                            <div class="d-flex justify-content-between align-items-start">
                                <div class="flex-grow-1 overflow-hidden">
                                    <div class="small text-muted text-uppercase fw-bold mb-1" style="font-size: 10px;">
                                        {{ __('Processando Agora') }}
                                    </div>
                                    <div id="progressCurrentName" class="fw-bold text-dark text-truncate"
                                         style="font-size: 1rem;">—
                                    </div>
                                </div>
                                <div class="ps-3 text-end">
                                    <div class="small text-muted text-uppercase fw-bold mb-1" style="font-size: 10px;">
                                        {{ __('Sucesso / Erros') }}
                                    </div>
                                    <div class="d-flex gap-1 justify-content-end">
                                        <span class="badge bg-success px-2 py-1">OK: <span
                                                id="progressOk">0</span></span>
                                        <span class="badge bg-danger px-2 py-1">ERR: <span
                                                id="progressErr">0</span></span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-12">
                        <div class="bg-white rounded-3 p-3 border shadow-sm">
                            <div class="small text-muted text-uppercase fw-bold mb-1" style="font-size: 10px;">
                                {{ __('Velocidade de Processamento') }}
                            </div>
                            <div id="progressSpeed" class="fw-bold text-primary" style="font-size: 1.1rem;">-- itens/s
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Hidden log box for background data but not visible to user -->
                <div id="progressLog" class="d-none" data-_lastLogLen="0" data-_lastErrLen="0"></div>
            </div>

            <div class="modal-footer border-top-0 bg-white p-3 gap-2">
                <button id="btnCancelJob" class="btn btn-nintendo-outline fw-bold flex-grow-1">
                    <i data-feather="x-circle" class="me-1" style="width: 16px;"></i>{{ __('CANCELAR') }}
                </button>
                <button class="btn btn-light fw-bold px-4" onclick="closeProgress()">
                    {{ __('FECHAR') }}
                </button>
            </div>
        </div>
    </div>
</div>

<style>
    :root {
        --nintendo-red: #E60012;
        --nintendo-blue: #00AEEF;
        --nintendo-dark: #2D2D2D;
    }

    .bg-nintendo {
        background-color: var(--nintendo-red) !important;
    }

    .btn-nintendo-outline {
        border: 2px solid var(--nintendo-red);
        color: var(--nintendo-red);
        background: white;
        transition: all 0.2s;
    }

    .btn-nintendo-outline:hover {
        background: var(--nintendo-red);
        color: white;
    }

    /* Nintendo Progress Bar Styling */
    .nintendo-progress-container {
        height: 12px;
        background: #e9ecef;
        border-radius: 6px;
        overflow: hidden;
        position: relative;
    }

    .nintendo-progress-bar {
        height: 100%;
        background: linear-gradient(90deg, #E60012 0%, #ff4b5a 100%);
        border-radius: 6px;
        transition: width 0.4s cubic-bezier(0.1, 0.7, 1.0, 0.1);
        position: relative;
        box-shadow: 0 0 10px rgba(230, 0, 18, 0.3);
    }

    .nintendo-progress-bar::after {
        content: "";
        position: absolute;
        top: 0;
        left: 0;
        bottom: 0;
        right: 0;
        background-image: linear-gradient(
            -45deg,
            rgba(255, 255, 255, .2) 25%,
            transparent 25%,
            transparent 50%,
            rgba(255, 255, 255, .2) 50%,
            rgba(255, 255, 255, .2) 75%,
            transparent 75%,
            transparent
        );
        background-size: 50px 50px;
        animation: progress-stripes 2s linear infinite;
    }

    @keyframes progress-stripes {
        from {
            background-position: 50px 0;
        }
        to {
            background-position: 0 0;
        }
    }

    /* Nintendo Log Box Styling */
    .nintendo-log-box {
        background: #111;
        color: #00FF41; /* CRT Green */
        font-family: 'Courier New', Courier, monospace;
        font-size: 11px;
        padding: 12px;
        height: 180px;
        border-radius: 8px;
        overflow-y: auto;
        border-left: 4px solid var(--nintendo-dark);
        line-height: 1.5;
        position: relative;
    }

    .nintendo-log-box::after {
        content: "_";
        animation: blink 1s step-end infinite;
        color: #00FF41;
    }

    @keyframes blink {
        from, to {
            opacity: 1;
        }
        50% {
            opacity: 0;
        }
    }

    .nintendo-log-box::-webkit-scrollbar {
        width: 6px;
    }

    .nintendo-log-box::-webkit-scrollbar-thumb {
        background: #444;
        border-radius: 3px;
    }

    .log-success {
        color: #00FF41;
    }

    .log-error {
        color: #ff4b5a;
    }

    .log-info {
        color: #00AEEF;
    }

    #progressModal.d-flex {
        display: block !important;
        opacity: 1;
        background: rgba(0, 0, 0, 0.7);
        backdrop-filter: blur(4px);
    }

    #progressModal.hidden {
        display: none !important;
    }
</style>

<script>
    function openProgress() {
        const m = document.getElementById('progressModal');
        if (!m) return;
        m.classList.remove('hidden');
        m.classList.add('d-flex');
        m.style.setProperty('display', 'block', 'important');
        m.setAttribute('aria-hidden', 'false');
        m.focus();
    }

    function closeProgress() {
        const m = document.getElementById('progressModal');
        if (!m) return;

        // Remove foco de elementos dentro do modal antes de esconder para evitar erro de aria-hidden
        if (document.activeElement && m.contains(document.activeElement)) {
            document.activeElement.blur();
        }

        m.classList.add('hidden');
        m.classList.remove('d-flex');
        m.style.display = 'none';
        m.setAttribute('aria-hidden', 'true');

        // Bloqueia a reabertura automática nesta sessão de página
        window._npsProgressClosedByUser = true;
    }

    // ... (rest of the code)
    (function () {
        window.NPS = window.NPS || {};
        const currentUserId = Number(@json((int) optional(Auth::user())->id));
        const localJobStorageKey = `npshop:job:id:${currentUserId}`;

        const setText = (id, text) => {
            const el = document.getElementById(id);
            if (el) el.textContent = text;
        };
        window.setText = setText;

        const setBar = (percent) => {
            const el = document.getElementById('progressBar');
            if (el) el.style.width = `${Math.max(0, Math.min(100, Number(percent) || 0))}%`;
        };

        const safeNum = (v) => Number.isFinite(Number(v)) ? Number(v) : 0;
        const fmtEta = (seconds) => {
            if (!Number.isFinite(seconds) || seconds < 0) return '--:--';
            const m = Math.floor(seconds / 60);
            const s = Math.floor(seconds % 60);
            return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
        };

        if (typeof window.NPS.clearProgressUI !== 'function') {
            window.NPS.clearProgressUI = function () {
                setText('progressStatusLabel', 'Pronto para iniciar');
                setText('progressCurrentName', '—');
                setText('progressPercent', '0%');
                setText('progressCount', '0');
                setText('progressTotal', '0');
                setText('progressOk', '0');
                setText('progressErr', '0');
                setText('progressETA', 'ETA: --:--');
                setText('progressSpeed', '-- itens/s');
                setBar(0);
            };
        }

        if (typeof window.NPS.onProgressUpdate !== 'function') {
            window.NPS.onProgressUpdate = function (status) {
                const st = String(status?.status || 'running').toLowerCase();
                const rawTotal = safeNum(status?.total);
                const total = Math.max(0, rawTotal);
                const unknownTotal = rawTotal <= 0;
                const processed = Math.max(0, safeNum(status?.processed));
                const ok = Math.max(0, safeNum(status?.ok));
                const err = Math.max(0, safeNum(status?.err));
                const percent = total > 0
                    ? Math.floor((processed / total) * 100)
                    : Math.max(0, safeNum(status?.percent));

                setText('progressCount', String(processed));
                setText('progressTotal', unknownTotal ? '?' : String(total));
                setText('progressOk', String(ok));
                setText('progressErr', String(err));
                setText('progressPercent', `${percent}%`);
                setBar(percent);

                const current = status?.current
                    ? (typeof status.current === 'string'
                        ? status.current
                        : (status.current?.name || status.current?.filename || status.current?.title || 'Processando...'))
                    : 'Processando...';
                setText('progressCurrentName', current);

                let statusLabel = 'Em execução';
                if (st === 'queued' || st === 'pending') statusLabel = 'Na fila';
                if (st === 'syncing') statusLabel = 'Sincronizando';
                if (st === 'done') statusLabel = 'Concluído';
                if (st === 'failed') statusLabel = 'Falhou';
                if (st === 'canceled') statusLabel = 'Cancelado';
                setText('progressStatusLabel', statusLabel);

                const startedAt = status?.started_at ? new Date(status.started_at) : null;
                const elapsedSec = startedAt ? Math.max(1, (Date.now() - startedAt.getTime()) / 1000) : 0;
                const speed = elapsedSec > 0 ? (processed / elapsedSec) : 0;
                const etaSec = speed > 0 && total > processed ? ((total - processed) / speed) : NaN;
                setText('progressSpeed', speed > 0 ? `${speed.toFixed(2)} itens/s` : '-- itens/s');
                setText('progressETA', `ETA: ${fmtEta(etaSec)}`);

                if (['running', 'queued', 'pending', 'syncing'].includes(st) && !window._npsProgressClosedByUser) {
                    openProgress();
                }
            };
        }

        // Bind Cancel Functionality
        const btn = document.getElementById('btnCancelJob');
        if (btn) {
            btn.addEventListener('click', async () => {
                const saved = localStorage.getItem(localJobStorageKey);
                if (!saved) return toastr.info('Nenhum job em andamento.');
                const {job_id} = JSON.parse(saved);

                // Desabilita o botão durante o cancelamento
                btn.disabled = true;
                const originalContent = btn.innerHTML;
                btn.innerHTML = '<i data-feather="loader" class="me-1" style="width: 16px;"></i>CANCELANDO...';
                if (typeof feather !== 'undefined') feather.replace();

                try {
                    const r = await fetch(`/jobs/${encodeURIComponent(job_id)}/cancel`, {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            'Accept': 'application/json',
                            'Content-Type': 'application/json'
                        }
                    });

                    if (r.status === 419 || r.status === 401) {
                        toastr.error('Sessão expirada. Recarregando página em 3s...');
                        setTimeout(() => window.location.reload(), 3000);
                        return;
                    }

                    // Se der 404, o job já não existe (expirou ou terminou). Limpamos tudo.
                    if (r.status === 404) {
                         if (window.NPS && typeof window.NPS.stopPolling === 'function') {
                            window.NPS.stopPolling();
                        }
                        localStorage.removeItem(localJobStorageKey);
                        closeProgress();
                        toastr.info('Job não encontrado (já finalizado). Interface limpa.');
                        return;
                    }

                    if (!r.ok) throw new Error();

                    // Para o polling imediatamente
                    if (window.NPS && typeof window.NPS.stopPolling === 'function') {
                        window.NPS.stopPolling();
                    }

                    // Limpa o localStorage
                    localStorage.removeItem(localJobStorageKey);

                    // Atualiza a UI para refletir o cancelamento
                    setText('progressStatusLabel', 'Operação cancelada pelo usuário.');
                    setText('progressCurrentName', '—');

                    toastr.info('Job cancelado com sucesso.');

                    // Fecha o modal após 1 segundo
                    setTimeout(() => {
                        closeProgress();
                    }, 1000);

                } catch {
                    toastr.error('Não foi possível cancelar agora.');
                    // Reabilita o botão em caso de erro
                    btn.disabled = false;
                    btn.innerHTML = '<i data-feather="x-circle" class="me-1" style="width: 16px;"></i>CANCELAR';
                    if (typeof feather !== 'undefined') feather.replace();
                }
            });
        }

        // Auto-Open detail if job in progress (replaces home.blade.php logic)
        function tryOpenDetailIfRunning() {
            const saved = localStorage.getItem(localJobStorageKey);
            if (!saved) return;
            try {
                const {job_id} = JSON.parse(saved);
                if (job_id) {
                    if (window.NPS && typeof window.NPS.clearProgressUI === 'function') {
                        window.NPS.clearProgressUI();
                    }
                    if (typeof openProgress === 'function') {
                        openProgress();
                    }
                    // Start polling if not already started (handled by admin layout too, but good to be safe)
                    if (window.NPS && typeof window.NPS.startOrResumePolling === 'function') {
                        window.NPS.startOrResumePolling(job_id);
                    }
                }
            } catch {
            }
        }

        document.addEventListener('DOMContentLoaded', tryOpenDetailIfRunning);

    })();
</script>
