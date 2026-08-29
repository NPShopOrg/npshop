@php
    $attachment = is_array($attachment ?? null) ? $attachment : [];
    $attachmentName = trim((string) ($attachment['original_name'] ?? $attachment['name'] ?? 'Anexo'));
    $attachmentUrl = trim((string) ($attachment['url'] ?? ''));
    $attachmentMime = strtolower(trim((string) ($attachment['mime_type'] ?? '')));
    $attachmentSize = (int) ($attachment['size'] ?? 0);
    $isImage = !empty($attachment['is_previewable_image']) || str_starts_with($attachmentMime, 'image/');
    $isPdf = !empty($attachment['is_pdf']) || $attachmentMime === 'application/pdf';
    $sizeLabel = '-';

    if ($attachmentSize > 0) {
        if ($attachmentSize >= 1048576) {
            $sizeLabel = number_format($attachmentSize / 1048576, 2, ',', '.') . ' MB';
        } elseif ($attachmentSize >= 1024) {
            $sizeLabel = number_format($attachmentSize / 1024, 1, ',', '.') . ' KB';
        } else {
            $sizeLabel = $attachmentSize . ' B';
        }
    }
@endphp

@if($attachmentUrl !== '')
    <div class="ticket-attachment-card">
        <div class="ticket-attachment-header">
            <div class="ticket-attachment-title">{{ $label ?? __('Anexo') }}</div>
            <div class="ticket-attachment-meta">{{ $attachmentName }} @if($sizeLabel !== '-') • {{ $sizeLabel }} @endif</div>
        </div>

        @if($isImage)
            <a href="{{ $attachmentUrl }}" target="_blank" rel="noopener noreferrer" class="ticket-attachment-preview-link">
                <img src="{{ $attachmentUrl }}" alt="{{ $attachmentName }}" class="ticket-attachment-image" loading="lazy">
            </a>
        @elseif($isPdf)
            <div class="ticket-attachment-pdf-wrap">
                <iframe
                    title="{{ $attachmentName }}"
                    src="{{ $attachmentUrl }}#toolbar=0"
                    class="ticket-attachment-pdf"
                    loading="lazy"
                ></iframe>
            </div>
        @endif

        <div class="ticket-attachment-actions">
            <a href="{{ $attachmentUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">{{ __('Abrir') }}</a>
            <a href="{{ $attachmentUrl }}" download="{{ $attachmentName }}" class="btn btn-sm btn-outline-secondary">{{ __('Baixar') }}</a>
        </div>
    </div>
@endif
