<?php

namespace App\Services\Torrent;

use App\Models\GameTorrent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Mede a saúde de um torrent publicado: quantas fontes o tracker anuncia e,
 * principalmente, quantas de fato aceitam conexão.
 *
 * A distinção importa. O tracker devolve dezenas de peers, mas a maioria está
 * atrás de NAT e nunca aceita conexão de entrada — o número que prevê a
 * experiência do usuário é `peers_connectable`, não `peers_known`. Um torrent com
 * 30 peers anunciados e 0 conectáveis fica eternamente em 0% no console.
 *
 * Só faz announce e handshake: não baixa peça nenhuma, então o custo é alguns
 * segundos e alguns KB por torrent.
 */
class TorrentHealthChecker
{
    /** Quantos peers sondar por torrent — amostra basta para estimar. */
    private const PROBE_PEERS = 12;
    private const PROBE_TIMEOUT_SEC = 5;
    private const ANNOUNCE_TIMEOUT_SEC = 12;
    /** Teto de trackers consultados; lista longa levaria minutos por torrent. */
    private const MAX_TRACKERS = 6;

    /**
     * @return array{seeders:int, leechers:int, peers_known:int, peers_connectable:int,
     *               trackers_ok:int, trackers_tried:int, note:string}
     */
    public function check(GameTorrent $torrent): array
    {
        $infoHash = strtolower((string) $torrent->info_hash);
        $result = [
            'seeders' => 0, 'leechers' => 0, 'peers_known' => 0, 'peers_connectable' => 0,
            'trackers_ok' => 0, 'trackers_tried' => 0, 'note' => '',
        ];

        if (!preg_match('/^[0-9a-f]{40}$/', $infoHash)) {
            $result['note'] = 'infohash não é SHA-1 (torrent v2 não suportado)';

            return $result;
        }

        $trackers = $this->trackersFor($torrent);
        if ($trackers === []) {
            $result['note'] = 'sem tracker conhecido';

            return $result;
        }

        $peers = [];
        foreach (array_slice($trackers, 0, self::MAX_TRACKERS) as $tracker) {
            $result['trackers_tried']++;
            $r = $this->announce($tracker, $infoHash);
            if ($r === null) {
                continue;
            }
            $result['trackers_ok']++;
            $result['seeders'] = max($result['seeders'], $r['seeders']);
            $result['leechers'] = max($result['leechers'], $r['leechers']);
            foreach ($r['peers'] as $p) {
                $peers[$p[0] . ':' . $p[1]] = $p;
            }
        }

        $result['peers_known'] = count($peers);

        if ($result['trackers_ok'] === 0) {
            $result['note'] = 'nenhum tracker respondeu';

            return $result;
        }
        if ($peers === []) {
            $result['note'] = 'tracker respondeu, mas sem peers';

            return $result;
        }

        $sample = array_slice(array_values($peers), 0, self::PROBE_PEERS);
        $result['peers_connectable'] = $this->countConnectable($sample, $infoHash);

        if ($result['peers_connectable'] === 0) {
            $result['note'] = 'peers anunciados, nenhum aceita conexão';
        }

        return $result;
    }

    /** Roda o check e persiste no torrent. */
    public function checkAndStore(GameTorrent $torrent): array
    {
        $r = $this->check($torrent);

        $torrent->forceFill([
            'health_checked_at' => now(),
            'seeders' => $r['seeders'],
            'leechers' => $r['leechers'],
            'peers_known' => $r['peers_known'],
            'peers_connectable' => $r['peers_connectable'],
            'trackers_ok' => $r['trackers_ok'],
            'trackers_tried' => $r['trackers_tried'],
            'health_note' => $r['note'] !== '' ? $r['note'] : null,
        ])->save();

        return $r;
    }

    /**
     * Trackers do próprio .torrent + os extras do config, que é exatamente o que
     * o console usa.
     *
     * @return array<int,string>
     */
    private function trackersFor(GameTorrent $torrent): array
    {
        $list = array_values(array_filter((array) ($torrent->trackers ?? []), 'is_string'));

        foreach ((array) config('torrent.extra_trackers', []) as $t) {
            if (is_string($t) && $t !== '' && !in_array($t, $list, true)) {
                $list[] = $t;
            }
        }

        // HTTP primeiro: o announce UDP depende de egress UDP, que nem sempre passa.
        usort($list, fn ($a, $b) => (int) str_starts_with($a, 'udp:') <=> (int) str_starts_with($b, 'udp:'));

        return $list;
    }

    /**
     * @return array{seeders:int, leechers:int, peers:array<int,array{0:string,1:int}>}|null
     */
    private function announce(string $tracker, string $infoHash): ?array
    {
        try {
            if (str_starts_with(strtolower($tracker), 'udp:')) {
                return $this->announceUdp($tracker, $infoHash);
            }

            return $this->announceHttp($tracker, $infoHash);
        } catch (\Throwable $e) {
            Log::debug('torrent_health_announce_failed', ['tracker' => $tracker, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** @return array{seeders:int, leechers:int, peers:array<int,array{0:string,1:int}>}|null */
    private function announceHttp(string $tracker, string $infoHash): ?array
    {
        $query = http_build_query([
            'info_hash' => hex2bin($infoHash),
            'peer_id' => '-NP0001-' . substr(md5((string) mt_rand()), 0, 12),
            'port' => 6881,
            'uploaded' => 0,
            'downloaded' => 0,
            'left' => 1,
            'compact' => 1,
            'event' => 'started',
        ]);

        $url = $tracker . (str_contains($tracker, '?') ? '&' : '?') . $query;

        $ctx = stream_context_create(['http' => [
            'timeout' => self::ANNOUNCE_TIMEOUT_SEC,
            'header' => "User-Agent: NPShop/1.0\r\n",
            'ignore_errors' => true,
        ]]);
        $body = @file_get_contents($url, false, $ctx);
        if (!is_string($body) || $body === '') {
            return null;
        }

        return $this->parseAnnounceBody($body);
    }

    /** @return array{seeders:int, leechers:int, peers:array<int,array{0:string,1:int}>}|null */
    private function announceUdp(string $tracker, string $infoHash): ?array
    {
        if (!preg_match('~^udp://([^:/]+):(\d+)~i', $tracker, $m)) {
            return null;
        }
        $sock = @fsockopen('udp://' . $m[1], (int) $m[2], $errno, $errstr, self::ANNOUNCE_TIMEOUT_SEC);
        if ($sock === false) {
            return null;
        }
        stream_set_timeout($sock, self::ANNOUNCE_TIMEOUT_SEC);

        try {
            // connect: protocol_id fixo, action=0
            $tx = random_int(0, 0x7FFFFFFF);
            fwrite($sock, pack('J', 0x41727101980) . pack('N', 0) . pack('N', $tx));
            $resp = fread($sock, 16);
            if (!is_string($resp) || strlen($resp) < 16) {
                return null;
            }
            $head = unpack('Naction/Ntx', substr($resp, 0, 8));
            if ($head['action'] !== 0 || $head['tx'] !== $tx) {
                return null;
            }
            $connId = substr($resp, 8, 8);

            $tx2 = random_int(0, 0x7FFFFFFF);
            $req = $connId . pack('N', 1) . pack('N', $tx2) . hex2bin($infoHash)
                . ('-NP0001-' . substr(md5((string) mt_rand()), 0, 12))
                . pack('J', 0) . pack('J', 1) . pack('J', 0)
                . pack('N', 2) . pack('N', 0) . pack('N', 0)
                . pack('N', 0xFFFFFFFF) . pack('n', 6881);
            fwrite($sock, $req);
            $resp = fread($sock, 4096);
            if (!is_string($resp) || strlen($resp) < 20) {
                return null;
            }
            $h = unpack('Naction/Ntx/Ninterval/Nleechers/Nseeders', substr($resp, 0, 20));
            if ($h['action'] !== 1 || $h['tx'] !== $tx2) {
                return null;
            }

            return [
                'seeders' => (int) $h['seeders'],
                'leechers' => (int) $h['leechers'],
                'peers' => $this->unpackCompactPeers(substr($resp, 20)),
            ];
        } finally {
            fclose($sock);
        }
    }

    /** @return array{seeders:int, leechers:int, peers:array<int,array{0:string,1:int}>}|null */
    private function parseAnnounceBody(string $body): ?array
    {
        // Só três campos interessam; um decoder completo seria exagero aqui.
        $seeders = $this->bencodeInt($body, 'complete');
        $leechers = $this->bencodeInt($body, 'incomplete');

        $peers = [];
        if (preg_match('/5:peers(\d+):/', $body, $m, PREG_OFFSET_CAPTURE)) {
            $len = (int) $m[1][0];
            $start = $m[0][1] + strlen($m[0][0]);
            $peers = $this->unpackCompactPeers(substr($body, $start, $len));
        }

        if ($seeders === null && $leechers === null && $peers === []) {
            return null;   // provavelmente 'failure reason'
        }

        return ['seeders' => $seeders ?? 0, 'leechers' => $leechers ?? 0, 'peers' => $peers];
    }

    private function bencodeInt(string $body, string $key): ?int
    {
        $needle = strlen($key) . ':' . $key . 'i';
        $pos = strpos($body, $needle);
        if ($pos === false) {
            return null;
        }
        $end = strpos($body, 'e', $pos + strlen($needle));

        return $end === false ? null : (int) substr($body, $pos + strlen($needle), $end - $pos - strlen($needle));
    }

    /** @return array<int,array{0:string,1:int}> */
    private function unpackCompactPeers(string $raw): array
    {
        $out = [];
        for ($i = 0; $i + 6 <= strlen($raw); $i += 6) {
            $ip = long2ip((int) unpack('N', substr($raw, $i, 4))[1]);
            $port = (int) unpack('n', substr($raw, $i + 4, 2))[1];
            if ($port > 0 && $ip !== '0.0.0.0') {
                $out[] = [$ip, $port];
            }
        }

        return $out;
    }

    /**
     * Conta quantos peers completam o handshake do BEP 3.
     *
     * Handshake trocado prova que existe um cliente vivo do OUTRO lado com este
     * infohash — é o mais barato que dá para verificar sem baixar peça.
     *
     * @param  array<int,array{0:string,1:int}>  $peers
     */
    private function countConnectable(array $peers, string $infoHash): int
    {
        $hash = hex2bin($infoHash);
        $handshake = chr(19) . 'BitTorrent protocol' . str_repeat("\0", 8) . $hash
            . '-NP0001-' . substr(md5((string) mt_rand()), 0, 12);

        $ok = 0;
        foreach ($peers as [$ip, $port]) {
            $sock = @fsockopen($ip, $port, $errno, $errstr, self::PROBE_TIMEOUT_SEC);
            if ($sock === false) {
                continue;
            }
            stream_set_timeout($sock, self::PROBE_TIMEOUT_SEC);
            @fwrite($sock, $handshake);
            $resp = @fread($sock, 68);
            @fclose($sock);

            if (is_string($resp) && strlen($resp) >= 48 && substr($resp, 28, 20) === $hash) {
                $ok++;
            }
        }

        return $ok;
    }
}
