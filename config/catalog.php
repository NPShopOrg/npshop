<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Teto de tamanho chunkável (staging da VPS)
    |--------------------------------------------------------------------------
    |
    | Chunkar exige stagear o NSP-fonte no disco da VPS. Acima deste teto o item
    | NÃO é chunkável por tamanho (o staging não cabe no disco) — e portanto conta
    | como SUCESSO / N-A na cobertura e na tela de gerência, NÃO como "não-chunkado".
    | Nada mais a fazer nele; não é uma lacuna.
    |
    | Ajuste conforme o disco livre da VPS (ver TorrentResourceGuard /
    | TORRENT_MIN_FREE_DISK_GB). 0 = sem teto (tudo é considerado chunkável).
    |
    | Default 32GB: acima da maior fonte JÁ chunkada com sucesso (~27GB) + a reserva
    | de disco do guard (30GB) — não rotula como N/A nada que sabidamente conseguimos
    | chunkar; só fontes realmente gigantes (compilações raras) caem como N/A.
    |
    */
    'chunkable_max_bytes' => ((int) env('CATALOG_CHUNKABLE_MAX_GB', 32)) * 1024 * 1024 * 1024,
];
