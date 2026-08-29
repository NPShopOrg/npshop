<?php

// App/Nintendo/Services/NspSnifferService.php
namespace App\Nintendo\Services;

use App\Nintendo\Adapters\LegacyXCIAdapter;
use App\Nintendo\Contracts\DriveFetcher;
use App\Nintendo\Dto\TitleMeta;
use App\Nintendo\Dto\RomInfo;
use App\Nintendo\Adapters\LegacyNspAdapter;

class NspSnifferService
{
    public function __construct(private DriveFetcher $drive)
    {
    }

    public function peek(string $driveFileId, bool $heavy = false): ?TitleMeta
    {
        if ($heavy) {
            $path = $this->drive->download($driveFileId);
            if ($path && LegacyNspAdapter::supports($path)) {
                try {
                    $ins = new LegacyNspAdapter();
                    $ins->open($path, null);
                    if ($meta = $ins->readTitleMeta()) return $meta;
                } catch (\Throwable $e) {
                    \Log::warning('NspSnifferService: heavy falhou', ['err' => $e->getMessage()]);
                    try {
                        $ins = new LegacyXCIAdapter();
                        $ins->open($path, null);
                        if ($meta = $ins->readTitleMeta()) return $meta;
                    } catch (\Throwable $e) {
                        \Log::warning('NspSnifferService: XCI heavy falhou', ['err' => $e->getMessage()]);

                    }
                }
            }
            // se falhar, cai pro leve
        }

        // LEVE: PFS0 → CNMT.XML → TICKET → nomes internos → filename
        return $this->lightProbe($driveFileId);
    }

    public function romInfo(string $driveFileId): ?RomInfo
    {
        $path = $this->drive->download($driveFileId);
        if ($path && LegacyNspAdapter::supports($path)) {
            try {
                $ins = new LegacyNspAdapter();
                $ins->open($path, null);
                if ($ri = $ins->readRomInfo()) return $ri;
            } catch (\Throwable $e) {
                \Log::warning('NspSnifferService:readRomInfo heavy falhou', ['err' => $e->getMessage()]);
            }
        }
        // fallback parcial
        if ($m = $this->peek($driveFileId, false)) {
            $media = match ($m->metaType) {
                'application' => 128,
                'patch' => 129,
                'addoncontent' => 130,
                default => null
            };
            return new RomInfo([
                'titleId' => $m->titleId, 'humanVersion' => $m->version ? 'v' . $m->version : null,
                'version' => $m->version, 'mediaType' => $media, 'fileType' => 'NSP'
            ]);
        }
        return null;
    }

    /* ---------- LIGHT PROBE COM LOGS ---------- */

    private function lightProbe(string $fileId): ?TitleMeta
    {
        try {
            // Read more bytes to include XCI header (HEAD at 0x100)
            $head = $this->drive->headBytes($fileId, 0x4000);
        } catch (\Throwable $e) {
            \Log::warning('lightProbe: headBytes falhou', ['err' => $e->getMessage()]);
            return null;
        }

        $magic = substr($head, 0, 4);
        $entries = [];
        $dataStart = 0;

        if ($magic === 'PFS0') {
            $hdr = $this->parsePfs0Header($head);
            if (!$hdr['complete']) {
                $head = $this->drive->headBytes($fileId, $hdr['need_bytes']);
                $hdr = $this->parsePfs0Header($head);
            }
            $entries = $hdr['entries'];
            $dataStart = $hdr['header_size'];
        } elseif (substr($head, 0x100, 4) === 'HEAD') {
            // XCI detection
            $u64le = function ($b) {
                $a = unpack('Vlo/Vhi', $b);
                return ($a['hi'] << 32) | $a['lo'];
            };
            $rootOfs = $u64le(substr($head, 0x100 + 0x30, 8));
            $rootSize = $u64le(substr($head, 0x100 + 0x38, 8));

            try {
                // Read Root HFS0
                $hfsHead = $this->drive->range($fileId, $rootOfs, min(0x4000, $rootSize));
                $hdr = $this->parseHfs0Header($hfsHead);
                if (!$hdr['complete']) {
                    $hfsHead = $this->drive->range($fileId, $rootOfs, $hdr['need_bytes']);
                    $hdr = $this->parseHfs0Header($hfsHead);
                }

                // Look for 'secure' partition
                $secure = $this->findFirst($hdr['entries'], fn($e) => $e['name'] === 'secure');
                if ($secure) {
                    $secOfs = $rootOfs + $hdr['header_size'] + $secure['ofs'];
                    $secSize = $secure['size'];

                    // Read Secure HFS0
                    $secHead = $this->drive->range($fileId, $secOfs, min(0x4000, $secSize));
                    $secHdr = $this->parseHfs0Header($secHead);
                    if (!$secHdr['complete']) {
                        $secHead = $this->drive->range($fileId, $secOfs, $secHdr['need_bytes']);
                        $secHdr = $this->parseHfs0Header($secHead);
                    }
                    $entries = $secHdr['entries'];
                    $dataStart = $secOfs + $secHdr['header_size'];
                }
            } catch (\Throwable $e) {
                \Log::info('lightProbe: XCI/HFS0 traversal falhou', ['err' => $e->getMessage()]);
            }
        }

        if (empty($entries)) {
            // No container entries found, fallback to filename
            $name = $this->drive->filename($fileId);
            if ($name && preg_match('/\b([0-9A-F]{16})\b/i', $name, $m)) {
                $tid = strtoupper($m[1]);
                if (!$this->isLikelyCatalogTitleId($tid)) {
                    return null;
                }
                return TitleMeta::fromArray([
                    'metaType' => $this->inferMetaTypeByTid($tid),
                    'titleId' => $tid,
                    'applicationId' => $this->deriveBaseFromTid($tid),
                    'version' => $this->extractVersion($name),
                ]);
            }
            return null;
        }

        // Standard logic for entries (CNMT, Tik, Names)
        // 1) CNMT .xml
        $xml = $this->findFirst($entries, fn($e) => $this->endsWith($e['name'], '.cnmt.xml'));
        if ($xml) {
            $ofs = (int)$xml['ofs'];
            $size = (int)$xml['size'];
            $xmlBytes = $this->drive->range($fileId, $dataStart + $ofs, $size);
            if ($m = $this->parseCnmtXml($xmlBytes)) return $m;
        }

        // 2) Ticket
        $tik = $this->findFirst($entries, fn($e) => $this->endsWith($e['name'], '.tik'));
        $tidFromTik = null;
        if ($tik) {
            $ofs = (int)$tik['ofs'];
            $size = (int)$tik['size'];
            $tikBytes = $this->drive->range($fileId, $dataStart + $ofs, min(0x1000, $size));
            $tidFromTik = $this->parseTicketTitleId($tikBytes);
        }

        // 3) nomes internos
        foreach ($entries as $e) {
            if (preg_match('/\b([0-9A-F]{16})\b/', $e['name'], $m)) {
                $tidSelf = strtoupper($m[1]);
                if (!$this->isLikelyCatalogTitleId($tidSelf)) {
                    continue;
                }
                $baseFromTicket = $tidFromTik && $this->isLikelyCatalogTitleId($tidFromTik)
                    ? $tidFromTik
                    : null;
                return TitleMeta::fromArray([
                    'metaType' => $this->inferMetaTypeByTid($tidSelf),
                    'titleId' => $tidSelf,
                    'applicationId' => $baseFromTicket ?: $this->deriveBaseFromTid($tidSelf),
                    'version' => null,
                ]);
            }
        }

        // 4) fallback filename
        $name = $this->drive->filename($fileId);
        if ($name && preg_match('/\b([0-9A-F]{16})\b/i', $name, $m)) {
            $tid = strtoupper($m[1]);
            if (!$this->isLikelyCatalogTitleId($tid)) {
                return null;
            }
            $baseFromTicket = $tidFromTik && $this->isLikelyCatalogTitleId($tidFromTik)
                ? $tidFromTik
                : null;
            return TitleMeta::fromArray([
                'metaType' => $this->inferMetaTypeByTid($tid),
                'titleId' => $tid,
                'applicationId' => $baseFromTicket ?: $this->deriveBaseFromTid($tid),
                'version' => $this->extractVersion($name),
            ]);
        }

        return null;
    }


    /* ---------- utils (iguais aos seus) ---------- */

    private function parsePfs0Header(string $buf): array
    {
        if (strlen($buf) < 0x10) return ['complete' => false, 'need_bytes' => 0x1000];
        if (substr($buf, 0, 4) !== 'PFS0') return ['complete' => true, 'entries' => [], 'header_size' => 0];

        $u32le = fn($b) => unpack('Vv', $b)['v'];
        $u64le = function ($b) {
            $a = unpack('Vlo/Vhi', $b);
            return (int)(($a['hi'] << 32) | $a['lo']);
        };

        $count = $u32le(substr($buf, 0x4, 4));
        $strSz = $u32le(substr($buf, 0x8, 4));
        $tblSz = $count * 0x18;
        $hdrSz = 0x10 + $tblSz + $strSz;

        if (strlen($buf) < $hdrSz) return ['complete' => false, 'need_bytes' => $hdrSz];

        $entries = [];
        $tbl = substr($buf, 0x10, $tblSz);
        $str = substr($buf, 0x10 + $tblSz, $strSz);
        for ($i = 0; $i < $count; $i++) {
            $off = $i * 0x18;
            $ofs = $u64le(substr($tbl, $off + 0x0, 8));
            $siz = $u64le(substr($tbl, $off + 0x8, 8));
            $sOf = $u32le(substr($tbl, $off + 0x10, 4));
            $name = substr($str, $sOf, strpos($str, "\0", $sOf) - $sOf);
            $entries[] = ['name' => $name, 'ofs' => $ofs, 'size' => $siz];
        }
        return ['complete' => true, 'entries' => $entries, 'header_size' => $hdrSz];
    }

    private function parseHfs0Header(string $buf): array
    {
        if (strlen($buf) < 0x10) return ['complete' => false, 'need_bytes' => 0x1000];
        if (substr($buf, 0, 4) !== 'HFS0') return ['complete' => true, 'entries' => [], 'header_size' => 0];

        $u32le = fn($b) => unpack('Vv', $b)['v'];
        $u64le = function ($b) {
            $a = unpack('Vlo/Vhi', $b);
            return (int)(($a['hi'] << 32) | $a['lo']);
        };

        $count = $u32le(substr($buf, 0x4, 4));
        $strSz = $u32le(substr($buf, 0x8, 4));
        $tblSz = $count * 0x40; // HFS0 entries are 0x40 bytes
        $hdrSz = 0x10 + $tblSz + $strSz;

        if (strlen($buf) < $hdrSz) return ['complete' => false, 'need_bytes' => $hdrSz];

        $entries = [];
        $tbl = substr($buf, 0x10, $tblSz);
        $str = substr($buf, 0x10 + $tblSz, $strSz);
        for ($i = 0; $i < $count; $i++) {
            $off = $i * 0x40;
            $ofs = $u64le(substr($tbl, $off + 0x0, 8));
            $siz = $u64le(substr($tbl, $off + 0x8, 8));
            $sOf = $u32le(substr($tbl, $off + 0x10, 4));
            // HFS0 entry has extra fields (hash, etc.) which we ignore
            $name = substr($str, $sOf, strpos($str, "\0", $sOf) - $sOf);
            $entries[] = ['name' => $name, 'ofs' => $ofs, 'size' => $siz];
        }
        return ['complete' => true, 'entries' => $entries, 'header_size' => $hdrSz];
    }


    private function parseCnmtXml(string $xmlBytes): ?TitleMeta
    {
        if ($xmlBytes === '') return null;
        $xml = @iconv('UTF-8', 'UTF-8//IGNORE', $xmlBytes) ?: $xmlBytes;

        $grab1 = fn(string $pat) => preg_match($pat, $xml, $m) ? $m[1] : null;
        $grab2 = fn(string $pat) => preg_match($pat, $xml, $m) ? $m[2] : null;

        $titleId = $grab1('/<\s*TitleId\s*>\s*([0-9A-Fa-f]{16})\s*<\/\s*TitleId\s*>/i');
        if (!$titleId) {
            $idRaw = $grab1('/<\s*Id\s*>\s*(?:0x)?([0-9A-Fa-f]{16})\s*<\/\s*Id\s*>/i');
            if ($idRaw) $titleId = strtoupper($idRaw);
        }
        $appId = $grab1('/<\s*ApplicationId\s*>\s*([0-9A-Fa-f]{16})\s*<\/\s*ApplicationId\s*>/i');

        $verStr = $grab2('/<\s*(TitleVersion|Version)\s*>\s*(\d+)\s*<\/\s*(TitleVersion|Version)\s*>/i');
        $version = $verStr ? (int)$verStr : null;

        $typeStr = $grab1('/<\s*(Type|ContentMetaType)\s*>\s*(Application|Patch|AddOnContent|Delta)\s*<\/\s*(Type|ContentMetaType)\s*>/i');
        $metaType = match (strtolower((string)$typeStr)) {
            'application' => 'application',
            'patch', 'delta' => 'patch',
            'addoncontent' => 'addoncontent',
            default => null,
        };

        $titleId = $titleId ? strtoupper($titleId) : null;
        $appId = $appId ? strtoupper($appId) : null;

        if ($titleId && !$this->isLikelyCatalogTitleId($titleId)) {
            $titleId = null;
        }
        if ($appId && !$this->isLikelyCatalogTitleId($appId)) {
            $appId = null;
        }

        if (!$titleId && !$appId) return null;

        $applicationId = $appId ?: ($titleId ? $this->deriveBaseFromTid($titleId) : null);
        if (!$metaType && $titleId) $metaType = $this->inferMetaTypeByTid($titleId);

        return TitleMeta::fromArray([
            'metaType' => $metaType,
            'titleId' => $titleId,
            'applicationId' => $applicationId ? strtoupper($applicationId) : null,
            'version' => $version,
        ]);
    }

    private function parseTicketTitleId(string $tik): ?string
    {
        if (strlen($tik) < 0x200) return null;
        $u32be = fn($b) => unpack('Nn', $b)['n'];
        $sigType = $u32be(substr($tik, 0, 4));
        $map = [0x010000 => [0x200, 0x3C], 0x010001 => [0x100, 0x3C], 0x010002 => [0x03C, 0x40], 0x010003 => [0x200, 0x3C], 0x010004 => [0x100, 0x3C], 0x010005 => [0x03C, 0x40], 0x010006 => [0x014, 0x28]];
        if (!isset($map[$sigType])) return null;
        [$sig, $pad] = $map[$sigType];
        $bodyStart = 4 + $sig + $pad;
        if (strlen($tik) < $bodyStart + 0x170) return null;
        $rightsId = substr($tik, $bodyStart + 0x160, 0x10);
        $tid = strtoupper(bin2hex(substr($rightsId, 0, 8)));
        return $this->isLikelyCatalogTitleId($tid) ? $tid : null;
    }

    private function extractVersion(string $name): ?int
    {
        return preg_match('/\[v(\d+)\]/i', $name, $m) ? (int)$m[1] : null;
    }

    private function inferMetaTypeByTid(string $tid): ?string
    {
        if (!$this->isLikelyCatalogTitleId($tid)) {
            return null;
        }
        $s = strtoupper(substr($tid, -3));
        if ($s === '800') return 'patch';
        if ($s === '000') return 'application';
        return 'addoncontent';
    }

    private function isLikelyCatalogTitleId(string $tid): bool
    {
        $tid = strtoupper(trim($tid));
        if (!preg_match('/^[0-9A-F]{16}$/', $tid)) {
            return false;
        }

        return str_starts_with($tid, '01') || str_starts_with($tid, '05');
    }

    private function deriveBaseFromTid(string $tid): string
    {
        $tid = strtoupper($tid);
        if (preg_match('/^0100[0-9A-F]{9}800$/i', $tid)) return substr_replace($tid, '000', -3);
        if (!preg_match('/^0100[0-9A-F]{8}[02468ACE]000$/i', $tid) && preg_match('/^0100[0-9A-F]{12}$/i', $tid)) {
            $dlcBase = substr_replace($tid, '000', -3);
            $nib = substr($dlcBase, 12, 1);
            $val = hexdec($nib);
            $baseNib = strtoupper(dechex(max(0, $val - 1)));
            return substr_replace($dlcBase, $baseNib, -4, 1);
        }
        return $tid;
    }

    private function findFirst(array $it, callable $pred)
    {
        foreach ($it as $k => $v) if ($pred($v, $k)) return $v;
        return null;
    }

    private function endsWith(string $s, string $suf)
    {
        $l = strlen($suf);
        return $l === 0 ? true : substr($s, -$l) === $suf;
    }

    // App/Nintendo/Services/NspSnifferService.php
    public function debugListPfs0(string $fileId): array
    {
        $head = $this->drive->headBytes($fileId, 0x4000);
        if (substr($head, 0, 4) !== 'PFS0') return ['magic' => substr($head, 0, 4), 'entries' => []];

        $hdr = $this->parsePfs0Header($head);
        if (!$hdr['complete']) {
            $need = $hdr['need_bytes'] ?? 0x8000;
            $head = $this->drive->headBytes($fileId, $need);
            $hdr = $this->parsePfs0Header($head);
        }

        return [
            'magic' => 'PFS0',
            'headerSize' => $hdr['header_size'] ?? null,
            'entries' => array_map(fn($e) => [
                'name' => $e['name'], 'ofs' => $e['ofs'], 'size' => $e['size']
            ], $hdr['entries'] ?? []),
        ];
    }

}
