<?php

namespace Tests\Unit;

use App\Contracts\FileProviderInterface;
use App\Models\User;
use App\Services\GameFileHandler;
use App\Services\Storage\Dto\StorageFile;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

class GameFileHandlerForwarderStrictHeaderTest extends TestCase
{
    public function test_it_accepts_forwarder_metadata_from_filename_even_with_strict_header_check(): void
    {
        $handler = new GameFileHandler();
        $provider = new class implements FileProviderInterface {
            public function authUrl(Request $request): string { return ''; }
            public function handleOAuthCallback(Request $request, User $user): void {}
            public function ensureBearer(User $user): ?string { return null; }
            public function disconnect(User $user): void {}
            public function listFolders(User $user, string $parentId = 'root'): array { return []; }
            public function getFolderMeta(User $user, ?string $id): ?array { return null; }
            public function listFolderFiles(User $user, string $folderId): array { return []; }
            public function getFileMeta(User $user, string $fileId): ?StorageFile { return null; }
            public function downloadRange(User $user, string $fileId, int $start, int $length): string { return ''; }
            public function streamFile(User $user, Request $req, string $fileId, ?string $filename = null): Response { throw new \RuntimeException('not implemented'); }
            public function fileExists(User $user, string $fileId): bool { return true; }
            public function createPublicLink(User $user, string $fileId): ?string { return null; }
        };

        $meta = $handler->resolveMetadataPublic(
            provider: $provider,
            user: new User(),
            file: new StorageFile(
                id: 'tests/forwarder/strict-' . uniqid('', true),
                name: 'My Retro Game [0500123456789000].nsp',
                size: 1024,
                mimeType: 'application/octet-stream',
                parentId: 'tests/forwarder'
            ),
            fastScan: false,
            allowSyntheticFallback: false,
            enforceHeaderCheck: true
        );

        $this->assertSame('base', $meta['type']);
        $this->assertSame('0500123456789000', $meta['self_titleid']);
        $this->assertSame('0500123456789000', $meta['base_titleid']);
    }
}

