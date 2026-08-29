<?php
namespace App\Nintendo\Adapters;

use App\Nintendo\Contracts\ArchiveInspector;
use App\Nintendo\Dto\RomInfo;
use App\Nintendo\Dto\TitleMeta;

class LegacyXCIAdapter implements ArchiveInspector
{
    private string $path;

    private static function requireLibs(): void
    {
        static $loaded = false;
        if ($loaded) return;
        $base = public_path('libs/XCI/lib');
        foreach (['AES.php','IVFC.php','NCA.php','XCI.php','PFS0.php','ROMFS.php','Utils.php','XCI.php'] as $f) {
            $p = $base.DIRECTORY_SEPARATOR.$f;
            if (is_file($p)) require_once $p;
        }
        $loaded = true;
    }

    public static function supports(string $path): bool
    {
        $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        return $ext === 'xci' || $ext === 'xcz';
    }

    public function open(string $path, ?array $keys = null): void
    {
        self::requireLibs();
        $this->path = $path;
    }

    public function readTitleMeta(): ?TitleMeta
    {
        // A classe XCI do projeto tem getHeaderInfo() e getInfo()
        $XCI = new \XCI($this->path, null);
        $XCI->getHeaderInfo();
        $info = $XCI->getInfo(); // stdClass

        $tid  = !empty($info->titleId) ? strtoupper($info->titleId) : null;
        $ver  = isset($info->version) ? (int)$info->version : null;
        $meta = $this->inferMetaTypeByTid($tid);
        $app  = $tid ? $this->deriveBaseFromTid($tid, $meta) : null;

        return TitleMeta::fromArray([
            'metaType' => $meta,
            'titleId' => $tid,
            'applicationId' => $app,
            'version' => $ver
        ]);
    }

    public function readRomInfo(): ?RomInfo
    {
        $XCI = new \XCI($this->path, null);
        $XCI->getHeaderInfo();
        $i = $XCI->getInfo();

        return new RomInfo([
            'title'        => $i->name         ?? null,
            'publisher'    => $i->publisher    ?? null,
            'titleId'      => !empty($i->titleId)? strtoupper($i->titleId) : null,
            'humanVersion' => $i->humanVersion ?? null,
            'version'      => isset($i->version)? (int)$i->version : null,
            'mediaType'    => $i->mediaType    ?? null,
            'fileType'     => 'XCI',
            'sdk'          => $i->sdkVersion   ?? null,
            'titleKey'     => $i->titleKey     ?? null,
            'gameIcon'     => $i->gameIcon     ?? null,
        ]);
    }

    private function inferMetaTypeByTid(?string $tid): ?string
    {
        if (!$tid || strlen($tid)!==16) return null;
        $s = strtoupper(substr($tid, -3));
        if ($s==='800') return 'patch';
        if ($s==='000') return 'application';
        return 'addoncontent';
    }

    private function deriveBaseFromTid(string $tid, ?string $metaType): string
    {
        $tid = strtoupper($tid);
        if (preg_match('/^0100[0-9A-F]{9}800$/i', $tid)) {
            return substr_replace($tid,'000',-3);
        }
        // dlc rule from indexer
        if (!preg_match('/^0100[0-9A-F]{8}[02468ACE]000$/i', $tid) && !preg_match('/^0100[0-9A-F]{9}800$/i',$tid)) {
            $dlcBase = substr_replace($tid,'000',-3);
            $nib = substr($dlcBase, 12, 1);
            $val = hexdec($nib);
            $baseNib = strtoupper(dechex(max(0,$val-1)));
            return substr_replace($dlcBase, $baseNib, -4, 1);
        }
        return $tid;
    }
}
