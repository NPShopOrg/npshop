<?php

namespace App\Services\Game;

class NspMetaReader
{
    public function read(string $filePath): array
    {
        if (!is_file($filePath) || filesize($filePath) < 1024) {
            return ['status' => 'invalid'];
        }

        // Verify rápido (estrutura)
        $verify = shell_exec("nstool -y " . escapeshellarg($filePath) . " 2>&1");

        if (str_contains($verify, 'FAIL') || str_contains($verify, 'ERROR')) {
            return ['status' => 'corrupted'];
        }

        // Metadata
        $info = shell_exec("nstool -v " . escapeshellarg($filePath) . " 2>&1");

        preg_match('/Title Id:\s*([A-F0-9]+)/i', $info, $tid);
        preg_match('/Version:\s*([0-9]+)/i', $info, $ver);
        preg_match('/Content Type:\s*(\w+)/i', $info, $type);

        return [
            'status' => 'valid',
            'titleid' => $tid[1] ?? null,
            'version' => $ver[1] ?? null,
            'type' => $type[1] ?? null, // Application / Patch / AddOnContent
            'size' => filesize($filePath),
        ];
    }
}
