<?php

namespace App\Services;

use Illuminate\Support\Str;
use ZipArchive;

class SwitchSaveIntake
{
    public function inferFromZipBytes(string $bytes, string $originalName = 'save.zip'): array
    {
        // Grava em tmp para o ZipArchive
        $tmp = tempnam(sys_get_temp_dir(), 'svz_') . '.zip';
        file_put_contents($tmp, $bytes);

        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true) {
            @unlink($tmp);
            return ['ok' => false, 'error' => 'invalid_zip'];
        }

        $files = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i) ?? '';
            if ($name === '' || str_ends_with($name, '/')) continue;
            $files[] = $name;
        }

        // Heurísticas
        $fmt        = 'unknown';
        $titleId    = null;   // 16 hex
        $accountUid = null;   // 16~20 dígitos ou "UserName"
        $slotName   = null;   // nome legível (quando existir)
        $gameName   = null;
        $saveMeta   = null;

        // 1) Padrões clássicos:
        //   - JKSV/<GameName> [<TitleId>]/<AccountOrUser>/...
        //   - Checkpoint/saves/<TitleId>/<AccountOrUser>/...
        //   - EdiZon/<TitleId>/<AccountOrUser>/backup/...
        foreach ($files as $p) {
            $n = str_replace('\\', '/', $p);

            // TitleID por path [A-F0-9]{16}
            if (!$titleId && preg_match('#([A-Fa-f0-9]{16})#', $n, $m)) {
                $titleId = strtoupper($m[1]);
            }

            // JKSV padrão: "JKSV/<GameName> [TITLEID]/<Account>/(...)""
            if (stripos($n, 'JKSV/') === 0) {
                $fmt = 'jksv';
                if (!$gameName && preg_match('#^JKSV/([^/\[]+)\s*\[([A-Fa-f0-9]{16})\]/#', $n, $m)) {
                    $gameName = trim($m[1]);
                    $titleId  = strtoupper($m[2]);
                }
                if (!$accountUid && preg_match('#^JKSV/[^/]+/\[[A-Fa-f0-9]{16}\]/([^/]+)/#', $n, $m)) {
                    $accountUid = $m[1];
                }
            }

            // Checkpoint: ".../Checkpoint/saves/<TitleId>/<Account>/..."
            if (stripos($n, 'Checkpoint/') !== false) {
                $fmt = 'checkpoint';
                if (preg_match('#Checkpoint/saves/([A-Fa-f0-9]{16})/([^/]+)/#', $n, $m)) {
                    $titleId    = strtoupper($m[1]);
                    $accountUid = $accountUid ?: $m[2];
                }
            }

            // EdiZon: "EdiZon/<TitleId>/<Account>/..."
            if (stripos($n, 'EdiZon/') === 0) {
                $fmt = 'edizon';
                if (preg_match('#^EdiZon/([A-Fa-f0-9]{16})/([^/]+)/#', $n, $m)) {
                    $titleId    = strtoupper($m[1]);
                    $accountUid = $accountUid ?: $m[2];
                }
            }

            // NPShop/Homebrew: ".save_meta" (Binário)
            if (strcasecmp(basename($n), '.save_meta') === 0) {
                $raw = $zip->getFromName($n);
                if ($raw && strlen($raw) >= 80) {
                    $meta = unpack('Vmagic/Vrevision/Papplication_id/Puid_low/Puid_high/Psave_data_size/Pjournal_size/Csave_data_type/Csave_data_rank/vsave_data_index/Powner_id/Ptimestamp/Vspace_id/a16reserved', $raw);
                    if (($meta['magic'] ?? 0) === 0x53415645) {
                        $fmt = 'npshop_switch';
                        $titleId = strtoupper(sprintf('%016X', $meta['application_id']));
                        $accountUid = strtoupper(sprintf('%016X%016X', $meta['uid_high'] ?? 0, $meta['uid_low'] ?? 0));
                        $saveMeta = $meta;
                    }
                }
            }

            // Raw Save: "save.dat"
            if (strcasecmp(basename($n), 'save.dat') === 0) {
                $fmt = 'raw';
            }

            // Alguns pacotes incluem "saveinfo.json" ou metadados:
            if (!$slotName && preg_match('#(^|/)saveinfo\.json$#i', $n)) {
                $raw = $zip->getFromName($n);
                if ($raw) {
                    $meta = json_decode($raw, true);
                    if (is_array($meta)) {
                        $slotName   = $meta['slot_name']   ?? $slotName;
                        $accountUid = $meta['account_uid'] ?? $accountUid;
                        $gameName   = $meta['game_name']   ?? $gameName;
                        if (!$titleId && !empty($meta['title_id']) && preg_match('/^[A-F0-9]{16}$/i', $meta['title_id'])) {
                            $titleId = strtoupper($meta['title_id']);
                        }
                    }
                }
            }
        }

        // Fallbacks: tenta tirar TitleID de "<GameName> [TITLEID].zip"
        if (!$titleId && preg_match('#\[([A-Fa-f0-9]{16})\]#', $originalName, $m)) {
            $titleId = strtoupper($m[1]);
        }

        // Normalizações
        if ($accountUid !== null) {
            $accountUid = trim($accountUid);
            $accountUid = Str::limit($accountUid, 64, '');
            $accountUid = $accountUid === '' ? null : $accountUid;
        }
        if ($slotName !== null) {
            $slotName = trim($slotName);
            $slotName = Str::limit($slotName, 100, '');
            $slotName = $slotName === '' ? null : $slotName;
        }

        @unlink($tmp);

        // Resultado
        $result = [
            'ok'          => true,
            'format'      => $fmt,
            'title_id'    => $titleId,
            'account_uid' => $accountUid,
            'slot_name'   => $slotName,
            'game_name'   => $gameName,
            'meta'        => $saveMeta,
        ];

        // Sinaliza se conseguiu identificar o essencial (TitleID)
        $result['identifiable'] = !empty($titleId);

        return $result;
    }
}
