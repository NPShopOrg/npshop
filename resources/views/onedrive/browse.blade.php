@extends('layouts.admin')

@section('page-title')
    {{ __('Navegar OneDrive') }}
@endsection

@section('breadcrumb')
    <li class="breadcrumb-item"><a href="{{ route('dashboard') }}">{{ __('Home') }}</a></li>
    <li class="breadcrumb-item"><a href="{{ route('settings.index') }}">{{ __('Settings') }}</a></li>
    <li class="breadcrumb-item">{{ __('OneDrive') }}</li>
@endsection

@section('content')
<div class="row">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">
                    <i class="fab fa-microsoft me-2 text-primary"></i>
                    @if($currentFolder)
                        {{ $currentFolder['name'] }}
                    @else
                        {{ __('Raiz do OneDrive') }}
                    @endif
                </h5>
                <button type="button" class="btn btn-success btn-sm" onclick="scanCurrentFolder()">
                    <i class="fas fa-search me-1"></i> {{ __('Escanear esta Pasta') }}
                </button>
            </div>
            <div class="card-body">
                <nav aria-label="breadcrumb">
                  <ol class="breadcrumb bg-light p-2 rounded">
                    <li class="breadcrumb-item"><a href="{{ route('onedrive.folders.browse', ['parentId' => 'root']) }}">{{ __('Raiz') }}</a></li>
                    @if($currentFolder && isset($currentFolder['parentReference']['id']))
                        <li class="breadcrumb-item active">{{ $currentFolder['name'] }}</li>
                    @endif
                  </ol>
                </nav>

                <div class="table-responsive">
                    <table class="table table-hover align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>{{ __('Nome') }}</th>
                                <th class="text-end">{{ __('Ações') }}</th>
                            </tr>
                        </thead>
                        <tbody id="folderList">
                            <tr>
                                <td colspan="2" class="text-center py-4">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">{{ __('Carregando...') }}</span>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('script-page')
    <script>
        // Use var/let or IIFE to prevent 'Identifier has already been declared' if script re-runs
        var parentId = @json($parentId);

        async function loadFolders() {
            try {
                const resp = await fetch(`{{ route('onedrive.folders.list') }}?parentId=${encodeURIComponent(parentId)}`);

                if (!resp.ok) {
                    throw new Error('HTTP ' + resp.status);
                }

                // Check for HTML response (Session expired or Error page)
                const contentType = resp.headers.get('content-type');
                if (contentType && contentType.includes('text/html')) {
                    throw new Error('Sessão expirada ou erro de servidor. Recarregue a página.');
                }

                const data = await resp.json();

                if (data.error) {
                    toastr.error(
                        'Erro ao carregar pastas: ' +
                        (data.details?.error?.message || data.error)
                    );
                    return;
                }

                // ✅ NORMALIZAÇÃO DEFENSIVA
                const files = Array.isArray(data.files) ? data.files : [];

                const tbody = document.getElementById('folderList');
                tbody.innerHTML = '';

                if (files.length === 0) {
                    tbody.innerHTML =
                        '<tr><td colspan="2" class="text-center text-muted">Nenhuma subpasta encontrada.</td></tr>';
                    return;
                }

                files.forEach(f => {
                    if (!f?.id || !f?.name) return;

                    const row = document.createElement('tr');
                    row.innerHTML = `
                        <td>
                            <i class="fas fa-folder me-2 text-warning"></i>
                            <a href="{{ route('onedrive.folders.browse') }}?parentId=${encodeURIComponent(f.id)}">
                                ${f.name}
                            </a>
                        </td>
                        <td class="text-end">
                            <button
                                class="btn btn-sm btn-outline-primary btn-scan-folder"
                                data-folder-id="${f.id}"
                                data-folder-name="${f.name.replace(/"/g, '&quot;')}"
                            >
                                Escanear
                            </button>
                        </td>
                    `;

                    tbody.appendChild(row);
                });

            } catch (e) {
                console.error('[OneDrive browse] loadFolders failed:', e);
                toastr.error(e.message || 'Erro de conexão ao carregar OneDrive.');
            }
        }

        async function scanFolder(id, name) {
            if (!id) return;

            const result = await Swal.fire({
                title: 'Confirmar scan',
                html: `
                    Deseja escanear a pasta:<br>
                    <strong>${name}</strong><br><br>
                    <small>Isso pode levar alguns minutos.</small>
                `,
                icon: 'question',
                showCancelButton: true,
                confirmButtonText: 'Sim, escanear',
                cancelButtonText: 'Cancelar',
                confirmButtonColor: '#28a745',
                cancelButtonColor: '#6c757d',
                reverseButtons: true
            });

            if (!result.isConfirmed) return;

            toastr.info('Iniciando scan do OneDrive…');

            try {
                const resp = await fetch('{{ route('onedrive.process.folder') }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ folder_path: id }) // Controller expects 'folder_path'
                });

                // Check for HTML response FIRST
                const contentType = resp.headers.get('content-type');
                if (contentType && contentType.includes('text/html')) {
                    // It's likely an error page or redirect (login)
                    const text = await resp.text();
                    console.error('[OneDrive] Received HTML response:', text.substring(0, 200) + '...');
                    throw new Error('Recebido HTML inesperado (Sessão expirada?). Verifique o console ou recarregue.');
                }

                const res = await resp.json();

                if (!resp.ok) {
                    console.error('[OneDrive] Backend error', {
                        status: resp.status,
                        body: res
                    });

                    throw new Error(
                        res.message ||
                        `Erro HTTP ${resp.status} ao iniciar scan`
                    );
                }

                toastr.success(res.message || 'Scan iniciado com sucesso');

                if (res.job_id && window.NPS?.startOrResumePolling) {
                    window.NPS.startOrResumePolling(res.job_id);
                }

            } catch (e) {
                console.error('[OneDrive browse] scanFolder failed:', e);
                toastr.error(e.message || 'Erro ao iniciar o scan do OneDrive.');
            }

        }

        function scanCurrentFolder() {
            scanFolder(
                parentId,
                @json($currentFolder['name'] ?? 'Raiz')
            );
        }

        document.addEventListener('click', function (e) {
            const btn = e.target.closest('.btn-scan-folder');
            if (!btn) return;

            const folderId = btn.dataset.folderId;
            const folderName = btn.dataset.folderName || 'Pasta';

            console.debug('[OneDrive] Scan click:', folderId, folderName);

            scanFolder(folderId, folderName);
        });

        document.addEventListener('DOMContentLoaded', loadFolders);
    </script>
@endpush
