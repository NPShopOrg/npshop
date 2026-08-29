<script>
(function() {
    console.log('[GooglePicker] Script block starting...');

    window.GooglePickerManager = {
        apiKey: null,
        clientId: null,
        appId: null,
        oauthToken: null,

        // Estado interno
        isConfigLoaded: false,
        isApiLoaded: false,

        /**
         * Inicialização
         */
        init: async function() {
            this.isApiLoaded = false;
            console.log('[GooglePicker] Init triggered.');

            // Verifica no Blade se o usuário tem token antes de tentar qualquer coisa
            const hasGoogleAuth = @json(Auth::check() && Auth::user()->google_token);

            if (!hasGoogleAuth) {
                console.log('[GooglePicker] User not connected or not logged in.');
                return;
            }

            // 1. Carrega configurações do backend
            await this.loadConfig();

            // 2. Carrega GAPI (Google API Client Library)
            // Se já existir, aproveita; se não, injeta.
            if (typeof gapi === 'undefined') {
                await this.loadGapiScript();
            } else {
                this.loadPickerApi();
            }
        },

        loadConfig: async function() {
            try {
                // Fetch com aspas duplas pra evitar conflito de string JS/Blade
                const res = await fetch("{{ route('google.picker.config') }}", {
                    headers: { 'Accept': 'application/json' }
                });

                if (!res.ok) throw new Error('Status ' + res.status);

                const data = await res.json();
                console.log('[GooglePicker] Config loaded:', data);

                // Atualiza chaves com o que veio do servidor
                this.apiKey = data.apiKey || null;
                this.clientId = data.clientId || null;
                this.oauthToken = data.accessToken;

                // Extrair AppId do ClientId (ex: "12345-abcde..." -> "12345")
                // Isso é crítico para evitar o erro de 'origin mismatch'
                if (this.clientId) {
                    const parts = this.clientId.split('-');
                    if (parts.length > 0) {
                        this.appId = parts[0];
                    }
                }

                this.isConfigLoaded = true;

            } catch (e) {
                console.error('[GooglePicker] Config Load Error:', e);
                // Não mostramos erro pro usuário aqui pra não ser intrusivo no load da página
            }
        },

        loadGapiScript: function() {
            return new Promise((resolve) => {
                console.log('[GooglePicker] Injecting script...');
                const script = document.createElement('script');
                script.src = 'https://apis.google.com/js/api.js';
                script.onload = () => {
                    console.log('[GooglePicker] GAPI Script Loaded.');
                    this.loadPickerApi();
                    resolve();
                };
                script.onerror = (e) => console.error('[GooglePicker] GAPI Script Error:', e);
                document.body.appendChild(script);
            });
        },

        loadPickerApi: function() {
            if (typeof gapi === 'undefined') return;

            console.log('[GooglePicker] Loading picker module...');

            gapi.load('picker', {
                callback: () => {
                    console.log('[GooglePicker] Picker API ready.');
                    this.isApiLoaded = true;
                },
                onerror: () => {
                    console.error('[GooglePicker] Picker load failed.');
                }
            });
        },

        /**
         * Ação do botão
         */
        open: function() {
            console.log('[GooglePicker] Open requested.');

            // Validações de pré-requisito
            if (!this.isConfigLoaded || !this.oauthToken) {
                toastr.warning('Configuração do Google Drive não carregada ou token expirado. Tente recarregar.');
                this.init(); // Tenta recuperar estado
                return;
            }

            if (!this.apiKey || !this.clientId) {
                toastr.warning('Google Picker não configurado neste ambiente. Defina as chaves no backend.');
                return;
            }

            if (!this.isApiLoaded) {
                 toastr.info('Carregando componente do Google... aguarde um instante.');
                 this.loadPickerApi();
                 return;
            }

            this.buildPicker();
        },

        buildPicker: function() {
            try {
                const isMobile = window.matchMedia('(max-width: 768px)').matches;
                const selectableMimeTypes =
                    'application/x-nintendo-switch-package,' +
                    'application/octet-stream';

                const buildDocsView = (label, sharedDrivesOnly) => {
                    const docsView = new google.picker.DocsView()
                        .setIncludeFolders(true)
                        .setSelectFolderEnabled(false)
                        .setMode(google.picker.DocsViewMode.LIST)
                        .setMimeTypes(selectableMimeTypes);

                    if (typeof docsView.setLabel === 'function') {
                        docsView.setLabel(label);
                    }

                    if (sharedDrivesOnly && typeof docsView.setEnableDrives === 'function') {
                        docsView.setEnableDrives(true);
                    }

                    return docsView;
                };

                const myDriveView = buildDocsView('Meu Drive', false);
                const sharedDrivesView = buildDocsView('Drives compartilhados', true);

                const builder = new google.picker.PickerBuilder()
                     .enableFeature(google.picker.Feature.MULTISELECT_ENABLED)
                     .setOAuthToken(this.oauthToken)
                     .addView(myDriveView)
                     .addView(sharedDrivesView)
                     .setSelectableMimeTypes(selectableMimeTypes)
                     .setDeveloperKey(this.apiKey)
                     .setCallback(this.onPickerAction.bind(this));

                if (google.picker.Feature && google.picker.Feature.SUPPORT_DRIVES) {
                    builder.enableFeature(google.picker.Feature.SUPPORT_DRIVES);
                }

                // Configura o App ID se disponível (importante!)
                if (this.appId) {
                    console.log('[GooglePicker] Setting AppId:', this.appId);
                    builder.setAppId(this.appId);
                }

                // 📱 Ajustes MOBILE
                if (isMobile) {
                    builder.setSize(
                        Math.max(320, Math.min(window.innerWidth, 1200)),
                        Math.max(420, Math.min(window.innerHeight, 900))
                    );
                }

                const picker = builder.build();
                picker.setVisible(true);

                // Correção de Z-Index para garantir que o modal fique acima da navbar ou outros elementos
                setTimeout(() => {
                    const el = document.getElementsByClassName('picker-dialog');
                    if (el && el[0]) {
                        el[0].style.zIndex = '99999';
                        if (isMobile) {
                            el[0].style.maxWidth = '100vw';
                            el[0].style.maxHeight = '100vh';
                        }
                    }
                }, 500);

            } catch (e) {
                console.error('[GooglePicker] Build Error:', e);
                toastr.error('Erro ao abrir janela do Google: ' + e.message);
            }
        },

        onPickerAction: async function(data) {
            // Ação: Selecionou (PICKED)
            if (data.action === google.picker.Action.PICKED) {
                const files = Array.isArray(data.docs) ? data.docs : [];
                if (!files.length) return;

                const selectableFiles = files.filter((file) => {
                    const mimeType = String(file.mimeType || '').toLowerCase().trim();
                    return mimeType !== 'application/vnd.google-apps.folder';
                });

                if (!selectableFiles.length) {
                    toastr.info('Abra a pasta e selecione os arquivos internos.');
                    return;
                }

                const fileIds = selectableFiles.map(f => f.id);
                console.log('[GooglePicker] Files selected:', fileIds);
                toastr.info('Adicionando ' + selectableFiles.length + ' arquivo(s) à fila...');

                try {
                    const raw = await fetch("{{ route('google.process.files') }}", {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content
                        },
                        body: JSON.stringify({ file_ids: fileIds })
                    });

                    const res = await raw.json();
                    if (raw.ok) {
                        toastr.success('Arquivos enfileirados com sucesso!');
                        
                        // Garante que o polling inicie
                        if (res.job_id) {
                            console.log('[GooglePicker] Starting polling for Job:', res.job_id);
                            if (window.NPS && typeof window.NPS.startOrResumePolling === 'function') {
                                window.NPS.startOrResumePolling(res.job_id);
                            } else {
                                console.error('[GooglePicker] NPS.startOrResumePolling not found!');
                            }
                        }
                    } else {
                        toastr.error(res.message || 'Erro ao comunicar com o servidor.');
                    }
                } catch(e) {
                    toastr.error('Erro de conexão ao enviar arquivos.');
                }
            }
        }
    };

    // Auto-Init ao carregar DOM
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => window.GooglePickerManager.init());
    } else {
        window.GooglePickerManager.init();
    }

    // Bindings Globais para onclick HTML
    window.handleGooglePicker = () => window.GooglePickerManager.open();
    // Fallback
    window.loadPicker = () => window.GooglePickerManager.open();

})();
</script>
