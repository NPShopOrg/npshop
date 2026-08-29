<?php

namespace App\Nintendo\Services;

use App\Contracts\FileProviderInterface;
use App\Models\User;
use App\Nintendo\Contracts\DriveFetcher;

class GenericProviderFetcher implements DriveFetcher
{
    private ?string $cachedName = null;

    public function __construct(
        private FileProviderInterface $provider,
        private User $user
    ) {}

    public function headBytes(string $fileId, int $length = 0x4000): string
    {
        return $this->range($fileId, 0, $length);
    }

    public function range(string $fileId, int $start, int $length): string
    {
        return $this->provider->downloadRange($this->user, $fileId, $start, $length);
    }

    public function download(string $fileId): ?string
    {
        // Para sniffer completo (raro), baixamos via chunks
        // Por simplificação, o sniffer geralmente usa apenas ranges pequenos.
        // Se precisarmos do full download, teríamos que implementar stream to temp file.
        // Por ora, retornamos null pois NspSnifferService usa peek (range) na maioria das vezes.
        return null; 
    }

    public function filename(string $fileId): ?string
    {
        if ($this->cachedName) return $this->cachedName;

        $meta = $this->provider->getFileMeta($this->user, $fileId);
        $this->cachedName = $meta?->name;
        return $this->cachedName;
    }
}
