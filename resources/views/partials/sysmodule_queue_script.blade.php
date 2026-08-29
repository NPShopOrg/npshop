@php
    $sysmoduleQueueEndpoint = $sysmoduleQueueEndpoint ?? route('consoles.sysmodule.install.queue');
    $sysmoduleQueueFallbackIcon = asset('images/switch.png');
    $sysmoduleQueueDevices = collect($sysmoduleQueueDevices ?? [])->map(function ($item) use ($sysmoduleQueueFallbackIcon) {
        if (is_array($item)) {
            $name = trim((string) ($item['name'] ?? $item['label'] ?? $item['console_name'] ?? $item['device_id'] ?? ''));
            return [
                'device_id' => (string) ($item['device_id'] ?? ''),
                'label' => $name !== '' ? $name : (string) ($item['device_id'] ?? ''),
                'name' => $name,
                'icon' => trim((string) ($item['icon'] ?? $item['icon_url'] ?? '')) ?: $sysmoduleQueueFallbackIcon,
                'model' => trim((string) ($item['model'] ?? $item['switch_model'] ?? '')),
            ];
        }

        $name = trim((string) ($item->console_name ?? ''));
        return [
            'device_id' => (string) ($item->device_id ?? ''),
            'label' => $name !== '' ? $name : (string) ($item->device_id ?? ''),
            'name' => $name !== '' ? $name : (string) ($item->device_id ?? ''),
            'icon' => trim((string) ($item->icon ?? $item->icon_url ?? '')) ?: $sysmoduleQueueFallbackIcon,
            'model' => trim((string) ($item->switch_model ?? '')),
        ];
    })->filter(fn ($item) => trim((string) ($item['device_id'] ?? '')) !== '')->values()->all();
@endphp

@once
<div class="modal fade nps-console-pick-modal" id="npsConsolePickModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-controller me-2"></i>{{ __('Escolha o console') }}</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="{{ __('Fechar') }}"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3" id="npsConsolePickSubtitle">{{ __('Para qual console enviar este jogo?') }}</p>
                <div class="nps-console-pick-grid" id="npsConsolePickGrid"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">{{ __('Cancelar') }}</button>
                <button type="button" class="btn btn-gradient" id="npsConsolePickConfirm" disabled>
                    <i class="bi bi-cloud-arrow-down me-1"></i>{{ __('Adicionar à fila') }}
                </button>
            </div>
        </div>
    </div>
</div>
<style>
    .nps-console-pick-grid { display: grid; gap: 10px; max-height: 360px; overflow: auto; padding-right: 2px; }
    .nps-console-pick-card { display: flex; align-items: center; gap: 12px; width: 100%; text-align: left;
        border: 1.5px solid var(--bs-border-color, #e2e8f0); border-radius: 14px; padding: 10px 12px;
        background: var(--bs-body-bg, #fff); cursor: pointer; transition: border-color .12s, background .12s, box-shadow .12s; }
    .nps-console-pick-card:hover { border-color: #6ea8fe; background: rgba(110,168,254,.08); }
    .nps-console-pick-card.selected { border-color: #2f6df6; background: rgba(47,109,246,.12); box-shadow: 0 0 0 2px rgba(47,109,246,.18); }
    .nps-console-pick-card img { width: 54px; height: 54px; border-radius: 12px; object-fit: cover; flex-shrink: 0;
        border: 1px solid rgba(0,0,0,.08); background: #e2e8f0; }
    .nps-console-pick-meta { min-width: 0; display: grid; gap: 2px; flex: 1; }
    .nps-console-pick-meta strong { font-size: .95rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .nps-console-pick-meta small { color: #64748b; font-size: .74rem; font-family: monospace; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .nps-console-pick-check { color: #2f6df6; font-size: 1.25rem; opacity: 0; transition: opacity .12s; flex-shrink: 0; }
    .nps-console-pick-card.selected .nps-console-pick-check { opacity: 1; }
    body[data-theme="dark"] .nps-console-pick-card { background: #1f2630; border-color: #353c47; }
    body[data-theme="dark"] .nps-console-pick-card:hover { background: rgba(110,168,254,.12); }
    body[data-theme="dark"] .nps-console-pick-meta small { color: #94a3b8; }
</style>
@endonce

@push('script-page')
<script>
    (function () {
        if (window.__npsSysmoduleQueueBound) {
            return;
        }
        window.__npsSysmoduleQueueBound = true;

        const endpoint = @json($sysmoduleQueueEndpoint);
        const devices = @json($sysmoduleQueueDevices);
        const csrf = @json(csrf_token());
        const fallbackIcon = @json($sysmoduleQueueFallbackIcon);

        const notify = (title, text, icon = 'info') => {
            if (typeof Swal !== 'undefined') {
                Swal.fire({ title, text, icon, timer: icon === 'success' ? 1800 : undefined, showConfirmButton: icon !== 'success' });
                return;
            }
            alert(text || title);
        };

        const escapeHtml = (value) => String(value || '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');

        // Bootstrap modal picker (preferred): native to the site, with console art.
        const pickViaBootstrap = (title) => new Promise((resolve) => {
            const modalEl = document.getElementById('npsConsolePickModal');
            const grid = document.getElementById('npsConsolePickGrid');
            const confirmBtn = document.getElementById('npsConsolePickConfirm');
            const subtitle = document.getElementById('npsConsolePickSubtitle');
            if (!modalEl || !grid || !confirmBtn || !(window.bootstrap && window.bootstrap.Modal)) {
                resolve(undefined); // signal: fall back to Swal/prompt
                return;
            }
            if (subtitle && title) {
                subtitle.textContent = `Para qual console enviar "${title}"?`;
            }
            grid.innerHTML = devices.map((item) => {
                const safeName = escapeHtml(item.name || item.label || item.device_id);
                const safeDeviceId = escapeHtml(item.device_id);
                const safeModel = escapeHtml(item.model || '');
                const safeIcon = escapeHtml(item.icon || fallbackIcon);
                return `
                    <button type="button" class="nps-console-pick-card" data-device="${safeDeviceId}">
                        <img src="${safeIcon}" alt="${safeName}" onerror="this.onerror=null;this.src='${fallbackIcon}';">
                        <span class="nps-console-pick-meta">
                            <strong>${safeName}</strong>
                            <small>${safeModel ? safeModel + ' · ' : ''}${safeDeviceId}</small>
                        </span>
                        <i class="bi bi-check-circle-fill nps-console-pick-check"></i>
                    </button>`;
            }).join('');

            let selected = null;
            let settled = false;
            confirmBtn.disabled = true;
            const modal = window.bootstrap.Modal.getOrCreateInstance(modalEl);

            const onCardClick = (e) => {
                const card = e.target.closest('.nps-console-pick-card');
                if (!card) return;
                grid.querySelectorAll('.nps-console-pick-card').forEach((c) => c.classList.remove('selected'));
                card.classList.add('selected');
                selected = card.getAttribute('data-device');
                confirmBtn.disabled = false;
            };
            const onConfirm = () => { if (selected) { settled = true; modal.hide(); resolve(selected); } };
            const cleanup = () => {
                grid.removeEventListener('click', onCardClick);
                confirmBtn.removeEventListener('click', onConfirm);
                modalEl.removeEventListener('hidden.bs.modal', onHidden);
            };
            const onHidden = () => { cleanup(); if (!settled) resolve(null); };

            grid.addEventListener('click', onCardClick);
            confirmBtn.addEventListener('click', onConfirm);
            modalEl.addEventListener('hidden.bs.modal', onHidden);
            modal.show();
        });

        const pickDevice = async (title) => {
            if (!Array.isArray(devices) || devices.length === 0) {
                notify('Sem console', 'Nenhum console autorizado foi encontrado na sua conta.', 'warning');
                return null;
            }
            if (devices.length === 1) {
                return devices[0].device_id;
            }

            const viaModal = await pickViaBootstrap(title);
            if (viaModal !== undefined) {
                return viaModal; // null = cancelled, string = chosen
            }

            if (typeof Swal !== 'undefined') {
                const optionsHtml = devices.map((item) => {
                    const safeName = escapeHtml(item.name || item.label || item.device_id);
                    const safeDeviceId = escapeHtml(item.device_id);
                    const safeModel = escapeHtml(item.model || '');
                    const safeIcon = escapeHtml(item.icon || fallbackIcon);
                    return `
                        <label class="nps-queue-device-option">
                            <input type="radio" name="npsQueueDevice" value="${safeDeviceId}" />
                            <img src="${safeIcon}" alt="${safeName}" onerror="this.onerror=null;this.src='${fallbackIcon}';">
                            <span class="nps-queue-device-meta">
                                <strong>${safeName}</strong>
                                <small>${safeDeviceId}${safeModel ? ` · ${safeModel}` : ''}</small>
                            </span>
                        </label>
                    `;
                }).join('');

                const result = await Swal.fire({
                    title: 'Escolha o console',
                    html: `<div class="nps-queue-device-list">${optionsHtml}</div>`,
                    showCancelButton: true,
                    confirmButtonText: 'Adicionar',
                    cancelButtonText: 'Cancelar',
                    focusConfirm: false,
                    didOpen: () => {
                        const styleId = 'nps-queue-device-style';
                        if (!document.getElementById(styleId)) {
                            const style = document.createElement('style');
                            style.id = styleId;
                            style.textContent = `
                                .nps-queue-device-list { display: grid; gap: 8px; text-align: left; max-height: 300px; overflow: auto; padding-right: 4px; }
                                .nps-queue-device-option { display: flex; align-items: center; gap: 10px; border: 1px solid #e2e8f0; border-radius: 12px; padding: 9px 10px; cursor: pointer; }
                                .nps-queue-device-option:hover { border-color: #93c5fd; background: #eff6ff; }
                                .nps-queue-device-option input { margin: 0; }
                                .nps-queue-device-option img { width: 46px; height: 46px; border-radius: 12px; object-fit: cover; border: 1px solid #dbe2ea; flex-shrink: 0; background: #e2e8f0; }
                                .nps-queue-device-meta { min-width: 0; display: grid; gap: 1px; }
                                .nps-queue-device-meta strong { font-size: 0.92rem; color: #0f172a; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
                                .nps-queue-device-meta small { color: #64748b; font-size: 0.75rem; }
                            `;
                            document.head.appendChild(style);
                        }
                    },
                    preConfirm: () => {
                        const selected = document.querySelector('input[name="npsQueueDevice"]:checked');
                        if (!selected) {
                            Swal.showValidationMessage('Selecione um console.');
                            return null;
                        }
                        return selected.value;
                    },
                });
                return result.isConfirmed ? result.value : null;
            }

            const list = devices.map((item, idx) => `${idx + 1}. ${item.label || item.device_id} (${item.device_id})`).join('\n');
            const answer = prompt(`Escolha o número do console:\n${list}`);
            const parsed = Number(answer);
            if (!Number.isInteger(parsed) || parsed < 1 || parsed > devices.length) {
                return null;
            }

            return devices[parsed - 1].device_id;
        };

        document.addEventListener('click', async (event) => {
            const button = event.target.closest('.js-sysmodule-queue-btn');
            if (!button) {
                return;
            }

            event.preventDefault();

            if (button.disabled || button.getAttribute('aria-disabled') === 'true') {
                const reason = button.getAttribute('data-disabled-reason') || 'Disponível apenas para usuários premium.';
                notify('Ação indisponível', reason, 'warning');
                return;
            }

            const gameId = Number(button.getAttribute('data-game-id') || '0');
            if (!Number.isInteger(gameId) || gameId <= 0) {
                notify('Erro', 'Jogo inválido para envio da fila.', 'error');
                return;
            }

            const title = button.getAttribute('data-title') || 'Jogo';
            const expectedSize = Number(button.getAttribute('data-expected-size') || '0');
            const storage = button.getAttribute('data-storage') || 'sd';
            const selectedDevice = await pickDevice(title);
            if (!selectedDevice) {
                return;
            }

            button.disabled = true;
            button.dataset.originalLabel = button.innerHTML;
            button.innerHTML = '<i class="bi bi-hourglass-split me-1"></i> Enfileirando...';

            try {
                const response = await fetch(endpoint, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': csrf,
                    },
                    body: JSON.stringify({
                        device_id: selectedDevice,
                        game_id: gameId,
                        storage,
                        expected_size: Number.isFinite(expectedSize) && expectedSize > 0 ? expectedSize : undefined,
                    }),
                });

                const payload = await response.json().catch(() => ({}));
                if (!response.ok || payload.ok === false) {
                    throw new Error(payload.message || 'Não foi possível adicionar à fila.');
                }

                notify('Fila atualizada', `${title} foi adicionado à fila do console ${selectedDevice}.`, 'success');
                window.dispatchEvent(new CustomEvent('nps:sysmodule-queue-updated', {
                    detail: {
                        device_id: selectedDevice,
                        game_id: gameId,
                    },
                }));
            } catch (error) {
                notify('Falha ao enfileirar', (error && error.message) ? error.message : 'Erro inesperado.', 'error');
            } finally {
                button.disabled = false;
                button.innerHTML = button.dataset.originalLabel || '<i class="bi bi-download me-1"></i> Adicionar à fila';
            }
        });
    })();
</script>
@endpush
