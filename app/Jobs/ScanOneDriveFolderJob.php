<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\Storage\OneDriveFileImporter;
use App\Services\Storage\OneDriveProvider;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ScanOneDriveFolderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, Concerns\JobProgress;

    public int $timeout = 3600;

    private array $state = [];

    public function __construct(
        public string $jobId,
        public int    $userId,
        public string $folderId
    )
    {
    }
    private function isInvalidReferenceId(string $id): bool
    {
        // bloqueia !16427, !123, etc
        return preg_match('/!\d+$/', $id);
    }

    private function resolveItem(string $token, string $rawId): array
    {
        // 1. Tenta resolver via /me/drive (Melhor para Personal/Main Drive)
        try {
            $url = ($rawId === 'root')
                ? "https://graph.microsoft.com/v1.0/me/drive/root"
                : "https://graph.microsoft.com/v1.0/me/drive/items/{$rawId}";

            $resp = Http::withToken($token)->timeout(30)->get($url);

            if ($resp->successful()) {
                $meta = $resp->json();

                // Se for um atalho (remoteItem), resolvemos o alvo real
                if (isset($meta['remoteItem'])) {
                    return [
                        'driveId' => $meta['remoteItem']['parentReference']['driveId'],
                        'itemId'  => $meta['remoteItem']['id'],
                    ];
                }

                return [
                    'driveId' => $meta['parentReference']['driveId'] ?? 'me',
                    'itemId'  => $meta['id'],
                ];
            }
        } catch (\Throwable $e) {
            Log::error("OneDrive resolveItem failed", ['id' => $rawId, 'error' => $e->getMessage()]);
        }

        // 2. Fallback: Drives específicos ou ID composto (driveId!itemId)
        if (str_contains($rawId, '!')) {
            $parts = explode('!', $rawId, 2);
            $driveId = $parts[0];
            $itemId  = $parts[1];

            try {
                $resp = Http::withToken($token)
                    ->timeout(30)
                    ->get("https://graph.microsoft.com/v1.0/drives/{$driveId}/items/{$itemId}");

                if ($resp->successful()) {
                    $meta = $resp->json();
                    return [
                        'driveId' => $driveId,
                        'itemId'  => $meta['id'],
                    ];
                }
            } catch (\Throwable $e) { }
        }

        // Se chegou aqui e é 'root' mas falhou o /me/drive/root (improvável)
        if ($rawId === 'root') {
             return ['driveId' => 'me', 'itemId' => 'root'];
        }

        throw new \RuntimeException("Pasta não acessível ou inválida no OneDrive (ID: {$rawId})");
    }

    private function resolveRootByPath(string $token, string $path): array
    {
        Log::info("OneDrive Scan: Resolving path: $path");

        $meta = Http::withToken($token)
            ->get("https://graph.microsoft.com/v1.0/me/drive/root:{$path}:")
            ->throw()
            ->json();

        if (isset($meta['remoteItem'])) {
            Log::info("OneDrive Scan: Path $path is a shortcut to remoteItem", ['remote' => $meta['remoteItem']]);
            return [
                'driveId' => $meta['remoteItem']['parentReference']['driveId'],
                'itemId'  => $meta['remoteItem']['id'],
            ];
        }

        return [
            'driveId' => $meta['parentReference']['driveId'],
            'itemId'  => $meta['id'],
            'path'    => $path,
        ];
    }

    public function handle()
    {
        set_time_limit(0);
        ignore_user_abort(true);

        Log::info("OneDrive Job START: ID {$this->jobId} for user {$this->userId}, Folder: {$this->folderId}");

        $key = "npshop:job:{$this->jobId}";

        try {
            $user = User::findOrFail($this->userId);
            $provider = app(OneDriveProvider::class);
            $token = $provider->ensureBearer($user);

            if (!$token) {
                throw new \RuntimeException('Token OneDrive inválido ou expirado.');
            }

            // --- FASE 1: VARREDURA (Scan) ---
            $this->initProgress($this->jobId, 0, 'running');
            $this->updateProgress($this->jobId, [
                'status'    => 'syncing',
                'current'   => 'Escaneando pastas e localizando arquivos...',
            ]);

            /**
             * 🔒 RESOLUÇÃO DA RAIZ
             * 1) PATH primeiro (regra do sistema)
             * 2) Fallback para ID somente se for ID REAL (não !16427)
             */
            $root = null;

            // ID-first (funciona para personal, shared, shortcut, business)
            try {
                $root = $this->resolveItem($token, $this->folderId);
                Log::info("OneDrive Scan: Resolved by ID", $root);
                Log::info('Resolved ROOT', [
                    'input' => $this->folderId,
                    'driveId' => $root['driveId'],
                    'itemId' => $root['itemId'],
                ]);

            } catch (\Throwable $idError) {

                // fallback PATH (apenas se realmente for path)
                if (is_string($this->folderId) && str_starts_with($this->folderId, '/')) {
                    try {
                        $root = $this->resolveRootByPath($token, $this->folderId);
                        Log::info("OneDrive Scan: Resolved by PATH fallback", $root);
                    } catch (\Throwable $pathError) {
                        throw new \RuntimeException(
                            "Pasta não acessível via ID ou PATH: {$this->folderId}"
                        );
                    }
                } else {
                    throw $idError;
                }
            }

            // --- COLETA RECURSIVA ---
            $files = $this->collectAllFiles(
                $token,
                $root['driveId'],
                $root['itemId']
            );

            $total = count($files);

            if ($total === 0) {
                $this->finishProgress($this->jobId, [
                    'current' => 'Nenhum arquivo compatível encontrado.',
                ]);
                return;
            }

            // --- FASE 2: IMPORTAÇÃO (Process) ---
            // --- FASE 2: IMPORTAÇÃO (Process) ---
            $this->updateProgress($this->jobId, [
                'status'  => 'running',
                'total'   => $total,
                'current' => "Iniciando importação de {$total} arquivos...",
            ]);

            $ok = 0;
            $err = 0;
            $skip = 0;
            $lastUpdate = microtime(true);

            foreach ($files as $i => $file) {
                if ($this->isJobCanceled($this->jobId)) {
                    return;
                }

                try {
                    $fileObj = \App\Services\Storage\Dto\StorageFile::fromArray([
                        'id' => $file['id'],
                        'name' => $file['name'],
                        'size' => $file['size'] ?? 0,
                        'mimeType' => $file['mimeType'] ?? 'application/octet-stream',
                        'parent_id' => $file['parent_id'] ?? null
                    ]);

                    $persisted = app(\App\Services\GameFileHandler::class)->processFile(
                        $provider,
                        $user,
                        $fileObj,
                        'onedrive',
                        $file['parent_id'],
                        true // Fast Scan (confia no Nome do Arquivo se houver ID)
                    );

                    if ($persisted) {
                        $ok++;
                    } else {
                        $skip++;
                    }
                } catch (\Throwable $e) {
                    $err++;
                    Log::error('OneDrive Import Item Error', [
                        'job_id' => $this->jobId,
                        'file'   => $file['name'] ?? null,
                        'error'  => $e->getMessage(),
                    ]);
                }

                // Throttle UI update (cada 5 itens ou 1s)
                if (($i + 1) % 5 === 0 || (microtime(true) - $lastUpdate) > 1.0) {
                    $cont = $this->updateProgress($this->jobId, [
                        'processed' => $i + 1,
                        'ok'        => $ok,
                        'skip'      => $skip,
                        'err'       => $err,
                        'current'   => $file['name'] ?? '',
                    ]);
                    if (!$cont) return;
                    $lastUpdate = microtime(true);
                }
            }

            $this->finishProgress($this->jobId, [
                'processed'    => $total,
                'current'      => 'Sincronização concluída.',
            ]);

        } catch (\Throwable $e) {
            Log::error('OneDrive Job Error', [
                'job_id'   => $this->jobId,
                'input'    => $this->folderId,
                'error'    => $e->getMessage(),
            ]);

            $this->failProgress($this->jobId, $e);

            throw $e; // 🔥 mantém o 500 honesto
        }
    }


    /**
     * Varre recursivamente colecionando apenas metadados básicos com proteção de ciclo
     */
    private function collectAllFiles(
        string $token,
        string $initialDriveId,
        string $initialFolderId
    ): array
    {
        $allFiles = [];
        // Stack agora armazena [driveId, itemId] para suportar navegação entre drives (atalhos)
        $stack = [[
            'driveId' => $initialDriveId,
            'id'      => $initialFolderId
        ]];

        $visited = [];
        $allowed = ['.nsp', '.nsz', '.xci', '.xcz'];
        $foundIds = []; // Previne duplicados no total

        while (!empty($stack) && count($allFiles) < 10000) {
            $current = array_pop($stack);
            $driveId = $current['driveId'];
            $folderId = $current['id'];

            // Unique key includes driveId to avoid collisions
            $uniqueKey = "{$driveId}!{$folderId}";

            if (isset($visited[$uniqueKey])) continue;
            $visited[$uniqueKey] = true;

            // Endpoint switch: 'me' drive vs specific drives
            if ($driveId === 'me') {
                $baseUrl = "https://graph.microsoft.com/v1.0/me/drive/items/{$folderId}/children";
            } else {
                $baseUrl = "https://graph.microsoft.com/v1.0/drives/{$driveId}/items/{$folderId}/children";
            }

            $url = $baseUrl;
            $page = 1;
            $seenUrls = []; // Proteção contra loops de paginação

            do {
                if ($this->isJobCanceled($this->jobId)) return [];

                if (in_array($url, $seenUrls)) {
                    Log::error("OneDrive Pagination Loop detected", ['job_id' => $this->jobId, 'url' => $url]);
                    break;
                }
                $seenUrls[] = $url;

                // IMPORTANTE: Se o URL já tem query params (nextLink), passamos array vazio no 2º arg
                $hasParams = str_contains($url, '?');
                $requestParams = $hasParams ? [] : [
                    '$select' => 'id,name,size,folder,file,remoteItem,parentReference',
                    '$top'    => 15000,
                ];

                $this->updateProgress($this->jobId, [
                    'total'   => -1, // Sinaliza "Varrendo..." sem mostrar barra proporcional ainda
                    'processed' => count($allFiles),
                    'discovered' => count($allFiles),
                    'scan_page' => $page,
                    'scan_queue' => count($stack),
                    'current' => 'Escaneando OneDrive... (Página ' . $page . ', ' . count($allFiles) . ' jogos encontrados)'
                ]);

                try {
                    $resp = Http::withToken($token)->timeout(30)->get($url, $requestParams);

                    if ($resp->failed()) {
                        Log::warning("OneDrive Scan Page Failed", [
                            'job_id' => $this->jobId,
                            'url'    => $url,
                            'status' => $resp->status(),
                            'body'   => $resp->body()
                        ]);
                        break;
                    }

                    $json = $resp->json();
                    $url = $json['@odata.nextLink'] ?? null;
                    $page++;

                    foreach ($json['value'] ?? [] as $item) {
                        if (isset($foundIds[$item['id']])) continue;

                        // 1. Atalhos ou Itens Remotos
                        if (isset($item['remoteItem'])) {
                            $remote = $item['remoteItem'];

                            // Se for uma pasta remota, adicionamos ao stack para scan recursivo
                            if (isset($remote['folder'])) {
                                $stack[] = [
                                    'driveId' => $remote['parentReference']['driveId'] ?? $driveId,
                                    'id'      => $remote['id']
                                ];
                                continue;
                            }

                            if (isset($remote['file'])) {
                                $item['id']   = $remote['id'];
                                $item['name'] = $remote['name'];
                                $item['size'] = $remote['size'];
                                $item['file'] = $remote['file'];
                            }
                        }

                        // 2. Pasta Normal
                        if (isset($item['folder'])) {
                            $stack[] = [
                                'driveId' => $driveId,
                                'id'      => $item['id']
                            ];
                            continue;
                        }

                        // 3. Arquivo
                        if (!isset($item['file'])) continue;

                        $nameLower = strtolower($item['name']);
                        $isGame = false;
                        foreach ($allowed as $ext) {
                            if (str_ends_with($nameLower, $ext)) {
                                $isGame = true;
                                break;
                            }
                        }

                        if ($isGame) {
                            $foundIds[$item['id']] = true;
                            $item['parent_id'] = $folderId;
                            $allFiles[] = $item;
                        }
                    }

                    if (count($allFiles) >= 10000) break;

                } catch (\Throwable $e) {
                    Log::error("OneDrive Scan loop Error", ['msg' => $e->getMessage()]);
                    break;
                }

            } while ($url);
        }

        return $allFiles;
    }

    /* ==========================
     | HELPERS
     ========================== */

}
