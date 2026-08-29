<?php

namespace App\Services\Torrent;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class QbitClient
{
    private ?string $sid = null;

    public function login(): bool
    {
        $url = rtrim((string) config('services.qbit.url'), '/');
        $user = (string) config('services.qbit.user');
        $pass = (string) config('services.qbit.pass');

        if ($url === '' || $user === '' || $pass === '') {
            throw new \RuntimeException('Qbit config is missing. Check QBIT_URL/QBIT_USER/QBIT_PASS.');
        }

        $resp = Http::asForm()->timeout(20)->post($url . '/api/v2/auth/login', [
            'username' => $user,
            'password' => $pass,
        ]);

        if (!$resp->successful()) {
            Log::error('Qbit login failed', ['status' => $resp->status(), 'body' => $resp->body()]);
            return false;
        }

        $sid = $resp->cookies()->getCookieByName('SID')?->getValue();

        if (!$sid) {
            Log::error('Qbit login failed: SID cookie missing');
            return false;
        }

        $this->sid = $sid;
        return true;
    }

    public function addTorrentFile(string $path): bool
    {
        $this->ensureLogin();

        $url = rtrim((string) config('services.qbit.url'), '/');
        $category = (string) config('services.qbit.category', 'laravel');
        $savePath = trim((string) config('services.torrent.download_path', ''));
        if (!is_file($path)) {
            throw new \RuntimeException('Arquivo .torrent não encontrado: ' . $path);
        }
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new \RuntimeException('Arquivo .torrent não pode ser lido: ' . $path);
        }

        try {
            $resp = $this->request()
                ->attach('torrents', $stream, basename($path))
                ->post($url . '/api/v2/torrents/add', [
                    'category' => $category,
                    'skip_checking' => 'false',
                    'savepath' => $savePath,
                ]);
        } finally {
            fclose($stream);
        }

        if (!$resp->successful()) {
            Log::error('Qbit addTorrentFile failed', ['status' => $resp->status(), 'body' => $resp->body()]);
            return false;
        }

        return true;
    }

    public function addMagnet(string $magnet): bool
    {
        $this->ensureLogin();

        $url = rtrim((string) config('services.qbit.url'), '/');
        $category = (string) config('services.qbit.category', 'laravel');
        $savePath = trim((string) config('services.torrent.download_path', ''));

        $resp = $this->request()
            ->asForm()
            ->post($url . '/api/v2/torrents/add', [
                'urls' => $magnet,
                'category' => $category,
                'skip_checking' => 'false',
                'savepath' => $savePath,
            ]);

        if (!$resp->successful()) {
            Log::error('Qbit addMagnet failed', ['status' => $resp->status(), 'body' => $resp->body()]);
            return false;
        }

        return true;
    }

    /**
     * Adiciona um magnet APENAS para obter a metadata (lista de arquivos).
     *
     * `stopCondition=MetadataReceived` (qBit 4.5+) faz o torrent parar assim que
     * o metainfo chega — nenhum byte de conteúdo é baixado. É o que permite
     * transformar magnet em .torrent sem puxar 11 GB.
     */
    public function addMagnetMetadataOnly(string $magnet, string $savePath = '/tmp/nps-meta'): bool
    {
        $this->ensureLogin();
        $url = rtrim((string) config('services.qbit.url'), '/');

        $resp = $this->request()
            ->asForm()
            ->post($url . '/api/v2/torrents/add', [
                'urls' => $magnet,
                'category' => (string) config('services.qbit.category', 'npshop'),
                'savepath' => $savePath,
                'stopCondition' => 'MetadataReceived',
                'skip_checking' => 'true',
                // NAO limitar upload aqui: um teto de 1 B/s estrangula a propria
                // troca de metainfo (BEP 9) e o magnet fica preso em metaDL para
                // sempre. Quem impede o seed e o stopCondition acima, que pausa o
                // torrent assim que a metadata chega -- conteudo nunca sobe.
            ]);

        return $resp->successful();
    }

    /** Exporta o .torrent de um hash já conhecido pelo qBittorrent. */
    public function exportTorrent(string $hash): ?string
    {
        $this->ensureLogin();
        $url = rtrim((string) config('services.qbit.url'), '/');

        // 409 aqui NAO e erro: e o qBittorrent dizendo "metadata ainda nao chegou".
        // O request() da classe usa ->throw(), entao sem este try a espera normal
        // viraria excecao e mataria o laco de retry.
        try {
            $resp = $this->request()
                ->get($url . '/api/v2/torrents/export', ['hash' => strtolower($hash)]);
        } catch (\Throwable) {
            return null;
        }

        if (!$resp->successful()) {
            return null;
        }
        $body = (string) $resp->body();

        // O export devolve bencode cru; um 'd' inicial é o mínimo de sanidade.
        return ($body !== '' && $body[0] === 'd') ? $body : null;
    }

    /** Info de um torrent específico (para saber se a metadata já chegou). */
    public function torrentInfo(string $hash): ?array
    {
        $this->ensureLogin();
        $url = rtrim((string) config('services.qbit.url'), '/');

        $resp = $this->request()
            ->get($url . '/api/v2/torrents/info', ['hashes' => strtolower($hash)]);

        if (!$resp->successful()) {
            return null;
        }
        $rows = $resp->json();

        return is_array($rows) && isset($rows[0]) ? $rows[0] : null;
    }

    public function listByCategory(): array
    {
        $this->ensureLogin();

        $url = rtrim((string) config('services.qbit.url'), '/');
        $category = trim((string) config('services.qbit.category', 'laravel'));

        $resp = $this->request()->get($url . '/api/v2/torrents/info', $category !== '' ? [
            'category' => $category,
        ] : []);

        if (!$resp->successful()) {
            Log::error('Qbit listByCategory failed', ['status' => $resp->status(), 'body' => $resp->body()]);
            return [];
        }

        $items = $resp->json() ?: [];
        if (!is_array($items)) {
            $items = [];
        }

        if ($category !== '' && empty($items)) {
            $fallbackResp = $this->request()->get($url . '/api/v2/torrents/info', ['filter' => 'all']);
            if ($fallbackResp->successful()) {
                $fallbackItems = $fallbackResp->json() ?: [];
                if (is_array($fallbackItems) && !empty($fallbackItems)) {
                    Log::warning('Qbit category returned empty; using fallback all list', [
                        'category' => $category,
                        'count' => count($fallbackItems),
                    ]);
                    return $fallbackItems;
                }
            }
        }

        return $items;
    }

    /**
     * Returns the file list for a torrent. Each item contains: index, name, size, priority, etc.
     */
    public function getTorrentFiles(string $hash): array
    {
        $this->ensureLogin();

        $url = rtrim((string) config('services.qbit.url'), '/');
        $resp = $this->request()->get($url . '/api/v2/torrents/files', ['hash' => strtolower($hash)]);

        if (!$resp->successful()) {
            Log::warning('Qbit getTorrentFiles failed', ['hash' => $hash, 'status' => $resp->status()]);
            return [];
        }

        $items = $resp->json() ?: [];
        return is_array($items) ? $items : [];
    }

    /**
     * Sets priority for specific file indices within a torrent (0 = do not download).
     */
    public function setFilePriorities(string $hash, array $fileIndices, int $priority): bool
    {
        if (empty($fileIndices)) {
            return true;
        }

        $this->ensureLogin();

        $url = rtrim((string) config('services.qbit.url'), '/');
        $resp = $this->request()
            ->asForm()
            ->post($url . '/api/v2/torrents/filePrio', [
                'hash' => strtolower($hash),
                'id' => implode('|', $fileIndices),
                'priority' => (string) $priority,
            ]);

        if (!$resp->successful()) {
            Log::warning('Qbit setFilePriorities failed', [
                'hash' => $hash,
                'indices' => $fileIndices,
                'priority' => $priority,
                'status' => $resp->status(),
            ]);
            return false;
        }

        return true;
    }

    /**
     * Liga "baixar primeira/última peça primeiro" + download sequencial. Para o probe
     * de conteúdo: o header PFS0 (início) e o .tik/.cnmt (que costuma ficar no fim)
     * chegam cedo, sem baixar o arquivo inteiro. Idempotente na prática — se já estiver
     * ligado, o toggle inverte; por isso conferimos o estado antes.
     */
    public function enableHeadTailPriority(string $hash): bool
    {
        $this->ensureLogin();
        $url = rtrim((string) config('services.qbit.url'), '/');
        $info = $this->torrentInfo($hash);

        $ok = true;
        if (!($info['seq_dl'] ?? false)) {
            $ok = $this->request()->asForm()
                ->post($url . '/api/v2/torrents/toggleSequentialDownload', ['hashes' => strtolower($hash)])
                ->successful() && $ok;
        }
        if (!($info['f_l_piece_prio'] ?? false)) {
            $ok = $this->request()->asForm()
                ->post($url . '/api/v2/torrents/toggleFirstLastPiecePrio', ['hashes' => strtolower($hash)])
                ->successful() && $ok;
        }

        return $ok;
    }

    public function delete(string $hash, bool $deleteFiles = true): bool
    {
        $this->ensureLogin();

        $url = rtrim((string) config('services.qbit.url'), '/');

        $resp = $this->request()->asForm()->post($url . '/api/v2/torrents/delete', [
            'hashes' => $hash,
            'deleteFiles' => $deleteFiles ? 'true' : 'false',
        ]);

        if (!$resp->successful()) {
            Log::error('Qbit delete failed', ['hash' => $hash, 'status' => $resp->status(), 'body' => $resp->body()]);
            return false;
        }

        return true;
    }

    public function pause(array|string $hashes): bool
    {
        return $this->controlTorrents($hashes, 'pause', 'stop');
    }

    public function resume(array|string $hashes): bool
    {
        return $this->controlTorrents($hashes, 'resume', 'start');
    }

    private function controlTorrents(array|string $hashes, string $action, string $fallbackAction): bool
    {
        $this->ensureLogin();

        $hashList = is_array($hashes) ? $hashes : [$hashes];
        $hashList = array_values(array_filter(array_map(
            static fn ($hash) => strtolower(trim((string) $hash)),
            $hashList
        )));

        if ($hashList === []) {
            return true;
        }

        $url = rtrim((string) config('services.qbit.url'), '/');
        $payload = ['hashes' => implode('|', $hashList)];

        $resp = $this->request()->asForm()->post($url . '/api/v2/torrents/' . $action, $payload);
        if (!$resp->successful() && in_array($resp->status(), [404, 405], true)) {
            $resp = $this->request()->asForm()->post($url . '/api/v2/torrents/' . $fallbackAction, $payload);
        }

        if (!$resp->successful()) {
            Log::warning('Qbit torrent control failed', [
                'action' => $action,
                'fallback_action' => $fallbackAction,
                'hashes' => $hashList,
                'status' => $resp->status(),
                'body' => $resp->body(),
            ]);
            return false;
        }

        return true;
    }

    private function ensureLogin(): void
    {
        if (!$this->sid && !$this->login()) {
            throw new \RuntimeException('Could not authenticate to qBittorrent API.');
        }
    }

    private function request(): PendingRequest
    {
        return Http::timeout(30)
            ->retry(2, 300)
            ->withHeaders([
                'Cookie' => 'SID=' . $this->sid,
            ]);
    }
}
