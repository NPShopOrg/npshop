@extends('layouts.admin')

@section('title', $translation->title)

@section('content')
    <style>
        .translation-detail-modal .chip-row {
            display: flex;
            flex-wrap: wrap;
            gap: .4rem;
        }

        .translation-detail-modal .chip {
            display: inline-flex;
            align-items: center;
            gap: .35rem;
            border-radius: 999px;
            padding: .35rem .6rem;
            background: #f3f7fb;
            border: 1px solid #dce7f2;
            color: #334155;
            font-size: .78rem;
            font-weight: 700;
        }

        .translation-detail-modal .detail-panel,
        .translation-detail-modal .edit-panel {
            border: 1px solid #e5ecf5;
            border-radius: 20px;
            background: #fff;
        }

        .translation-detail-modal .detail-panel h6,
        .translation-detail-modal .edit-panel h6 {
            margin-bottom: .9rem;
        }

        .translation-detail-modal .fact-list {
            display: grid;
            gap: .7rem;
        }

        .translation-detail-modal .fact-item {
            display: flex;
            justify-content: space-between;
            gap: .75rem;
            border: 1px solid #edf2f7;
            border-radius: 14px;
            padding: .7rem .85rem;
            background: #f8fafc;
        }

        .translation-detail-modal .fact-item .label {
            color: #64748b;
            font-size: .82rem;
            font-weight: 700;
        }

        .translation-detail-modal .fact-item .value {
            color: #0f172a;
            font-size: .9rem;
            font-weight: 600;
            text-align: right;
            word-break: break-word;
        }

        .translation-detail-modal .detail-copy {
            color: #475569;
        }

        .translation-detail-modal .details-box {
            border: 1px dashed #cbd5e1;
            border-radius: 14px;
            padding: .85rem;
            background: #f8fafc;
        }

        .translation-detail-modal details summary {
            cursor: pointer;
            font-weight: 700;
            color: #334155;
        }

        .translation-detail-modal .file-list {
            display: grid;
            gap: .35rem;
            margin-top: .75rem;
            color: #475569;
            font-size: .9rem;
        }

        .translation-detail-modal .file-list code {
            display: inline-block;
            max-width: 100%;
            white-space: normal;
        }
    </style>

    @php
        $meta = is_array($translation->metadata ?? null) ? $translation->metadata : [];
        $existingBuildIds = $translation->builds->pluck('build_id')->filter()->implode("\n");
        $existingBuildLabel = (string) ($translation->builds->pluck('build_label')->filter()->first() ?? '');
        $existingCompatNotes = (string) ($translation->builds->pluck('compatibility_notes')->filter()->first() ?? '');
    @endphp

    <div class="translation-detail-modal">
        <div style="max-width: 1100px; margin: 0 auto;">
            <a href="{{ url()->previous() }}" class="btn btn-sm btn-light border mb-3"><i class="bi bi-arrow-left me-1"></i> {{ __('Voltar') }}</a>

            <div class="mb-4">
                <div class="chip-row mb-2">
                    <span class="chip">{{ $translation->titleid }}</span>
                    <span class="chip">{{ $translation->visibility }}</span>
                    <span class="chip">{{ $translation->builds->count() }} BID(s)</span>
                    @if($translation->has_dubbing)
                        <span class="chip">{{ __('Dublagem') }}</span>
                    @endif
                </div>
                <h3 class="h5 fw-bold mb-1 text-truncate">{{ $translation->title }}</h3>
                <div class="text-muted small">
                    {{ $translation->description ?: __('Sem descrição cadastrada.') }}
                </div>
            </div>

            <div class="row g-3">
                <div class="col-lg-4">
                    <div class="detail-panel p-3 p-lg-4 h-100">
                        <h6 class="fw-bold">{{ __('Resumo do pacote') }}</h6>
                        <div class="fact-list">
                            <div class="fact-item">
                                <span class="label">TitleID</span>
                                <span class="value">{{ $translation->titleid }}</span>
                            </div>
                            <div class="fact-item">
                                <span class="label">{{ __('Arquivo') }}</span>
                                <span class="value">{{ $translation->archive_name }}</span>
                            </div>
                            <div class="fact-item">
                                <span class="label">{{ __('Tamanho') }}</span>
                                <span class="value">{{ number_format(((int) $translation->archive_size) / 1024 / 1024, 2, ',', '.') }} MB</span>
                            </div>
                            <div class="fact-item">
                                <span class="label">{{ __('Criado') }}</span>
                                <span class="value">{{ $translation->created_at->format('d/m/Y H:i') }}</span>
                            </div>
                            <div class="fact-item">
                                <span class="label">{{ __('Atualizado') }}</span>
                                <span class="value">{{ $translation->updated_at->format('d/m/Y H:i') }}</span>
                            </div>
                            <div class="fact-item">
                                <span class="label">SHA256</span>
                                <span class="value">{{ $translation->archive_sha256 ?: __('Nao calculado') }}</span>
                            </div>
                        </div>

                        <div class="details-box mt-3">
                            <details>
                                <summary>{{ __('Arquivos detectados') }}</summary>
                                @if(!empty($meta['roots']) || !empty($meta['sample_files']))
                                    <div class="file-list">
                                        @if(!empty($meta['roots']))
                                            <div>
                                                <div class="small text-muted mb-1">{{ __('Raizes') }}</div>
                                                <div class="d-flex flex-wrap gap-2">
                                                    @foreach($meta['roots'] as $root)
                                                        <span class="badge text-bg-light border">{{ $root }}</span>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endif
                                        @if(!empty($meta['sample_files']))
                                            <div>
                                                <div class="small text-muted mb-1">{{ __('Amostras') }}</div>
                                                @foreach($meta['sample_files'] as $file)
                                                    <code>{{ $file }}</code>
                                                @endforeach
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <p class="detail-copy mb-0 mt-2">{{ __('Nenhum arquivo de amostra foi registrado para este pacote.') }}</p>
                                @endif
                            </details>
                        </div>
                    </div>
                </div>

                <div class="col-lg-8">
                    <div class="edit-panel p-3 p-lg-4">
                        <h6 class="fw-bold">{{ $canManageTranslations ? __('Editar tradução') : __('Compatibilidade cadastrada') }}</h6>

                        @if($canManageTranslations)
                            <form action="{{ route('translations.update', $translation) }}" method="POST" class="row g-3">
                                @csrf
                                @method('PATCH')

                                <div class="col-md-8">
                                    <label class="form-label">{{ __('Título') }}</label>
                                    <input type="text" name="title" class="form-control" maxlength="120" value="{{ old('title', $translation->title) }}" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label">{{ __('Visibilidade') }}</label>
                                    <select name="visibility" class="form-select">
                                        <option value="public" @selected(old('visibility', $translation->visibility) === 'public')>{{ __('Público') }}</option>
                                        <option value="private" @selected(old('visibility', $translation->visibility) === 'private')>{{ __('Privado') }}</option>
                                    </select>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">TitleID</label>
                                    <input type="text" class="form-control" value="{{ $translation->titleid }}" disabled>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label d-block">{{ __('Variante') }}</label>
                                    <div class="form-check form-switch mt-2">
                                        <input type="checkbox" class="form-check-input" id="translations-dub-{{ $translation->id }}" name="has_dubbing" value="1" @checked(old('has_dubbing', $translation->has_dubbing))>
                                        <label class="form-check-label" for="translations-dub-{{ $translation->id }}">{{ __('Inclui dublagem') }}</label>
                                    </div>
                                </div>

                                <div class="col-12">
                                    <label class="form-label">{{ __('Descrição') }}</label>
                                    <textarea name="description" rows="3" class="form-control" maxlength="2000">{{ old('description', $translation->description) }}</textarea>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label">Build label</label>
                                    <input type="text" name="build_label" class="form-control" maxlength="120" value="{{ old('build_label', $existingBuildLabel) }}" placeholder="{{ __('Ex: v1.2.0') }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">{{ __('Notas de compatibilidade') }}</label>
                                    <input type="text" name="compat_notes" class="form-control" maxlength="800" value="{{ old('compat_notes', $existingCompatNotes) }}">
                                </div>

                                <div class="col-12">
                                    <label class="form-label">{{ __('BIDs compatíveis') }}</label>
                                    <textarea name="compatible_build_ids" rows="4" class="form-control" placeholder="{{ __('Um BID por linha') }}">{{ old('compatible_build_ids', $existingBuildIds) }}</textarea>
                                    <div class="form-text">{{ __('Use um BID por linha. O label e as notas acima serão aplicados aos BIDs listados.') }}</div>
                                </div>

                                <div class="col-12 d-flex flex-wrap justify-content-between gap-2 pt-2">
                                    <button type="submit" form="translation-delete-{{ $translation->id }}" class="btn btn-outline-danger" onclick="return confirm('Excluir esta tradução e remover o ZIP salvo?');">
                                        <i class="bi bi-trash me-1"></i> {{ __('Excluir') }}
                                    </button>
                                    <div class="d-flex gap-2">
                                        <a href="{{ url()->previous() }}" class="btn btn-light">{{ __('Cancelar') }}</a>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="bi bi-save me-1"></i> {{ __('Salvar') }}
                                        </button>
                                    </div>
                                </div>
                            </form>

                            <form id="translation-delete-{{ $translation->id }}" action="{{ route('translations.destroy', $translation) }}" method="POST" class="d-none">
                                @csrf
                                @method('DELETE')
                            </form>
                        @else
                            @if($translation->builds->isNotEmpty())
                                <div class="chip-row mb-3">
                                    @foreach($translation->builds as $build)
                                        <span class="chip">{{ $build->build_id }}</span>
                                    @endforeach
                                </div>
                            @endif
                            <p class="detail-copy mb-0">
                                {{ __('Esta tradução') }} {{ $translation->builds->isNotEmpty() ? __('também') : __('somente') }} {{ __('pode ser localizada pelo homebrew usando TitleID') }}{{ $translation->builds->isNotEmpty() ? __(' e pelos BIDs cadastrados.') : '.' }}
                            </p>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
