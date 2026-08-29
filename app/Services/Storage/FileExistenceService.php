<?php

namespace App\Services\Storage;

use App\Contracts\FileProviderInterface;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class FileExistenceService
{
    public function exists(
        FileProviderInterface $provider,
        User $user,
        $model,
        string $type = 'game'
    ): bool {
        $fileId = $this->extractFileId($model, $type);
        
        if (empty($fileId)) {
            return false;
        }

        $key = $this->cacheKey($provider, $fileId, $type);

        return Cache::remember($key, now()->addHours(24), function () use ($provider, $user, $fileId) {
            return $provider->fileExists($user, $fileId);
        });
    }

    public function invalidate(FileProviderInterface $provider, $model, string $type = 'game'): void
    {
        $fileId = $this->extractFileId($model, $type);
        if ($fileId) {
            Cache::forget($this->cacheKey($provider, $fileId, $type));
        }
    }

    private function extractFileId($model, string $type): ?string
    {
        if (is_string($model)) {
            return $model;
        }

        return match ($type) {
            'game'   => $model->url,
            'update' => $model->url,
            'dlc'    => $model->url,
            default  => null,
        };
    }

    private function cacheKey(FileProviderInterface $provider, string $fileId, string $type): string
    {
        return 'storage:file_exists:' . $type . ':' . class_basename($provider) . ':' . $fileId;
    }
}
