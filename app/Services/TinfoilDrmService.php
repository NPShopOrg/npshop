<?php

namespace App\Services;

use Illuminate\Support\Facades\Log;

class TinfoilDrmService
{
    public function __construct(private TinfoilEncryptor $encryptor)
    {
    }

    /**
     * @param array<string,mixed> $payload
     */
    public function responseFromPayload(array $payload, string $filename = 'index.tfl')
    {
        $json = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('Nao foi possivel serializar payload Tinfoil.');
        }

        $publicKeyPath = $this->resolvePublicKeyPath();
        $useZlib = (bool) config('homebrew.tinfoil_use_zlib', false);

        $tfl = $this->encryptor->buildTflFromString($json, $publicKeyPath, null, $useZlib);

        return response($tfl, 200, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma' => 'no-cache',
        ]);
    }

    private function resolvePublicKeyPath(): string
    {
        $configured = trim((string) config('homebrew.tinfoil_public_key_path', 'storage/app/public.key'));
        if ($configured === '') {
            $configured = 'storage/app/public.key';
        }

        $candidates = [];

        $candidates[] = $configured;
        if (!str_starts_with($configured, '/')) {
            $candidates[] = base_path($configured);
        }

        // Fallbacks comuns em produção para evitar quebra do index.tfl
        $candidates[] = base_path('public/public.key');
        $candidates[] = base_path('config/public.key');
        $candidates[] = base_path('storage/app/public.key');

        foreach ($candidates as $candidate) {
            if (!is_string($candidate) || trim($candidate) === '') {
                continue;
            }

            $resolved = $candidate;
            if (!str_starts_with($resolved, '/')) {
                $resolved = base_path($resolved);
            }

            if (is_file($resolved)) {
                if ($resolved !== (str_starts_with($configured, '/') ? $configured : base_path($configured))) {
                    Log::warning('Usando fallback para chave publica Tinfoil.', [
                        'configured_path' => $configured,
                        'resolved_path' => $resolved,
                    ]);
                }

                return $resolved;
            }
        }

        Log::warning('Chave publica Tinfoil nao encontrada.', [
            'configured_path' => $configured,
            'tried_paths' => array_values(array_unique($candidates)),
        ]);

        throw new \RuntimeException('Chave publica do Tinfoil nao encontrada.');
    }
}
