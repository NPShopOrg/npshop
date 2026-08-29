<?php
namespace App\Nintendo\Services;

use App\Nintendo\Contracts\DriveFetcher;
use App\Nintendo\Dto\TitleMeta;

final class FilenameHeuristics
{
    public static function fromDriveLight(DriveFetcher $drive, string $fileId): ?TitleMeta
    {
        // 1) tente PFS0 + CNMT XML + TIK (você já tem os parsers prontos; pode colar aqui)
        // 2) fallback: filename (regexs) — abaixo apenas o fallback de exemplo:

        $name = $drive->filename($fileId);
        if (!$name) return null;

        $version = null;
        if (preg_match('/\[v(\d+)\]/i', $name, $mv)) $version = (int)$mv[1];

        preg_match_all('/\b([0-9A-F]{16})\b/i', $name, $all);
        $ids = array_map('strtoupper', $all[1] ?? []);
        $pick = null;
        $suf = fn($tid)=>strtoupper(substr($tid, -3));
        foreach ($ids as $tid) if ($suf($tid)==='800') { $pick=$tid; break; }
        if (!$pick) foreach ($ids as $tid) { $s=$suf($tid); if($s!=='000'&&$s!=='800'){ $pick=$tid; break; } }
        if (!$pick) foreach ($ids as $tid) if ($suf($tid)==='000') { $pick=$tid; break; }

        $metaType = $pick ? (['800'=>'patch','000'=>'application'][$suf($pick)] ?? 'addoncontent') : null;
        $app = $pick ? self::deriveBase($pick, $metaType) : null;

        return TitleMeta::fromArray($metaType, $pick, $app, $version);
    }

    private static function deriveBase(string $tid, ?string $metaType): string
    {
        $tid = strtoupper($tid);
        if (preg_match('/^0100[0-9A-F]{9}800$/i', $tid)) {
            return substr_replace($tid,'000',-3);
        }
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
