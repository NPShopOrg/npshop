<?php

namespace App\Nintendo\Services;

use App\Contracts\FileProviderInterface;
use App\Models\User;

class NstoolMetaService
{
    public function readFromLocalFile(string $localPath): ?array
    {
        return $this->readLocal($localPath);
    }

    public function readFromProvider(
        FileProviderInterface $provider,
        User $user,
        string $fileId
    ): ?array {
        // Baixa só o início do arquivo (32MB normalmente suficiente)
        $tmp = tempnam(sys_get_temp_dir(), 'nsp_');

        try {
            $bytes = $provider->downloadRange($user, $fileId, 0, 32 * 1024 * 1024);
            if ($bytes === '') return null;

            file_put_contents($tmp, $bytes);

            $result = $this->readLocal($tmp);

            unlink($tmp);

            return $result;

        } catch (\Throwable $e) {
            @unlink($tmp);
            return null;
        }
    }

    private function readLocal(string $localPath): ?array
    {
        if (!is_file($localPath) || filesize($localPath) < 4096) {
            return null;
        }

        $verify = shell_exec("nstool -y " . escapeshellarg($localPath) . " 2>&1");

        if (str_contains($verify, 'FAIL') || str_contains($verify, 'ERROR')) {
            return null;
        }

        $info = shell_exec("nstool -v " . escapeshellarg($localPath) . " 2>&1");

        preg_match('/Title Id:\s*([A-F0-9]{16})/i', $info, $tid);
        preg_match('/Application Id:\s*([A-F0-9]{16})/i', $info, $app);
        preg_match('/Version:\s*([0-9]+)/i', $info, $ver);
        preg_match('/Content Type:\s*(\w+)/i', $info, $type);

        if (empty($tid[1])) return null;
        $selfTid = strtoupper((string) $tid[1]);
        if (!$this->isLikelyCatalogTitleId($selfTid)) {
            return null;
        }

        $mappedType = match (strtolower($type[1] ?? '')) {
            'application'  => 'base',
            'patch'        => 'update',
            'addoncontent' => 'dlc',
            default        => null,
        };

        if (!$mappedType) {
            $suffix = substr($selfTid, -3);
            $mappedType = match (true) {
                $suffix === '000' => 'base',
                $suffix === '800' => 'update',
                default => 'dlc',
            };
        }

        $baseTidFromNstool = strtoupper((string) ($app[1] ?? ''));
        $baseTid = $mappedType === 'base'
            ? $selfTid
            : (
                $this->isLikelyCatalogTitleId($baseTidFromNstool)
                    ? $baseTidFromNstool
                    : substr_replace($selfTid, '000', -3)
            );

        return [
            'type'         => $mappedType,
            'self_titleid' => $selfTid,
            'base_titleid' => $baseTid,
            'version'      => isset($ver[1]) ? (int)$ver[1] : null,
            'source'       => 'nstool',
            'console'      => 'Switch',
        ];
    }

    private function isLikelyCatalogTitleId(string $tid): bool
    {
        $tid = strtoupper(trim($tid));
        if (!preg_match('/^[0-9A-F]{16}$/', $tid)) {
            return false;
        }

        return str_starts_with($tid, '01') || str_starts_with($tid, '05');
    }
}
