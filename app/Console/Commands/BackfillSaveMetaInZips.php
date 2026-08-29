<?php

namespace App\Console\Commands;

use App\Models\Save;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class BackfillSaveMetaInZips extends Command
{
    protected $signature = 'saves:backfill-meta
        {--user_id= : Processa apenas saves de um usuario}
        {--limit=0 : Limite maximo de registros}
        {--dry-run : Apenas simula, sem gravar alteracoes}
        {--force : Regrava .save_meta mesmo quando ja existir}';

    protected $description = 'Varre saves locais e injeta .save_meta nos ZIPs que nao possuem o arquivo';

    public function handle(): int
    {
        $userId = (int)$this->option('user_id');
        $limit = max(0, (int)$this->option('limit'));
        $dryRun = (bool)$this->option('dry-run');
        $force = (bool)$this->option('force');

        $query = Save::query()
            ->whereNotNull('path')
            ->where('path', '!=', '')
            ->orderBy('id');

        if ($userId > 0) {
            $query->where('user_id', $userId);
        }

        $total = (clone $query)->count();
        if ($limit > 0) {
            $total = min($total, $limit);
        }

        if ($total <= 0) {
            $this->info('Nada para processar.');
            return self::SUCCESS;
        }

        $this->info("Iniciando varredura de {$total} save(s)...");

        $processed = 0;
        $fixed = 0;
        $alreadyOk = 0;
        $notFound = 0;
        $invalidZip = 0;
        $writeFail = 0;
        $errors = 0;

        foreach ($query->cursor() as $save) {
            if ($limit > 0 && $processed >= $limit) {
                break;
            }
            $processed++;

            try {
                $location = $this->resolveLocalPath((string)$save->path);
                if ($location === null) {
                    $notFound++;
                    $this->warn("[{$processed}/{$total}] {$save->id} arquivo nao localizado");
                    continue;
                }

                $fullPath = $location['full_path'];
                $disk = $location['disk'];
                $diskPath = $location['disk_path'];

                $zip = new ZipArchive();
                if ($zip->open($fullPath) !== true) {
                    $invalidZip++;
                    $this->warn("[{$processed}/{$total}] {$save->id} zip invalido ({$disk}:{$diskPath})");
                    continue;
                }

                $hasMeta = $this->zipHasSaveMeta($zip);
                if ($hasMeta && !$force) {
                    $zip->close();
                    $alreadyOk++;
                    continue;
                }
                $zip->close();

                if ($dryRun) {
                    $fixed++;
                    $this->line("[{$processed}/{$total}] {$save->id} corrigiria .save_meta ({$disk}:{$diskPath})");
                    continue;
                }

                $tmpPath = $this->newTempZipPath('nps_meta_fix_');
                if (!@copy($fullPath, $tmpPath)) {
                    @unlink($tmpPath);
                    $writeFail++;
                    $this->error("[{$processed}/{$total}] {$save->id} falha ao copiar para temp");
                    continue;
                }

                $ok = $this->injectOrReplaceSaveMeta($tmpPath, $this->buildSaveMetaBytes($save), $force);
                if (!$ok) {
                    @unlink($tmpPath);
                    $writeFail++;
                    $this->error("[{$processed}/{$total}] {$save->id} falha ao gravar .save_meta");
                    continue;
                }

                if (!@rename($tmpPath, $fullPath)) {
                    @unlink($tmpPath);
                    $writeFail++;
                    $this->error("[{$processed}/{$total}] {$save->id} falha ao substituir zip original");
                    continue;
                }

                $realSize = @filesize($fullPath);
                if (is_int($realSize) && $realSize > 0) {
                    $save->size_bytes = $realSize;
                }
                $save->sha256 = hash_file('sha256', $fullPath) ?: $save->sha256;
                $save->save();

                $fixed++;
                $this->info("[{$processed}/{$total}] {$save->id} .save_meta corrigido ({$disk}:{$diskPath})");
            } catch (\Throwable $e) {
                $errors++;
                $this->error("[{$processed}/{$total}] {$save->id} erro: {$e->getMessage()}");
            }
        }

        $this->newLine();
        $this->info('Backfill finalizado.');
        $this->line("processados={$processed}");
        $this->line("corrigidos={$fixed}");
        $this->line("ja_ok={$alreadyOk}");
        $this->line("nao_localizado={$notFound}");
        $this->line("zip_invalido={$invalidZip}");
        $this->line("falha_gravacao={$writeFail}");
        $this->line("erros={$errors}");

        return self::SUCCESS;
    }

    private function resolveLocalPath(string $rawPath): ?array
    {
        $path = ltrim(str_replace('\\', '/', $rawPath), '/');
        if ($path === '') {
            return null;
        }

        $variants = array_values(array_unique(array_filter([
            $path,
            str_starts_with($path, 'saves/') ? substr($path, 6) : null,
            'saves/' . $path,
        ])));

        foreach (['saves', 'local'] as $disk) {
            foreach ($variants as $variant) {
                try {
                    if (Storage::disk($disk)->exists($variant)) {
                        $fullPath = Storage::disk($disk)->path($variant);
                        if (is_file($fullPath) && is_readable($fullPath)) {
                            return [
                                'disk' => $disk,
                                'disk_path' => $variant,
                                'full_path' => $fullPath,
                            ];
                        }
                    }
                } catch (\Throwable) {
                    continue;
                }
            }
        }

        return null;
    }

    private function zipHasSaveMeta(ZipArchive $zip): bool
    {
        $metaIndex = $zip->locateName('.save_meta', ZipArchive::FL_NOCASE);
        if ($metaIndex !== false) {
            return true;
        }

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = (string)($zip->getNameIndex($i) ?? '');
            if ($entry !== '' && strcasecmp(basename($entry), '.save_meta') === 0) {
                return true;
            }
        }

        return false;
    }

    private function injectOrReplaceSaveMeta(string $zipPath, string $metaBytes, bool $force): bool
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            return false;
        }

        if ($force) {
            $metaIndex = $zip->locateName('.save_meta', ZipArchive::FL_NOCASE);
            if ($metaIndex !== false) {
                $zip->deleteIndex($metaIndex);
            } else {
                for ($i = 0; $i < $zip->numFiles; $i++) {
                    $entry = (string)($zip->getNameIndex($i) ?? '');
                    if ($entry !== '' && strcasecmp(basename($entry), '.save_meta') === 0) {
                        $zip->deleteIndex($i);
                        break;
                    }
                }
            }
        }

        $ok = $zip->addFromString('.save_meta', $metaBytes);
        $zip->close();

        return (bool)$ok;
    }

    private function newTempZipPath(string $prefix): string
    {
        $tmp = tempnam(sys_get_temp_dir(), $prefix);
        if ($tmp === false) {
            throw new \RuntimeException('failed_to_create_temp_file');
        }
        @unlink($tmp);
        return $tmp . '.zip';
    }

    private function buildSaveMetaBytes(Save $row): string
    {
        $titleHex = strtoupper(preg_replace('/[^A-F0-9]/', '', (string)$row->title_id));
        $titleHex = str_pad(substr($titleHex, -16), 16, '0', STR_PAD_LEFT);

        $uidHex = strtoupper(preg_replace('/[^A-F0-9]/', '', (string)$row->slot_name));
        if (strlen($uidHex) !== 32) {
            $uidHex = str_repeat('0', 32);
        }
        $uidHighHex = substr($uidHex, 0, 16);
        $uidLowHex = substr($uidHex, 16, 16);

        $tsSource = $row->save_timestamp ?? $row->updated_at ?? $row->created_at ?? now();
        $unixTs = (int)Carbon::parse($tsSource)->timestamp;
        if ($unixTs <= 0) {
            $unixTs = time();
        }
        $timestampNs = $unixTs * 1000000000;

        $saveDataSize = (int)($row->save_data_size ?? 0);
        if ($saveDataSize <= 0) {
            $saveDataSize = (int)($row->size_bytes ?? 0);
        }

        return
            pack('V', 0x53415645) .
            pack('V', max(1, (int)($row->save_revision ?? 1))) .
            $this->hex64ToLittleEndian($titleHex) .
            $this->hex64ToLittleEndian($uidLowHex) .
            $this->hex64ToLittleEndian($uidHighHex) .
            $this->uint64ToLittleEndian($saveDataSize) .
            $this->uint64ToLittleEndian((int)($row->journal_size ?? 0)) .
            pack('C', max(0, min(255, (int)($row->save_data_type ?? 0)))) .
            pack('C', max(0, min(255, (int)($row->save_data_rank ?? 0)))) .
            pack('v', max(0, min(65535, (int)($row->save_data_index ?? 0)))) .
            $this->uint64ToLittleEndian((int)($row->owner_id ?? 0)) .
            $this->uint64ToLittleEndian($timestampNs) .
            pack('V', max(0, (int)($row->save_space_id ?? 0))) .
            str_repeat("\0", 16);
    }

    private function uint64ToLittleEndian(int $value): string
    {
        if ($value < 0) {
            $value = 0;
        }

        $out = '';
        for ($i = 0; $i < 8; $i++) {
            $out .= chr($value % 256);
            $value = intdiv($value, 256);
        }
        return $out;
    }

    private function hex64ToLittleEndian(string $hex): string
    {
        $hex = strtoupper(preg_replace('/[^A-F0-9]/', '', $hex));
        $hex = str_pad(substr($hex, -16), 16, '0', STR_PAD_LEFT);
        $bin = hex2bin($hex);
        if ($bin === false) {
            return str_repeat("\0", 8);
        }
        return strrev($bin);
    }
}

