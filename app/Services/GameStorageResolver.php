<?php

namespace App\Services;

use App\Contracts\FileProviderInterface;
use App\Services\Storage\B2StorageProvider;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\Storage\OneDriveProvider;
use InvalidArgumentException;

class GameStorageResolver
{
    public function resolve(?string $providerName): FileProviderInterface
    {
        $provider = strtolower(trim((string) $providerName));
        $provider = match ($provider) {
            'backblaze', 'backblazeb2', 'backblaze_b2' => 'b2',
            default => $provider,
        };

        return match ($provider) {
            'onedrive' => app(OneDriveProvider::class),
            'b2' => app(B2StorageProvider::class),
            'google', '' => app(GoogleDriveProvider::class),
            default => throw new InvalidArgumentException("Unsupported storage provider [{$provider}]."),
        };
    }
}
