<?php

namespace App\Services;

use App\Models\Save;
use App\Models\SaveVerificationItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class SaveCloudVerificationService
{
    public function verifyForUserPage(int $userId, int $page = 1, int $perPage = 120, bool $onlyMissingCloud = true): array
    {
        $user = User::find($userId);
        if (!$user) {
            return [
                'checked' => 0,
                'relinked' => 0,
                'missing' => 0,
                'errors' => 1,
                'page' => $page,
                'per_page' => $perPage,
                'has_more' => false,
            ];
        }

        $page = max(1, $page);
        $perPage = max(20, min($perPage, 500));

        // Cloud save NATIVO (NSO/olsc) fica FORA da verificação de nuvem: é blob opaco no NOSSO B2, não
        // tem gdrive_file_id por definição -> a verificação o marcaria como "missing" e encheria a lista
        // de itens falsos (e tentaria relinkar no Drive do usuário).
        $query = Save::where('user_id', $user->id)->excludeOlsc()->orderByDesc('created_at')->orderByDesc('id');
        if ($onlyMissingCloud) {
            $query->where(function ($q) {
                $q->whereNull('gdrive_file_id')->orWhere('gdrive_file_id', '');
            });
        }

        $totalTargets = (clone $query)->count();
        $totalPages = max(1, (int)ceil($totalTargets / $perPage));
        $offset = ($page - 1) * $perPage;
        $rows = (clone $query)->skip($offset)->take($perPage)->get();
        $nextExists = (clone $query)->skip($offset + $perPage)->take(1)->exists();

        $summary = [
            'checked' => 0,
            'relinked' => 0,
            'missing' => 0,
            'errors' => 0,
            'discovered' => 0,
            'page' => $page,
            'per_page' => $perPage,
            'total_targets' => $totalTargets,
            'total_pages' => $totalPages,
            'has_more' => $nextExists,
        ];

        foreach ($rows as $save) {
            $summary['checked']++;
            $result = $this->traceSaveAcrossProviders($save, $user);

            if (($result['status'] ?? null) === 'relinked') {
                $summary['relinked']++;
                $save->gdrive_file_id = $result['file_id'];
                $save->gdrive_path = $result['path'];
                $save->storage_provider = $result['provider'];
                $save->save();
            } elseif (($result['status'] ?? null) === 'missing') {
                $summary['missing']++;
                $save->gdrive_file_id = null;
                $save->gdrive_path = null;
                $save->touch();
                $save->save();
            } else {
                $summary['errors']++;
            }

            SaveVerificationItem::updateOrCreate(
                ['user_id' => $user->id, 'save_id' => $save->id],
                [
                    'status' => $result['status'] ?? 'error',
                    'provider_checked' => $result['checked'] ?? [],
                    'found_provider' => $result['provider'] ?? null,
                    'found_file_id' => $result['file_id'] ?? null,
                    'found_path' => $result['path'] ?? null,
                    'expected_path' => $result['expected_path'] ?? $save->path,
                    'message' => $result['message'] ?? 'Falha ao verificar este save.',
                    'checked_at' => now(),
                    'dismissed_at' => null,
                ]
            );
        }

        $summary['discovered'] = $this->discoverAndCreateUntrackedCloudSaves(
            user: $user,
            limit: max(20, min($perPage, 250))
        );

        return $summary;
    }

    protected function traceSaveAcrossProviders(Save $save, User $user): array
    {
        $parts = $this->parseSavePathParts($save->path);
        if (!$parts) {
            $parts = $this->buildFallbackPartsFromSave($save);
        }
        if (empty($parts['user_id'])) {
            $parts['user_id'] = (int)$user->id;
        }

        $checked = [];

        $google = $this->findInGoogleDrive($user, $save, $parts);
        $checked[] = 'google';
        if ($google) {
            return [
                'status' => 'relinked',
                'checked' => $checked,
                'provider' => 'google',
                'file_id' => $google['id'],
                'path' => $google['path'],
                'expected_path' => $parts['normalized_path'],
                'message' => 'Arquivo encontrado no Google Drive e registro relinkado.',
            ];
        }

        $one = $this->findInOneDrive($user, $save, $parts);
        $checked[] = 'onedrive';
        if ($one) {
            return [
                'status' => 'relinked',
                'checked' => $checked,
                'provider' => 'onedrive',
                'file_id' => $one['id'],
                'path' => $one['path'],
                'expected_path' => $parts['normalized_path'],
                'message' => 'Arquivo encontrado no OneDrive e registro relinkado.',
            ];
        }

        $local = $this->findInLocalStorage($save, $parts);
        $checked[] = 'storage';

        if ($local) {
            $uploaded = $this->uploadLocalSaveToCloud($user, $save, $parts, $local);
            if ($uploaded) {
                return [
                    'status' => 'relinked',
                    'checked' => $checked,
                    'provider' => $uploaded['provider'],
                    'file_id' => $uploaded['file_id'],
                    'path' => $uploaded['path'],
                    'expected_path' => $parts['normalized_path'],
                    'message' => 'Save localizado no storage local e restaurado para a nuvem automaticamente.',
                ];
            }

            return [
                'status' => 'missing',
                'checked' => $checked,
                'expected_path' => $parts['normalized_path'],
                'message' => 'Save encontrado no storage local, mas falhou o upload para provider. Verifique token/permissao da nuvem.',
            ];
        }

        return [
            'status' => 'missing',
            'checked' => $checked,
            'expected_path' => $parts['normalized_path'],
            'message' => 'Nao encontrado em Google/OneDrive nem no storage local. Revise as pastas provaveis (NPShop/Saves/...) e reenvie o ZIP pelo site.',
        ];
    }

    protected function parseSavePathParts(?string $rawPath): ?array
    {
        $path = ltrim(str_replace('\\', '/', trim((string)$rawPath)), '/');
        if ($path === '') {
            return null;
        }

        if (str_starts_with($path, 'saves/')) {
            $path = substr($path, 6);
        }

        $parts = explode('/', $path);
        if (count($parts) >= 5 && strtolower($parts[0]) === 'users' && is_numeric($parts[1] ?? null)) {
            return [
                'device' => 'UNKNOWNDEVICE',
                'title' => strtoupper(trim((string)$parts[2])),
                'slot' => 'default',
                'timestamp' => trim((string)$parts[3]),
                'filename' => trim((string)$parts[4]),
                'normalized_path' => $path,
                'user_id' => (int)$parts[1],
            ];
        }

        if (count($parts) < 5) {
            return null;
        }

        return [
            'device' => $parts[0],
            'title' => $parts[1],
            'slot' => $parts[2],
            'timestamp' => $parts[3],
            'filename' => $parts[4],
            'normalized_path' => $path,
        ];
    }

    protected function buildFallbackPartsFromSave(Save $save): array
    {
        $device = trim((string)$save->device_id);
        $title = strtoupper(trim((string)$save->title_id));
        $slot = trim((string)$save->slot_name);
        $timestamp = (string)optional($save->created_at)->format('Ymd_His');
        $filename = trim((string)basename((string)$save->path));

        if ($device === '') $device = 'UNKNOWNDEVICE';
        if ($title === '') $title = 'UNKNOWNTITLE';
        if ($slot === '') $slot = 'unknown_slot';
        if ($timestamp === '') $timestamp = now()->format('Ymd_His');
        if ($filename === '' || $filename === '.' || $filename === '..') $filename = 'latest.zip';

        return [
            'device' => $device,
            'title' => $title,
            'slot' => $slot,
            'timestamp' => $timestamp,
            'filename' => $filename,
            'normalized_path' => "users/{$save->user_id}/{$title}/{$timestamp}/{$filename}",
            'user_id' => (int)$save->user_id,
        ];
    }

    protected function findInLocalStorage(Save $save, array $parts): ?array
    {
        $rawPath = ltrim(str_replace('\\', '/', trim((string)$save->path)), '/');
        $legacySynthetic = "{$parts['device']}/{$parts['title']}/{$parts['slot']}/{$parts['timestamp']}/{$parts['filename']}";
        $userSynthetic = !empty($parts['user_id'])
            ? "users/{$parts['user_id']}/{$parts['title']}/{$parts['timestamp']}/{$parts['filename']}"
            : null;

        $variants = array_values(array_unique(array_filter([
            $rawPath !== '' ? $rawPath : null,
            $legacySynthetic,
            $userSynthetic,
            str_starts_with($rawPath, 'saves/') ? substr($rawPath, 6) : null,
            str_starts_with($rawPath, 'app/') ? substr($rawPath, 4) : null,
            str_starts_with($rawPath, 'public/') ? substr($rawPath, 7) : null,
            'saves/' . $legacySynthetic,
            $userSynthetic ? ('saves/' . $userSynthetic) : null,
        ])));

        $candidateDisks = array_values(array_unique(array_filter([
            'saves',
            config('filesystems.default', 'local'),
            'local',
        ])));

        foreach ($candidateDisks as $diskName) {
            foreach ($variants as $variant) {
                try {
                    if (!Storage::disk($diskName)->exists($variant)) {
                        continue;
                    }

                    $size = (int)Storage::disk($diskName)->size($variant);
                    if ((int)$save->size_bytes > 0 && $size > 0 && (int)$save->size_bytes !== $size) {
                        continue;
                    }

                    return [
                        'disk' => $diskName,
                        'path' => $variant,
                        'size' => $size,
                        'filename' => basename($variant),
                    ];
                } catch (\Throwable $e) {
                    continue;
                }
            }
        }

        return null;
    }

    protected function uploadLocalSaveToCloud(User $user, Save $save, array $parts, array $local): ?array
    {
        $disk = (string)($local['disk'] ?? '');
        $path = (string)($local['path'] ?? '');
        if ($disk === '' || $path === '') {
            return null;
        }

        try {
            $bytes = Storage::disk($disk)->get($path);
        } catch (\Throwable $e) {
            Log::warning('Local storage read failed during cloud restore', [
                'save_id' => $save->id,
                'disk' => $disk,
                'path' => $path,
                'err' => $e->getMessage(),
            ]);
            return null;
        }

        if ($bytes === '') {
            return null;
        }

        $filename = trim((string)($parts['filename'] ?? basename($path)));
        if ($filename === '') {
            $filename = 'latest.zip';
        }

        $pathParts = ['NPShop', 'Saves', 'users', (string)($parts['user_id'] ?? $user->id), $parts['title'], $parts['timestamp']];
        $mime = trim((string)($save->content_type ?? 'application/zip')) ?: 'application/zip';
        $preferred = (string)($user->save_storage_provider ?? 'google');
        $providers = $preferred === 'onedrive' ? ['onedrive', 'google'] : ['google', 'onedrive'];

        foreach ($providers as $provider) {
            try {
                if ($provider === 'google' && !empty($user->google_token)) {
                    $gctl = app(\App\Http\Controllers\GoogleDriveController::class);
                    $res = $gctl->driveUploadBytesForUser(
                        $user->id,
                        $bytes,
                        $filename,
                        $mime,
                        $pathParts
                    );
                    if (!empty($res['id'])) {
                        return [
                            'provider' => 'google',
                            'file_id' => (string)$res['id'],
                            'path' => implode('/', [...$pathParts, $filename]),
                        ];
                    }
                }

                if ($provider === 'onedrive' && !empty($user->onedrive_token)) {
                    $ctl = app(\App\Http\Controllers\OneDriveController::class);
                    $res = $ctl->onedriveUploadBytesForUser($user->id, $bytes, $filename, $pathParts);
                    if (!empty($res['id'])) {
                        return [
                            'provider' => 'onedrive',
                            'file_id' => (string)$res['id'],
                            'path' => (string)($res['path'] ?? implode('/', [...$pathParts, $filename])),
                        ];
                    }
                }
            } catch (\Throwable $e) {
                Log::warning('Local save upload to cloud failed', [
                    'save_id' => $save->id,
                    'provider' => $provider,
                    'err' => $e->getMessage(),
                ]);
            }
        }

        return null;
    }

    protected function findInGoogleDrive(User $user, Save $save, array $parts): ?array
    {
        try {
            $provider = app(\App\Services\Storage\GoogleDriveProvider::class);
            $drive = $provider->driveFor($user);
            if (!$drive) {
                return null;
            }

            foreach ($this->cloudBaseCandidates($parts) as $baseSegments) {
                $slotFolderId = $this->googleFindFolderChain($drive, $baseSegments);
                if (!$slotFolderId) {
                    continue;
                }

                $candidateNames = array_values(array_unique([
                    $parts['filename'],
                    'latest.zip',
                    $parts['slot'] . '.zip',
                ]));

                $timestampFolderId = $this->googleFindFolderChain($drive, [...$baseSegments, $parts['timestamp']]);
                if ($timestampFolderId) {
                    $file = $this->googleFindFileInFolder($drive, $timestampFolderId, $candidateNames, (int)$save->size_bytes);
                    if ($file) {
                        return [
                            'id' => $file['id'],
                            'path' => implode('/', [...$baseSegments, $parts['timestamp'], $file['name']]),
                        ];
                    }
                }

                $res = $drive->files->listFiles([
                    'q' => "'{$slotFolderId}' in parents and mimeType = 'application/vnd.google-apps.folder' and trashed = false",
                    'fields' => 'files(id,name)',
                    'pageSize' => 60,
                    'supportsAllDrives' => true,
                    'includeItemsFromAllDrives' => true,
                    'spaces' => 'drive',
                ]);

                foreach ($res->getFiles() as $folder) {
                    $file = $this->googleFindFileInFolder($drive, $folder->getId(), $candidateNames, (int)$save->size_bytes);
                    if ($file) {
                        return [
                            'id' => $file['id'],
                            'path' => implode('/', [...$baseSegments, $folder->getName(), $file['name']]),
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Manual verify Google failed', [
                'save_id' => $save->id,
                'err' => $e->getMessage(),
            ]);
        }

        return null;
    }

    protected function googleFindFolderChain($drive, array $segments): ?string
    {
        $parent = 'root';
        foreach ($segments as $seg) {
            $name = str_replace("'", "\\'", trim((string)$seg));
            if ($name === '') {
                return null;
            }

            $res = $drive->files->listFiles([
                'q' => "name = '{$name}' and mimeType = 'application/vnd.google-apps.folder' and '{$parent}' in parents and trashed = false",
                'fields' => 'files(id,name)',
                'pageSize' => 1,
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
                'spaces' => 'drive',
            ]);

            $files = $res->getFiles();
            if (empty($files)) {
                return null;
            }

            $parent = $files[0]->getId();
        }

        return $parent;
    }

    protected function googleFindFileInFolder($drive, string $folderId, array $candidateNames, int $size): ?array
    {
        foreach ($candidateNames as $nameRaw) {
            $name = str_replace("'", "\\'", trim((string)$nameRaw));
            if ($name === '') {
                continue;
            }

            $res = $drive->files->listFiles([
                'q' => "name = '{$name}' and '{$folderId}' in parents and trashed = false",
                'fields' => 'files(id,name,size)',
                'pageSize' => 5,
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
                'spaces' => 'drive',
            ]);

            foreach ($res->getFiles() as $f) {
                if ($size <= 0 || (int)$f->getSize() === $size) {
                    return [
                        'id' => $f->getId(),
                        'name' => $f->getName(),
                    ];
                }
            }
        }

        return null;
    }

    protected function findInOneDrive(User $user, Save $save, array $parts): ?array
    {
        try {
            $provider = app(\App\Services\Storage\OneDriveProvider::class);
            $token = $provider->ensureBearer($user);
            if (!$token) {
                return null;
            }

            foreach ($this->cloudBaseCandidates($parts) as $baseSegments) {
                $slotFolderId = $this->onedriveFindFolderChain($token, $baseSegments);
                if (!$slotFolderId) {
                    continue;
                }

                $candidateNames = array_values(array_unique([
                    $parts['filename'],
                    'latest.zip',
                    $parts['slot'] . '.zip',
                ]));

                $timestampFolderId = $this->onedriveFindFolderChain($token, [...$baseSegments, $parts['timestamp']]);
                if ($timestampFolderId) {
                    $file = $this->onedriveFindFileInFolder($token, $timestampFolderId, $candidateNames, (int)$save->size_bytes);
                    if ($file) {
                        return [
                            'id' => $file['id'],
                            'path' => implode('/', [...$baseSegments, $parts['timestamp'], $file['name']]),
                        ];
                    }
                }

                foreach ($this->onedriveListChildren($token, $slotFolderId, 'id,name,folder') as $item) {
                    if (!isset($item['folder'])) {
                        continue;
                    }
                    $file = $this->onedriveFindFileInFolder($token, (string)$item['id'], $candidateNames, (int)$save->size_bytes);
                    if ($file) {
                        return [
                            'id' => (string)$file['id'],
                            'path' => implode('/', [...$baseSegments, (string)$item['name'], (string)$file['name']]),
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Manual verify OneDrive failed', [
                'save_id' => $save->id,
                'err' => $e->getMessage(),
            ]);
        }

        return null;
    }

    protected function onedriveFindFolderChain(string $token, array $segments): ?string
    {
        $parent = 'root';
        foreach ($segments as $segmentRaw) {
            $segment = trim((string)$segmentRaw);
            if ($segment === '') {
                return null;
            }

            $foundId = null;
            $children = $parent === 'root'
                ? $this->onedriveListRootChildren($token, 'id,name,folder')
                : $this->onedriveListChildren($token, $parent, 'id,name,folder');

            foreach ($children as $item) {
                if (($item['name'] ?? null) === $segment && isset($item['folder'])) {
                    $foundId = (string)$item['id'];
                    break;
                }
            }

            if (!$foundId) {
                return null;
            }

            $parent = $foundId;
        }

        return $parent;
    }

    protected function onedriveFindFileInFolder(string $token, string $folderId, array $candidateNames, int $size): ?array
    {
        foreach ($this->onedriveListChildren($token, $folderId, 'id,name,size,file') as $item) {
            if (!isset($item['file'])) {
                continue;
            }
            $name = (string)($item['name'] ?? '');
            if (!in_array($name, $candidateNames, true)) {
                continue;
            }
            if ($size > 0 && (int)($item['size'] ?? 0) !== $size) {
                continue;
            }

            return [
                'id' => (string)$item['id'],
                'name' => $name,
            ];
        }

        return null;
    }

    protected function cloudBaseCandidates(array $parts): array
    {
        $userId = (string)($parts['user_id'] ?? '');

        $candidates = [];
        if ($userId !== '') {
            $candidates[] = ['NPShop', 'Saves', 'users', $userId, $parts['title']];
        }
        $candidates[] = ['NPShop', 'Saves', $parts['device'], $parts['title'], $parts['slot']];
        $candidates[] = ['NPShop', 'Saves', 'web', $parts['device'], $parts['title'], $parts['slot']];

        return $candidates;
    }

    protected function discoverAndCreateUntrackedCloudSaves(User $user, int $limit = 120): int
    {
        $created = 0;
        $targets = Save::where('user_id', $user->id)
            ->whereNotNull('device_id')
            ->whereNotNull('title_id')
            ->whereNotNull('slot_name')
            ->select('device_id', 'title_id', 'slot_name')
            ->distinct()
            ->limit(600)
            ->get();

        if (!$targets->isEmpty()) {
            foreach ($targets as $target) {
                $device = trim((string)$target->device_id);
                $title = trim((string)$target->title_id);
                $slot = trim((string)$target->slot_name);
                if ($device === '' || $title === '' || $slot === '') {
                    continue;
                }

                foreach ($this->cloudBaseCandidates([
                    'device' => $device,
                    'title' => $title,
                    'slot' => $slot,
                    'user_id' => $user->id,
                ]) as $base) {
                    $created += $this->discoverGoogleForBase($user, $device, $title, $slot, $base, $limit - $created);
                    if ($created >= $limit) return $created;
                    $created += $this->discoverOneDriveForBase($user, $device, $title, $slot, $base, $limit - $created);
                    if ($created >= $limit) return $created;
                }
            }
        }

        // Fallback: sem alvo prévio no banco (ou descoberta parcial), varre a raiz padrão do provedor.
        if ($created < $limit) {
            $created += $this->discoverGoogleByRoot($user, $limit - $created);
        }
        if ($created < $limit) {
            $created += $this->discoverOneDriveByRoot($user, $limit - $created);
        }

        return $created;
    }

    protected function discoverGoogleForBase(User $user, string $device, string $title, string $slot, array $baseSegments, int $remaining): int
    {
        if ($remaining <= 0) return 0;

        try {
            $provider = app(\App\Services\Storage\GoogleDriveProvider::class);
            $drive = $provider->driveFor($user);
            if (!$drive) return 0;

            $slotFolderId = $this->googleFindFolderChain($drive, $baseSegments);
            if (!$slotFolderId) return 0;

            $created = 0;
            foreach ($this->googleListChildren($drive, $slotFolderId, true, 200) as $tsFolder) {
                $ts = (string)$tsFolder->getName();
                foreach ($this->googleListChildren($drive, (string)$tsFolder->getId(), false, 200) as $f) {
                    if ($created >= $remaining) return $created;
                    $mime = (string)($f->getMimeType() ?? '');
                    if ($mime === 'application/vnd.google-apps.folder') continue;
                    $name = (string)$f->getName();
                    $fileId = (string)$f->getId();
                    $size = (int)$f->getSize();
                    $cloudPath = implode('/', [...$baseSegments, $ts, $name]);
                    $created += $this->createDiscoveredRecordIfMissing(
                        user: $user,
                        provider: 'google',
                        fileId: $fileId,
                        cloudPath: $cloudPath,
                        device: $device,
                        title: $title,
                        slot: $slot,
                        timestamp: $ts,
                        filename: $name,
                        size: $size
                    );
                }
            }

            return $created;
        } catch (\Throwable $e) {
            Log::warning('Google discovery failed', ['user_id' => $user->id, 'err' => $e->getMessage()]);
            return 0;
        }
    }

    protected function discoverOneDriveForBase(User $user, string $device, string $title, string $slot, array $baseSegments, int $remaining): int
    {
        if ($remaining <= 0) return 0;

        try {
            $provider = app(\App\Services\Storage\OneDriveProvider::class);
            $token = $provider->ensureBearer($user);
            if (!$token) return 0;

            $slotFolderId = $this->onedriveFindFolderChain($token, $baseSegments);
            if (!$slotFolderId) return 0;

            $created = 0;
            foreach ($this->onedriveListChildren($token, $slotFolderId, 'id,name,folder') as $folder) {
                if (!isset($folder['folder'])) continue;
                $ts = (string)($folder['name'] ?? '');
                $folderId = (string)($folder['id'] ?? '');
                if ($folderId === '' || $ts === '') continue;

                foreach ($this->onedriveListChildren($token, $folderId, 'id,name,size,file') as $item) {
                    if ($created >= $remaining) return $created;
                    if (!isset($item['file'])) continue;
                    $fileId = (string)($item['id'] ?? '');
                    $name = (string)($item['name'] ?? '');
                    $size = (int)($item['size'] ?? 0);
                    if ($fileId === '' || $name === '') continue;

                    $cloudPath = implode('/', [...$baseSegments, $ts, $name]);
                    $created += $this->createDiscoveredRecordIfMissing(
                        user: $user,
                        provider: 'onedrive',
                        fileId: $fileId,
                        cloudPath: $cloudPath,
                        device: $device,
                        title: $title,
                        slot: $slot,
                        timestamp: $ts,
                        filename: $name,
                        size: $size
                    );
                }
            }

            return $created;
        } catch (\Throwable $e) {
            Log::warning('OneDrive discovery failed', ['user_id' => $user->id, 'err' => $e->getMessage()]);
            return 0;
        }
    }

    protected function discoverGoogleByRoot(User $user, int $remaining): int
    {
        if ($remaining <= 0) return 0;

        try {
            $provider = app(\App\Services\Storage\GoogleDriveProvider::class);
            $drive = $provider->driveFor($user);
            if (!$drive) return 0;

            $rootVariants = [
                ['NPShop', 'Saves'],
                ['NPSHOP', 'Saves'],
            ];

            $created = 0;
            foreach ($rootVariants as $segments) {
                $savesRootId = $this->googleFindFolderChain($drive, $segments);
                if (!$savesRootId) {
                    continue;
                }

                $created += $this->discoverGoogleUnderSavesRoot($user, $drive, $savesRootId, $remaining - $created);
                if ($created >= $remaining) {
                    break;
                }
            }

            return $created;
        } catch (\Throwable $e) {
            Log::warning('Google root discovery failed', ['user_id' => $user->id, 'err' => $e->getMessage()]);
            return 0;
        }
    }

    protected function discoverGoogleUnderSavesRoot(User $user, $drive, string $savesRootId, int $remaining): int
    {
        if ($remaining <= 0) return 0;

        $created = 0;
        foreach ($this->googleListChildren($drive, $savesRootId, true, 200) as $deviceFolder) {
            if ($created >= $remaining) return $created;
            $device = (string)$deviceFolder->getName();
            $deviceId = (string)$deviceFolder->getId();
            if (strtolower($device) === 'web') {
                foreach ($this->googleListChildren($drive, $deviceId, true, 200) as $nestedDeviceFolder) {
                    if ($created >= $remaining) return $created;
                    $created += $this->discoverGoogleForDeviceFolder(
                        $user,
                        $drive,
                        (string)$nestedDeviceFolder->getName(),
                        (string)$nestedDeviceFolder->getId(),
                        $remaining - $created
                    );
                }
                continue;
            }

            $created += $this->discoverGoogleForDeviceFolder($user, $drive, $device, $deviceId, $remaining - $created);
        }

        return $created;
    }

    protected function discoverGoogleForDeviceFolder(User $user, $drive, string $device, string $deviceFolderId, int $remaining): int
    {
        if ($remaining <= 0) return 0;

        $created = 0;
        foreach ($this->googleListChildren($drive, $deviceFolderId, true, 200) as $titleFolder) {
            if ($created >= $remaining) return $created;
            $title = strtoupper((string)$titleFolder->getName());
            $titleFolderId = (string)$titleFolder->getId();

            if (!preg_match('/^[A-F0-9]{16}$/', $title)) {
                continue;
            }

            foreach ($this->googleListChildren($drive, $titleFolderId, true, 200) as $slotFolder) {
                if ($created >= $remaining) return $created;
                $slot = (string)$slotFolder->getName();
                $slotFolderId = (string)$slotFolder->getId();

                foreach ($this->googleListChildren($drive, $slotFolderId, true, 200) as $tsFolder) {
                    if ($created >= $remaining) return $created;
                    $ts = (string)$tsFolder->getName();
                    $tsFolderId = (string)$tsFolder->getId();

                    foreach ($this->googleListChildren($drive, $tsFolderId, false, 200) as $file) {
                        if ($created >= $remaining) return $created;
                        if ((string)$file->getMimeType() === 'application/vnd.google-apps.folder') {
                            continue;
                        }

                        $name = (string)$file->getName();
                        $fileId = (string)$file->getId();
                        $size = (int)$file->getSize();
                        $cloudPath = "NPShop/Saves/{$device}/{$title}/{$slot}/{$ts}/{$name}";

                        $created += $this->createDiscoveredRecordIfMissing(
                            user: $user,
                            provider: 'google',
                            fileId: $fileId,
                            cloudPath: $cloudPath,
                            device: $device,
                            title: $title,
                            slot: $slot,
                            timestamp: $ts,
                            filename: $name,
                            size: $size
                        );
                    }
                }
            }
        }

        return $created;
    }

    protected function discoverOneDriveByRoot(User $user, int $remaining): int
    {
        if ($remaining <= 0) return 0;

        try {
            $provider = app(\App\Services\Storage\OneDriveProvider::class);
            $token = $provider->ensureBearer($user);
            if (!$token) return 0;

            $rootVariants = [
                ['NPShop', 'Saves'],
                ['NPSHOP', 'Saves'],
            ];

            $created = 0;
            foreach ($rootVariants as $segments) {
                $savesRootId = $this->onedriveFindFolderChain($token, $segments);
                if (!$savesRootId) {
                    continue;
                }

                $created += $this->discoverOneDriveUnderSavesRoot($user, $token, $savesRootId, $remaining - $created);
                if ($created >= $remaining) {
                    break;
                }
            }

            return $created;
        } catch (\Throwable $e) {
            Log::warning('OneDrive root discovery failed', ['user_id' => $user->id, 'err' => $e->getMessage()]);
            return 0;
        }
    }

    protected function discoverOneDriveUnderSavesRoot(User $user, string $token, string $savesRootId, int $remaining): int
    {
        if ($remaining <= 0) return 0;

        $created = 0;
        foreach ($this->onedriveListChildren($token, $savesRootId, 'id,name,folder') as $deviceFolder) {
            if (!isset($deviceFolder['folder'])) continue;
            if ($created >= $remaining) return $created;

            $device = (string)($deviceFolder['name'] ?? '');
            $deviceId = (string)($deviceFolder['id'] ?? '');
            if ($device === '' || $deviceId === '') continue;

            if (strtolower($device) === 'web') {
                foreach ($this->onedriveListChildren($token, $deviceId, 'id,name,folder') as $nestedDeviceFolder) {
                    if (!isset($nestedDeviceFolder['folder'])) continue;
                    if ($created >= $remaining) return $created;
                    $created += $this->discoverOneDriveForDeviceFolder(
                        $user,
                        $token,
                        (string)($nestedDeviceFolder['name'] ?? ''),
                        (string)($nestedDeviceFolder['id'] ?? ''),
                        $remaining - $created
                    );
                }
                continue;
            }

            $created += $this->discoverOneDriveForDeviceFolder($user, $token, $device, $deviceId, $remaining - $created);
        }

        return $created;
    }

    protected function discoverOneDriveForDeviceFolder(User $user, string $token, string $device, string $deviceFolderId, int $remaining): int
    {
        if ($remaining <= 0 || $device === '' || $deviceFolderId === '') return 0;

        $created = 0;
        foreach ($this->onedriveListChildren($token, $deviceFolderId, 'id,name,folder') as $titleFolder) {
            if (!isset($titleFolder['folder'])) continue;
            if ($created >= $remaining) return $created;
            $title = strtoupper((string)($titleFolder['name'] ?? ''));
            $titleFolderId = (string)($titleFolder['id'] ?? '');
            if ($titleFolderId === '' || !preg_match('/^[A-F0-9]{16}$/', $title)) continue;

            foreach ($this->onedriveListChildren($token, $titleFolderId, 'id,name,folder') as $slotFolder) {
                if (!isset($slotFolder['folder'])) continue;
                if ($created >= $remaining) return $created;
                $slot = (string)($slotFolder['name'] ?? '');
                $slotFolderId = (string)($slotFolder['id'] ?? '');
                if ($slotFolderId === '' || $slot === '') continue;

                foreach ($this->onedriveListChildren($token, $slotFolderId, 'id,name,folder') as $tsFolder) {
                    if (!isset($tsFolder['folder'])) continue;
                    if ($created >= $remaining) return $created;
                    $ts = (string)($tsFolder['name'] ?? '');
                    $tsFolderId = (string)($tsFolder['id'] ?? '');
                    if ($tsFolderId === '' || $ts === '') continue;

                    foreach ($this->onedriveListChildren($token, $tsFolderId, 'id,name,size,file') as $file) {
                        if (!isset($file['file'])) continue;
                        if ($created >= $remaining) return $created;
                        $fileId = (string)($file['id'] ?? '');
                        $name = (string)($file['name'] ?? '');
                        $size = (int)($file['size'] ?? 0);
                        if ($fileId === '' || $name === '') continue;

                        $cloudPath = "NPShop/Saves/{$device}/{$title}/{$slot}/{$ts}/{$name}";
                        $created += $this->createDiscoveredRecordIfMissing(
                            user: $user,
                            provider: 'onedrive',
                            fileId: $fileId,
                            cloudPath: $cloudPath,
                            device: $device,
                            title: $title,
                            slot: $slot,
                            timestamp: $ts,
                            filename: $name,
                            size: $size
                        );
                    }
                }
            }
        }

        return $created;
    }

    protected function googleListChildren($drive, string $parentId, bool $foldersOnly = false, int $pageSize = 200): array
    {
        $out = [];
        $pageToken = null;

        do {
            $q = "'{$parentId}' in parents and trashed = false";
            if ($foldersOnly) {
                $q .= " and mimeType = 'application/vnd.google-apps.folder'";
            }

            $params = [
                'q' => $q,
                'fields' => 'nextPageToken,files(id,name,size,mimeType)',
                'pageSize' => max(1, min($pageSize, 1000)),
                'supportsAllDrives' => true,
                'includeItemsFromAllDrives' => true,
                'spaces' => 'drive',
            ];
            if (!empty($pageToken)) {
                $params['pageToken'] = $pageToken;
            }

            $res = $drive->files->listFiles($params);
            $out = array_merge($out, $res->getFiles() ?: []);
            $pageToken = $res->getNextPageToken();
        } while (!empty($pageToken));

        return $out;
    }

    protected function onedriveListChildren(string $token, string $parentId, string $select): array
    {
        $all = [];
        $nextUrl = "https://graph.microsoft.com/v1.0/me/drive/items/{$parentId}/children";
        $query = [
            '$select' => $select,
            '$top' => 200,
        ];

        while (!empty($nextUrl)) {
            $resp = Http::withToken($token)->get($nextUrl, $query);
            if (!$resp->successful()) {
                break;
            }

            $json = $resp->json();
            $all = array_merge($all, $json['value'] ?? []);
            $nextUrl = (string)($json['@odata.nextLink'] ?? '');
            $query = [];
        }

        return $all;
    }

    protected function onedriveListRootChildren(string $token, string $select): array
    {
        $all = [];
        $nextUrl = 'https://graph.microsoft.com/v1.0/me/drive/root/children';
        $query = [
            '$select' => $select,
            '$top' => 200,
        ];

        while (!empty($nextUrl)) {
            $resp = Http::withToken($token)->get($nextUrl, $query);
            if (!$resp->successful()) {
                break;
            }

            $json = $resp->json();
            $all = array_merge($all, $json['value'] ?? []);
            $nextUrl = (string)($json['@odata.nextLink'] ?? '');
            $query = [];
        }

        return $all;
    }

    protected function createDiscoveredRecordIfMissing(
        User $user,
        string $provider,
        string $fileId,
        string $cloudPath,
        string $device,
        string $title,
        string $slot,
        string $timestamp,
        string $filename,
        int $size
    ): int {
        $exists = Save::where('user_id', $user->id)
            ->where('storage_provider', $provider)
            ->where('gdrive_file_id', $fileId)
            ->exists();
        if ($exists) {
            return 0;
        }

        $gameName = $this->resolveGameName($user->id, $title);
        $syntheticPath = "users/{$user->id}/{$title}/{$timestamp}/{$filename}";

        $save = Save::create([
            'user_id' => $user->id,
            'device_id' => $device,
            'title_id' => $title,
            'game_name' => $gameName,
            'slot_name' => $slot,
            'size_bytes' => max(0, $size),
            'sha256' => hash('sha256', $provider . ':' . $fileId),
            'path' => $syntheticPath,
            'gdrive_file_id' => $fileId,
            'gdrive_path' => $cloudPath,
            'storage_provider' => $provider,
            'content_type' => 'application/zip',
        ]);

        SaveVerificationItem::updateOrCreate(
            ['user_id' => $user->id, 'save_id' => $save->id],
            [
                'status' => 'discovered',
                'provider_checked' => [$provider],
                'found_provider' => $provider,
                'found_file_id' => $fileId,
                'found_path' => $cloudPath,
                'expected_path' => $syntheticPath,
                'message' => 'Arquivo encontrado no provider e registrado automaticamente no banco.',
                'checked_at' => now(),
                'dismissed_at' => null,
            ]
        );

        return 1;
    }

    protected function resolveGameName(int $userId, string $titleId): string
    {
        $name = (string)(
            Save::where('user_id', $userId)
                ->where('title_id', $titleId)
                ->whereNotNull('game_name')
                ->orderByDesc('created_at')
                ->value('game_name')
        );
        if ($name !== '') return $name;

        $game = DB::table('games')->where('titleid', strtoupper($titleId))->first();
        if ($game && !empty($game->name)) {
            return (string)$game->name;
        }

        return 'Unknown';
    }
}
