<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Kill-switches de subsistema
    |--------------------------------------------------------------------------
    |
    | Mesmo padrão do homebrew.install_queue_enabled: desligar NÃO apaga código,
    | só fecha os pontos de entrada. Tudo continua no repositório e volta a
    | funcionar invertendo a env.
    |
    */

    /*
     * Importação de jogos por arquivo (Google Drive / OneDrive).
     *
     * DESLIGADO em definitivo: Drive e OneDrive passaram a ser EXCLUSIVOS de
     * saves. A coleção pessoal do usuário não é mais montada por ingestão de
     * arquivo — ela vem de "adicionar à biblioteca", que grava em user_titles
     * (ver GameShareController::addToLibrary).
     *
     * ⚠️ Escopo: fecha só os gatilhos de IMPORT DE JOGO. Os wrappers de acesso a
     * arquivo do Drive/OneDrive continuam vivos de propósito — os saves na nuvem
     * dependem deles (SaveController, SaveUploadController,
     * SaveCloudVerificationService).
     */
    'game_import_enabled' => env('NPSHOP_GAME_IMPORT_ENABLED', false),

    /*
     * Entrega do catálogo para clientes Tinfoil (/index.tfl e /hobbit).
     *
     * DESLIGADA: o Tinfoil saiu do produto junto com a tela de gestão de
     * credenciais em Ajustes. O índice passa a responder vazio, com mensagem,
     * em vez de servir o catálogo.
     *
     * ⚠️ Escopo: fecha só a ENTREGA. O middleware `tinfoil.auth` NÃO é tocado —
     * ele também guarda a home (`GET /`) e todos os endpoints de download do app
     * (download.game, download.proxy, download.by_titleid...). Desligá-lo
     * derrubaria o download de todo mundo, não só do Tinfoil.
     *
     * As tabelas tinfoil_users/tinfoil_resources continuam intactas.
     */
    'tinfoil_delivery_enabled' => env('NPSHOP_TINFOIL_DELIVERY_ENABLED', false),

    /*
     * Chunk v3: geração de chunks/manifest no B2 e a entrega deles ao console
     * (install.json, chunk_manifest_url no ticket).
     *
     * ⚠️ AINDA LIGADO por padrão. Desligar isto corta o download de jogos dos
     * consoles que já estão em campo, porque o cliente por torrent ainda não
     * embarcou no NRO. Virar para false só quando o transporte por torrent
     * estiver publicado.
     *
     * Quando desligado, o ticket continua devolvendo `download_url` normalmente
     * (só a parte v3 some) e /download/{tipo}/{id}/install-manifest passa a
     * responder 404 — que é exatamente o caminho de fallback que o cliente
     * antigo já sabe tratar.
     */
    'chunk_v3_enabled' => env('NPSHOP_CHUNK_V3_ENABLED', true),

    /*
     * Geração automática de chunk quando um jogo novo aterrissa no B2
     * (GameFileHandler::dispatchAutoChunk). Independente do chunk_v3_enabled:
     * dá para parar de gerar chunk novo e continuar servindo o que já existe.
     */
    'auto_chunk_on_import' => env('NPSHOP_AUTO_CHUNK_ON_IMPORT', false),

];
