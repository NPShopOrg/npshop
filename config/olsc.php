<?php

// Configuração do cloud save nativo OLSC (NSO / daemon olsc). Ver App\Http\Controllers\OlscSaveController.
return [
    // Disco onde os blobs cifrados (SEK) são guardados.
    //   'b2'    -> produção (Backblaze, via B2StorageProvider por causa do ACL).
    //   'local' -> enquanto o B2 estiver desativado; usa o disco 'local' (root storage/),
    //              então os paths "saves/olsc/..." caem em storage/saves/olsc/....
    // As linhas gravam o disco usado em saves.storage_provider, então o download/delete
    // resolvem por-linha (b2 antigo e local novo coexistem sem conflito).
    //
    // DEFAULT = 'local' PORQUE o B2 está desativado no momento (API off). Quando o B2 voltar,
    // trocar aqui pra 'b2' (ou setar OLSC_SAVE_DISK=b2 no .env, que tem prioridade).
    'save_disk' => env('OLSC_SAVE_DISK', 'local'),
];
