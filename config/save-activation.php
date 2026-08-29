<?php

/*
|--------------------------------------------------------------------------
| Save Activation Rules (per-title)
|--------------------------------------------------------------------------
|
| "Ativação" de DLC via edição do save do usuário. Alguns jogos instalam o
| NCA do DLC mas só liberam o conteúdo quando o save marca a posse/entitlement
| (ex.: Disney Dreamlight Valley → flag dentro do profile.json cifrado).
|
| Fluxo (server-driven, ver [[save_rules_per_title]]):
|   NRO instala DLC -> resolve() diz se há regra e QUAL arquivo montar/ler
|   -> NRO monta o save (titleid+UID), lê o arquivo cru, faz backup local
|   -> POST /api/hb/save-activation/apply { title_id, file, blob_b64 }
|   -> backend decodifica (codec) -> aplica ops -> re-encoda -> devolve blob
|   -> NRO grava de volta in-place e faz commit do save.
|
| O save (KB) trafegar pela VPS NÃO fere no_vps_proxy_principle (aquela regra
| é sobre bytes de NCA/chunk/download em GB). Mesmo padrão do cloud save OLSC.
|
| Codec descriptor (totalmente data-driven — jogo novo = só editar este arquivo):
|   cipher:    'none' | 'aes-256-ecb' | 'aes-128-ecb'
|   key_hex:   chave em hex (bytes crus). Para DDV a "hex" é ASCII: decodifica
|              pra "b5qhh8saJ8UlDJUzTZXd2Tg6mbo8W8n5" (32 bytes = AES-256).
|   container: 'none' | 'zip'  (zip = o texto plano é um ZIP com 1 arquivo dentro)
|   text:      'json'  (após extrair do container, é JSON)
|
| write_codec: null = re-encoda no MESMO formato do codec de leitura (seguro,
|              round-trip exato). Alternativa: 'plaintext-json' (grava o JSON
|              em texto puro — o jogo aceita segundo tutoriais da comunidade,
|              mas mantemos re-encode como default por robustez).
|
| ops[]: operações de patch aplicadas na ordem (ver SavePatcher):
|   { "op":"set",    "path":"a.b.c",       "value": <any> }     sobrescreve
|   { "op":"merge",  "path":"a.b",         "value": {..} }      deep-merge (preserva o resto)
|   { "op":"inc",    "path":"a.b",         "value": 5000 }      soma numérico
|   { "op":"ensure", "path":"a.list",      "value": "X" }       garante item no array
|   { "op":"delete", "path":"a.b" }                              remove a chave
|   (path "$" ou "" = raiz)
|
| enabled: regra com ops vazias / não confirmadas fica enabled=false → resolve()
| responde has_rule=false → framework inerte até preenchermos.
|
*/

return [

    // Habilita/desabilita a feature inteira (kill-switch server-side).
    'enabled' => env('SAVE_ACTIVATION_ENABLED', true),

    // Limite de tamanho do blob de save aceito no apply (bytes). profile.json
    // decifrado tem KB; damos folga generosa mas barramos abuso.
    'max_blob_bytes' => 16 * 1024 * 1024,

    'rules' => [

        // ------------------------------------------------------------------
        // Disney Dreamlight Valley — "A Rift in Time"
        // STAGED: enabled=false até confirmar (1) o title_id base e (2) os
        // campos exatos de entitlement no profile.json. Codec já é o real.
        // TODO(task: Fill DDV Rift-in-Time entitlement ops)
        // ------------------------------------------------------------------
        'DDV_EXPANSIONS' => [
            'enabled'    => true,
            'label'      => 'Disney Dreamlight Valley — DLCs',
            // title_id BASE do jogo (o save é do jogo base, não do DLC).
            // Confirmado via torrent: base=0100D39012C1A000. DLCs conhecidos:
            //   Rift in Time  0100D39012C1B002
            //   Cozy Edition  0100D39012C1B001
            //   Storybook Vale 0100D39012C1B003
            //   Wishblossom Ranch 0100D39012C1B004
            'title_id'   => '0100D39012C1A000',
            'save_type'  => 'account',       // save de conta (por AccountUid)
            'file'       => 'profile.json',
            'codec'      => [
                // profile.json no disco = texto base64 do ciphertext.
                'encoding'  => 'base64',
                'cipher'    => 'aes-256-ecb',
                // ASCII "b5qhh8saJ8UlDJUzTZXd2Tg6mbo8W8n5" (pública, não é segredo)
                'key_hex'   => '62357168683873614a38556c444a557a545a5864325467366d626f3857386e35',
                'container' => 'zip',
                'text'      => 'json',
            ],
            'write_codec' => null,           // re-encoda no mesmo formato (aes+zip+b64)
            // Posse de DLC vive em 2 listas raiz do profile.json (confirmado num
            // savegame real "unlocking 3 DLC"). ensure = não-destrutivo, preserva
            // o progresso do user. Casing EXATO do save (o #3 e' "onlineKey" min.).
            'ops'         => [
                ['op' => 'ensure', 'path' => 'LastKnownBoughtExpansions', 'value' => 'Expansion1PackExpansionPass_Nintendo_OnlineKey'],
                ['op' => 'ensure', 'path' => 'LastKnownBoughtExpansions', 'value' => 'Expansion2PackExpansionPass_Nintendo_OnlineKey'],
                ['op' => 'ensure', 'path' => 'LastKnownBoughtExpansions', 'value' => 'Expansion3PackExpansionPass_Nintendo_onlineKey'],
                ['op' => 'ensure', 'path' => 'LastKnownBoughtExpansionsAnyPlatform', 'value' => 'BaseGame'],
                ['op' => 'ensure', 'path' => 'LastKnownBoughtExpansionsAnyPlatform', 'value' => 'Expansion01'],
                ['op' => 'ensure', 'path' => 'LastKnownBoughtExpansionsAnyPlatform', 'value' => 'Expansion02'],
                ['op' => 'ensure', 'path' => 'LastKnownBoughtExpansionsAnyPlatform', 'value' => 'Expansion03'],
            ],
        ],

    ],
];
