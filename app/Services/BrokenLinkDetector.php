<?php

namespace App\Services;

use App\Models\BrokenReport;
use App\Models\Game;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class BrokenLinkDetector
{
    public function __construct(
        private readonly GameStorageResolver $storageResolver,
        private readonly GameMirrorService $mirrorService
    )
    {
    }

    /**
     * @return array{broken:bool,reason:?string,http_code:?int,skipped?:bool}
     */
    public function test(Game $game): array
    {
        $cacheKey = "broken-detector:tested:game:{$game->id}";
        if (!Cache::add($cacheKey, now()->timestamp, 3600)) {
            return [
                'broken' => false,
                'reason' => 'recently_tested',
                'http_code' => null,
                'skipped' => true,
            ];
        }

        $owner = $game->user ?: User::find($game->user_id);
        if (!$owner) {
            return [
                'broken' => true,
                'reason' => 'exception',
                'http_code' => null,
            ];
        }

        $fileId = (string) ($game->url ?? '');
        if ($fileId === '') {
            return [
                'broken' => true,
                'reason' => 'empty_file',
                'http_code' => null,
            ];
        }

        $candidates = $this->resolveCandidates($game, $owner, $fileId);
        $results = [];

        foreach ($candidates as $candidate) {
            $result = $this->testCandidate(
                owner: $candidate['owner'],
                providerName: $candidate['provider'],
                fileId: $candidate['file_id'],
                expectedSize: (int) ($candidate['expected_size'] ?? 0),
                filename: (string) ($candidate['filename'] ?? '')
            );
            $results[] = $result;

            if (($result['broken'] ?? true) === false) {
                return [
                    'broken' => false,
                    'reason' => null,
                    'http_code' => $result['http_code'] ?? null,
                ];
            }
        }

        foreach ($results as $result) {
            if (($result['http_code'] ?? null) === 404) {
                return [
                    'broken' => true,
                    'reason' => '404',
                    'http_code' => 404,
                ];
            }
        }

        $last = end($results);
        return [
            'broken' => true,
            'reason' => $last['reason'] ?? 'range_fail',
            'http_code' => $last['http_code'] ?? null,
        ];
    }

    /**
     * Testa apenas o arquivo original informado, sem fallback para mirrors.
     *
     * @return array{broken:bool,reason:?string,http_code:?int,skipped?:bool}
     */
    public function testOriginalOnly(Game $game): array
    {
        $owner = $game->user ?: User::find($game->user_id);
        if (!$owner) {
            return [
                'broken' => true,
                'reason' => 'exception',
                'http_code' => null,
            ];
        }

        $fileId = (string) ($game->url ?? '');
        if ($fileId === '') {
            return [
                'broken' => true,
                'reason' => 'empty_file',
                'http_code' => null,
            ];
        }

        $provider = $this->normalizeProvider((string) ($game->storage_provider ?? 'google'));
        if ($provider === 'b2') {
            return [
                'broken' => false,
                'reason' => 'b2_skipped',
                'http_code' => null,
                'skipped' => true,
            ];
        }

        return $this->testCandidate(
            owner: $owner,
            providerName: $provider,
            fileId: $fileId,
            expectedSize: (int) ($game->fileSize ?? 0),
            filename: (string) ($game->filename ?? '')
        );
    }

    /**
     * Validação para reports manuais/app: baixa header e exige magic PFS0.
     *
     * @return array{broken:bool,reason:?string,http_code:?int,skipped?:bool}
     */
    public function testUserReport(Game $game): array
    {
        $owner = $game->user ?: User::find($game->user_id);
        if (!$owner) {
            return [
                'broken' => true,
                'reason' => 'exception',
                'http_code' => null,
            ];
        }

        $fileId = (string) ($game->url ?? '');
        if ($fileId === '') {
            return [
                'broken' => true,
                'reason' => 'empty_file',
                'http_code' => null,
            ];
        }

        $filename = strtolower(trim((string) ($game->filename ?? '')));
        if ($filename !== '' && !str_ends_with($filename, '.nsp')) {
            // Arquivos não-NSP não têm header PFS0; delega para teste padrão.
            return $this->test($game);
        }

        $candidates = $this->resolveCandidates($game, $owner, $fileId);
        if (empty($candidates)) {
            return [
                'broken' => true,
                'reason' => 'provider_unavailable',
                'http_code' => null,
            ];
        }

        $results = [];
        foreach ($candidates as $candidate) {
            $result = $this->testPfs0Candidate(
                owner: $candidate['owner'],
                providerName: $candidate['provider'],
                fileId: $candidate['file_id'],
                expectedSize: (int) ($candidate['expected_size'] ?? 0),
            );

            $results[] = $result;
            if (($result['broken'] ?? true) === false) {
                return [
                    'broken' => false,
                    'reason' => null,
                    'http_code' => $result['http_code'] ?? null,
                ];
            }
        }

        foreach ($results as $result) {
            if (($result['http_code'] ?? null) === 404) {
                return [
                    'broken' => true,
                    'reason' => '404',
                    'http_code' => 404,
                ];
            }
        }

        $last = end($results);
        return [
            'broken' => true,
            'reason' => $last['reason'] ?? 'range_fail',
            'http_code' => $last['http_code'] ?? null,
        ];
    }

    /**
     * @return array<int,array{owner:User,provider:string,file_id:string,expected_size:int,filename:string}>
     */
    private function resolveCandidates(Game $game, User $owner, string $fileId): array
    {
        $candidates = [[
            'owner' => $owner,
            'provider' => $this->normalizeProvider((string) ($game->storage_provider ?? 'google')),
            'file_id' => $fileId,
            'expected_size' => (int) ($game->fileSize ?? 0),
            'filename' => (string) ($game->filename ?? ''),
        ]];

        $titleId = trim((string) ($game->titleid ?? ''));
        if ($titleId !== '') {
            $mirrors = $this->mirrorService->activeMirrorsByTitleId($titleId, (int) $game->id, 8);
            foreach ($mirrors as $share) {
                $mirrorGame = $share->game;
                if (!$mirrorGame || trim((string) ($mirrorGame->url ?? '')) === '') {
                    continue;
                }

                $mirrorOwner = $mirrorGame->user ?: User::find($mirrorGame->user_id);
                if (!$mirrorOwner) {
                    continue;
                }

                $candidates[] = [
                    'owner' => $mirrorOwner,
                    'provider' => $this->normalizeProvider((string) ($mirrorGame->storage_provider ?? 'google')),
                    'file_id' => (string) $mirrorGame->url,
                    'expected_size' => (int) ($mirrorGame->fileSize ?? 0),
                    'filename' => (string) ($mirrorGame->filename ?? ''),
                ];
            }
        }

        $deduped = [];
        foreach ($candidates as $candidate) {
            $key = $candidate['owner']->id . '|' . strtolower(trim((string) $candidate['provider'])) . '|' . trim((string) $candidate['file_id']);
            $deduped[$key] = $candidate;
        }

        $filtered = array_values($deduped);

        return $filtered;
    }

    private function normalizeProvider(?string $provider): string
    {
        $value = strtolower(trim((string) $provider));
        return $value === '' ? 'google' : $value;
    }

    /**
     * @return array{broken:bool,reason:?string,http_code:?int}
     */
    private function testCandidate(
        User $owner,
        string $providerName,
        string $fileId,
        int $expectedSize = 0,
        string $filename = ''
    ): array {
        $provider = $this->storageResolver->resolve($providerName);

        try {
            if (!$provider->fileExists($owner, $fileId)) {
                return [
                    'broken' => true,
                    'reason' => '404',
                    'http_code' => 404,
                ];
            }

            $link = $provider->createPublicLink($owner, $fileId);
            if (is_string($link) && $link !== '') {
                $isGoogle = $providerName === 'google';
                $response = Http::timeout($isGoogle ? 8 : 5)
                    ->connectTimeout($isGoogle ? 3 : 2)
                    ->retry($isGoogle ? 2 : 1, 250, function (\Throwable $exception): bool {
                        return $exception instanceof ConnectionException;
                    })
                    ->withHeaders([
                        'Range' => 'bytes=0-1024',
                    ])
                    ->withOptions([
                        'http_errors' => false,
                        'allow_redirects' => true,
                    ])
                    ->get($link);

                $status = $response->status();

                if ($status === 404) {
                    return [
                        'broken' => true,
                        'reason' => '404',
                        'http_code' => 404,
                    ];
                }

                if (in_array($status, [401, 403], true)) {
                    return [
                        'broken' => true,
                        'reason' => (string) $status,
                        'http_code' => $status,
                    ];
                }

                if ($status >= 500) {
                    return [
                        'broken' => true,
                        'reason' => 'timeout',
                        'http_code' => $status,
                    ];
                }

                $body = (string) $response->body();
                if (strlen($body) < 32) {
                    return [
                        'broken' => true,
                        'reason' => 'empty_file',
                        'http_code' => $status > 0 ? $status : null,
                    ];
                }

                return [
                    'broken' => false,
                    'reason' => null,
                    'http_code' => $status > 0 ? $status : null,
                ];
            }

            $bytes = $provider->downloadRange($owner, $fileId, 0, 1024);
            if (strlen($bytes) < 32) {
                return [
                    'broken' => true,
                    'reason' => 'range_fail',
                    'http_code' => null,
                ];
            }

            return [
                'broken' => false,
                'reason' => null,
                'http_code' => null,
            ];
        } catch (ConnectionException $e) {
            report($e);
            return [
                'broken' => true,
                'reason' => 'timeout',
                'http_code' => null,
            ];
        } catch (\Throwable $e) {
            report($e);
            return [
                'broken' => true,
                'reason' => 'exception',
                'http_code' => null,
            ];
        }
    }

    /**
     * @return array{broken:bool,reason:?string,http_code:?int}
     */
    private function testPfs0Candidate(
        User $owner,
        string $providerName,
        string $fileId,
        int $expectedSize = 0
    ): array {
        $provider = $this->storageResolver->resolve($providerName);

        try {
            if (!$provider->fileExists($owner, $fileId)) {
                return [
                    'broken' => true,
                    'reason' => '404',
                    'http_code' => 404,
                ];
            }

            $status = null;
            $remoteSize = max(0, $expectedSize);
            $blob = '';
            $link = $provider->createPublicLink($owner, $fileId);

            if (is_string($link) && $link !== '') {
                $response = Http::timeout(10)
                    ->withHeaders([
                        'Range' => 'bytes=0-32767',
                    ])
                    ->withOptions([
                        'http_errors' => false,
                        'allow_redirects' => true,
                    ])
                    ->get($link);

                $status = $response->status();

                if ($status === 404) {
                    return [
                        'broken' => true,
                        'reason' => '404',
                        'http_code' => 404,
                    ];
                }

                if (!in_array($status, [200, 206], true)) {
                    return [
                        'broken' => true,
                        'reason' => 'range_fail',
                        'http_code' => $status > 0 ? $status : null,
                    ];
                }

                $blob = (string) $response->body();
                $remoteSize = $this->resolveRemoteSizeFromHeaders($response->headers(), $remoteSize);
            } else {
                $blob = $provider->downloadRange($owner, $fileId, 0, 32767);
            }

            if (strlen($blob) < 16 || substr($blob, 0, 4) !== 'PFS0') {
                return [
                    'broken' => true,
                    'reason' => BrokenReport::REASON_BUNNY_INVALID_PFS0,
                    'http_code' => $status,
                ];
            }

            $requiredEnd = $this->extractPfs0RequiredEnd($blob);
            if ($requiredEnd > 0 && $remoteSize > 0 && $requiredEnd > $remoteSize) {
                return [
                    'broken' => true,
                    'reason' => BrokenReport::REASON_BUNNY_PFS0_TRUNCATED,
                    'http_code' => $status,
                ];
            }

            return [
                'broken' => false,
                'reason' => null,
                'http_code' => $status,
            ];
        } catch (ConnectionException $e) {
            report($e);
            return [
                'broken' => true,
                'reason' => 'timeout',
                'http_code' => null,
            ];
        } catch (\Throwable $e) {
            report($e);
            return [
                'broken' => true,
                'reason' => 'exception',
                'http_code' => null,
            ];
        }
    }

    /**
     * @param  array<string, array<int, string>>  $headers
     */
    private function resolveRemoteSizeFromHeaders(array $headers, int $fallback = 0): int
    {
        $contentRange = $headers['Content-Range'][0] ?? $headers['content-range'][0] ?? '';
        if (preg_match('/\/(\d+)$/', (string) $contentRange, $match)) {
            return (int) ($match[1] ?? 0);
        }

        $contentLength = $headers['Content-Length'][0] ?? $headers['content-length'][0] ?? '';
        if (is_numeric($contentLength)) {
            return (int) $contentLength;
        }

        return max(0, $fallback);
    }

    private function extractPfs0RequiredEnd(string $blob): int
    {
        if (strlen($blob) < 0x10 || substr($blob, 0, 4) !== 'PFS0') {
            return 0;
        }

        $fileCount = $this->readUInt32LE($blob, 4);
        $stringTableSize = $this->readUInt32LE($blob, 8);
        if ($fileCount <= 0 || $fileCount > 512) {
            return 0;
        }

        $entriesOffset = 0x10;
        $entriesSize = $fileCount * 0x18;
        $dataOffset = $entriesOffset + $entriesSize + $stringTableSize;
        if (strlen($blob) < ($entriesOffset + $entriesSize)) {
            return 0;
        }

        $maxEnd = 0;
        for ($i = 0; $i < $fileCount; $i++) {
            $entryOffset = $entriesOffset + ($i * 0x18);
            $fileOffset = $this->readUInt64LE($blob, $entryOffset);
            $fileSize = $this->readUInt64LE($blob, $entryOffset + 8);
            if ($fileSize <= 0) {
                continue;
            }

            $end = $dataOffset + $fileOffset + $fileSize;
            if ($end > $maxEnd) {
                $maxEnd = $end;
            }
        }

        return $maxEnd;
    }

    private function readUInt32LE(string $blob, int $offset): int
    {
        $chunk = substr($blob, $offset, 4);
        if (strlen($chunk) !== 4) {
            return 0;
        }

        $value = unpack('Vv', $chunk);
        return (int) ($value['v'] ?? 0);
    }

    private function readUInt64LE(string $blob, int $offset): int
    {
        $chunk = substr($blob, $offset, 8);
        if (strlen($chunk) !== 8) {
            return 0;
        }

        $parts = unpack('Vlow/Vhigh', $chunk);
        $low = (int) ($parts['low'] ?? 0);
        $high = (int) ($parts['high'] ?? 0);

        return (int) ($low + ($high * 4294967296));
    }
}
