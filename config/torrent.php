<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Envio da comunidade
    |--------------------------------------------------------------------------
    |
    | Teto de torrents por zip no envio PUBLICO. O admin continua com o teto
    | interno do TorrentBatchImporter (2000); aqui e menor de proposito, porque
    | um zip enorme vindo de fora prende o worker por muito tempo e nao ha caso
    | legitimo de contribuicao unica desse tamanho.
    |
    */
    'community_max_entries' => (int) env('TORRENT_COMMUNITY_MAX_ENTRIES', 300),


    /*
    |--------------------------------------------------------------------------
    | Trackers extras
    |--------------------------------------------------------------------------
    |
    | Anexados ao torrent no ticket, SEM tocar no arquivo .torrent — mexer nele
    | seria arriscar o infohash. O cliente junta esta lista com a do metainfo.
    |
    | Servem para achar peers quando o tracker de origem esta fora do ar ou nao
    | responde ao console. Nao adiantam se o swarm for exclusivo de um tracker
    | privado: peer que so anuncia la nao aparece aqui.
    |
    | ⚠️ NUNCA colocar tracker com passkey pessoal (?pk=...) nesta lista: ela vai
    | para TODOS os torrents e entregaria a credencial do dono a todo mundo.
    |
    */
    'extra_trackers' => [
        'http://tracker2.dler.org:80/announce',
        'udp://tracker.theoks.net:6969/announce',
        'udp://tracker.peerfect.org:6969/announce',
        'udp://tracker.nyaa.vc:6969/announce',
        'udp://open.demonoid.ch:6969/announce',
        'udp://tracker.tiny-vps.com:6969/announce',
        'udp://tracker.corpscorp.online:80/announce',
        'udp://tracker.playground.ru:6969/announce',
        'udp://tracker2.dler.org:80/announce',
        'udp://tracker.open-internet.nl:6969/announce',
        'udp://tracker.opentorrent.top:6969/announce',
        'udp://tracker.dler.org:6969/announce',
        'udp://tracker.qu.ax:6969/announce',
        'udp://tracker.opentrackr.org:1337/announce',
        'udp://t.overflow.biz:6969/announce',
        'udp://tracker.ddunlimited.net:6969/announce',
        'udp://explodie.org:6969/announce',
        'udp://tracker.torrent.eu.org:451/announce',
        'udp://open.demonii.com:1337/announce',
        'udp://tracker.openbittorrent.com:80/announce',
        'udp://tracker.auctor.tv:6969/announce',
        'udp://open.stealth.si:80/announce',
        'udp://exodus.desync.com:6969/announce',
        'udp://tracker.skynetcloud.site:6969/announce',
        'udp://tracker.ducks.party:1984/announce',
        'udp://leet-tracker.moe:1337/announce',
        'udp://open.tracker.cl:1337/announce',
        'udp://tracker.srv00.com:6969/announce',
        'udp://tracker.fnix.net:6969/announce',
        'udp://tracker.plx.im:6969/announce',
        'udp://tracker.therarbg.to:6969/announce',
        'udp://public.demonoid.ch:6969/announce',
        'udp://open-tracker.demonoid.ch:6969/announce',
        'udp://extracker.dahrkael.net:6969/announce',
        'udp://tracker.gmi.gd:6969/announce',
        'udp://evan.im:6969/announce',
        'udp://tracker.tryhackx.org:6969/announce',
        'udp://tracker.dler.com:6969/announce',
        'udp://tracker.bittor.pw:1337/announce',
        'udp://tracker.publictracker.xyz:6969/announce',
        'udp://tracker.wildkat.net:6969/announce',
        'udp://tr4ck3r.duckdns.org:6969/announce',
        'udp://bandito.byterunner.io:6969/announce',
        'udp://tracker.opentrackr.com:6969/announce',
        'udp://tracker.ilibr.org:6969/announce',
        'udp://tracker.nexusstream.eu:6969/announce',
        'udp://tracker.teambelgium.net:6969/announce',
        'udp://tracker.bluefrog.pw:2710/announce',
        'udp://retracker.lanta.me:2710/announce',
        'http://tracker.opentrackr.org:1337/announce',
        'http://open.tracker.cl:1337/announce',
        'http://t.overflow.biz:6969/announce',
        'http://explodie.org:6969/announce',
        'http://tracker.dler.org:6969/announce',
        'http://tracker.bittor.pw:1337/announce',
        'http://bt1.archive.org:6969/announce',
        'http://bt2.archive.org:6969/announce',
        'http://tracker.qu.ax:6969/announce',
        'http://1337.abcvg.info:80/announce',
    ],

    /*
     * Teto de trackers consultados por rodada de announce. Sem limite, uma lista
     * de 60 trackers com a maioria morta levaria minutos so para descobrir peers
     * — pior que nao ter tracker extra nenhum.
     */
    'announce_max_trackers' => (int) env('TORRENT_ANNOUNCE_MAX_TRACKERS', 12),

];
