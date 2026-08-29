<?php

// App/Nintendo/Adapters/LegacyNspAdapter.php
namespace App\Nintendo\Adapters;

use App\Nintendo\Contracts\ArchiveInspector;
use App\Nintendo\Dto\RomInfo;
use App\Nintendo\Dto\TitleMeta;

class LegacyNspAdapter implements ArchiveInspector
{
    private \NSP $nsp;

    public static function supports(string $path): bool
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if ($ext === 'nsz') return true;
        
        // arquivo .nsp com magic PFS0 no offset 0
        $fh = @fopen($path, 'rb');
        if (!$fh) return false;
        $hdr = fread($fh, 4);
        fclose($fh);
        return $hdr === "PFS0";
    }

    public function open(string $path, ?array $keys = null): void
    {
        if (!class_exists(\NSP::class)) {
            throw new \RuntimeException("NSP class not available");
        }

        // Keys canônicas (94 keys de NCA, mais completas):
        $keysPath = base_path('prod.keys');

        if (!is_file($keysPath)) {
            \Log::warning('LegacyNspAdapter: prod.keys não encontrado', ['expected' => $keysPath]);
        } else {
            putenv("NINTENDO_KEYS_PATH={$keysPath}");
        }

        // algumas libs exigem openssl/mbstring
        if (!extension_loaded('openssl')) {
            \Log::warning('LegacyNspAdapter: extensão openssl ausente');
        }
        if (!extension_loaded('mbstring')) {
            \Log::warning('LegacyNspAdapter: extensão mbstring ausente');
        }

        // Abra e leia header — isso não deveria exigir titlekey
        $this->nsp = new \NSP($path, $keysPath);
        $this->nsp->getHeaderInfo();
        try {
            \Log::info('LegacyNspAdapter: entries', ['list' => $this->nsp->getFileList()]);
        } catch (\Throwable $e) {
        }

    }

    public function readTitleMeta(): ?TitleMeta
    {
        try {
            $info = $this->nsp->getInfo(); // pode tentar extrair control/cnmt
        } catch (\Throwable $e) {
            \Log::warning('LegacyNspAdapter:getInfo falhou', ['err' => $e->getMessage()]);
            $info = null;
        }

        // Se getInfo falhar (ex.: título sem ticket/titlekey), tente metadados mínimos
        $titleId = $info->titleId ?? null;
        $version = isset($info->version) ? (int)$info->version : null;
        if (!$titleId) {
            // procure TitleId em nomes internos:
            try {
                $entries = $this->nsp->getFileList(); // deve listar pfs0 entries
                foreach ($entries as $name) {
                    if (preg_match('/\b([0-9A-F]{16})\b/i', $name, $m)) {
                        $titleId = strtoupper($m[1]);
                        break;
                    }
                }
            } catch (\Throwable $e) {
                \Log::warning('LegacyNspAdapter:getFileList falhou', ['err' => $e->getMessage()]);
            }
        }

        if (!$titleId) return null;

        $metaType = $this->inferMetaTypeByTid($titleId);
        $appId = $this->deriveBaseFromTid($titleId);

        return TitleMeta::fromArray([
            'metaType' => $metaType,           // application|patch|addoncontent
            'titleId' => $titleId,            // self
            'applicationId' => $appId,              // base id
            'version' => $version,
        ]);
    }

    public function readRomInfo(): ?RomInfo
    {
        try {
            $info = $this->nsp->getInfo();
            return new RomInfo([
                'title' => $info->name ?? null,
                'publisher' => $info->publisher ?? null,
                'titleId' => $info->titleId ?? null,
                'humanVersion' => $info->humanVersion ?? (isset($info->version) ? 'v' . $info->version : null),
                'version' => $info->version ?? null,
                'mediaType' => $info->mediaType ?? null, // 128/129/130
                'fileType' => 'NSP',
                'sdk' => $info->sdkVersion ?? null,
                'titleKey' => $info->titleKey ?? null,
                'gameIcon' => $info->gameIcon ?? null,
            ]);
        } catch (\Throwable $e) {
            \Log::warning('LegacyNspAdapter:readRomInfo falhou', ['err' => $e->getMessage()]);
            return null;
        }
    }

    private function inferMetaTypeByTid(string $tid): ?string
    {
        $s = strtoupper(substr($tid, -3));
        if ($s === '800') return 'patch';
        if ($s === '000') return 'application';
        return 'addoncontent';
    }

    private function deriveBaseFromTid(string $tid): string
    {
        $tid = strtoupper($tid);
        // update → …000
        if (preg_match('/^0100[0-9A-F]{9}800$/i', $tid)) {
            return substr_replace($tid, '000', -3);
        }
        // dlc → regra do indexer
        if (!preg_match('/^0100[0-9A-F]{8}[02468ACE]000$/i', $tid) && preg_match('/^0100[0-9A-F]{12}$/i', $tid)) {
            $dlcBase = substr_replace($tid, '000', -3);
            $nibble = substr($dlcBase, 12, 1);
            $val = hexdec($nibble);
            $baseNib = strtoupper(dechex(max(0, $val - 1)));
            return substr_replace($dlcBase, $baseNib, -4, 1);
        }
        return $tid;
    }
}
