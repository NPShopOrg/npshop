<?php

namespace App\Console\Commands;

use App\Models\Game;
use Illuminate\Console\Command;
use Symfony\Component\Process\Process;

/**
 * Converte XCI → NSP e chunka (v3). O chunker só lê NSP (PFS0); XCIs (HFS0)
 * precisam ser reempacotados. Fluxo por título:
 *   1. baixa o XCI do B2/CDN,
 *   2. nsz --extract (particiona normal/secure/update),
 *   3. empacota os NCAs da partição SECURE num PFS0/NSP (packer próprio — o
 *      `nsz --create` não empacota NCAs soltos corretamente),
 *   4. npshop:chunk-game-v3 --upload no NSP resultante,
 *   5. limpa os temporários.
 *
 * Checa disco antes de cada um (precisa ~Nx o tamanho do XCI).
 */
class NpshopChunkXciCommand extends Command
{
    protected $signature = 'nps:chunk-xci
        {titleids?*          : Base titleids específicos (XCI). Vazio + --all-missing = todos}
        {--all-missing       : Todos os XCI base Switch >64MiB ainda sem manifest no B2}
        {--content-type=base : base|update|dlc}
        {--free-multiple=2.5 : Múltiplo do tamanho do XCI que precisa estar livre no disco}
        {--keep-temp         : Não apaga os temporários (debug)}';

    protected $description = 'Converte XCI→NSP e chunka (v3), com checagem de disco e limpeza.';

    public function handle(): int
    {
        $type = (string) $this->option('content-type');
        $targets = $this->resolveTargets($type);
        if ($targets === []) {
            $this->info('Nenhum XCI pendente.');
            return self::SUCCESS;
        }

        $this->info(count($targets) . ' XCI(s) para converter+chunkar.');
        $ok = $skip = $fail = 0;

        foreach ($targets as $tid => $url) {
            $sizeBytes = $this->headSize($this->cdnBase() . ltrim($url, '/'));
            $needBytes = (int) ($sizeBytes * (float) $this->option('free-multiple'));
            $freeBytes = (int) (disk_free_space(storage_path()) ?: 0);
            if ($sizeBytes <= 0) {
                $this->warn("  {$tid}: fonte inacessível — pulando");
                $fail++;
                continue;
            }
            if ($freeBytes < $needBytes) {
                $this->warn(sprintf('  %s: SEM DISCO (livre %.1fG < precisa %.1fG) — pulando',
                    $tid, $freeBytes / 1e9, $needBytes / 1e9));
                $skip++;
                continue;
            }

            $this->line(sprintf('  → %s (%.2f GB, disco %.1fG livre)', $tid, $sizeBytes / 1e9, $freeBytes / 1e9));
            $result = $this->convertAndChunk($tid, $url, $type);
            $result ? $ok++ : $fail++;
        }

        $this->newLine();
        $this->info("Concluído: ok={$ok} pulados(disco)={$skip} falhas={$fail}");
        return $fail > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return array<string,string> titleid => b2 url (.xci) */
    private function resolveTargets(string $type): array
    {
        $ids = array_map(fn ($t) => strtoupper(trim((string) $t)), (array) $this->argument('titleids'));
        $q = Game::query()->where('storage_provider', 'b2')->where('is_active', 1)->whereNull('deleted_at')
            ->whereRaw('LOWER(url) LIKE ?', ['%.xci']);
        if ($ids !== []) {
            $q->whereRaw('UPPER(TRIM(titleid)) IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids);
        } elseif (!$this->option('all-missing')) {
            $this->warn('Passe titleids ou --all-missing.');
            return [];
        }
        $out = [];
        foreach ($q->get(['titleid', 'url']) as $g) {
            $tid = strtoupper(trim((string) $g->titleid));
            if ($this->option('all-missing') && $ids === [] && $this->manifestExists($tid, $type)) {
                continue; // já chunkado
            }
            $out[$tid] = (string) $g->url;
        }
        return $out;
    }

    private function convertAndChunk(string $tid, string $url, string $type): bool
    {
        $work = storage_path('app/xci_convert/' . $tid);
        $this->rmrf($work);
        @mkdir($work . '/ex', 0755, true);
        $xci = "{$work}/{$tid}.xci";
        $nsp = "{$work}/{$tid}.nsp";

        try {
            // 1) download
            if (!$this->runProc(['curl', '-sf', '-o', $xci, '--max-time', '1800', $this->cdnBase() . ltrim($url, '/')]) || !is_file($xci)) {
                $this->warn("    download falhou");
                return false;
            }
            // 2) nsz --extract
            if (!$this->runProc(['nsz', '--extract', '-o', $work . '/ex', $xci])) {
                $this->warn("    nsz --extract falhou");
                return false;
            }
            // O XCI já não é mais necessário — apaga ANTES de empacotar pra
            // reduzir o pico de disco (fica só extract + NSP, ~2x o tamanho).
            @unlink($xci);
            // 3) acha os NCAs da secure + empacota PFS0
            $cnmt = $this->findFile($work . '/ex', '.cnmt.nca');
            if ($cnmt === null) {
                $this->warn("    sem .cnmt.nca após extract");
                return false;
            }
            $ncas = glob(dirname($cnmt) . '/*.nca') ?: [];
            if ($ncas === []) {
                $this->warn("    sem NCAs na partição secure");
                return false;
            }
            $this->packPfs0($nsp, $ncas);
            $this->rmrf($work . '/ex'); // libera espaço antes do chunk

            // 4) chunk-game-v3 --upload no NSP
            $exit = $this->runProc([
                PHP_BINARY, base_path('artisan'), 'npshop:chunk-game-v3',
                $nsp, '--titleid=' . $tid, '--content-type=' . $type, '--upload',
            ], true);
            if (!$exit) {
                $this->warn("    chunk-game-v3 falhou");
                return false;
            }
            // 5) verifica
            if (!$this->manifestExists($tid, $type)) {
                $this->warn("    manifest não apareceu no B2");
                return false;
            }
            $this->line("    ✓ chunkado");
            return true;
        } finally {
            if (!$this->option('keep-temp')) {
                $this->rmrf($work);
            }
        }
    }

    /**
     * Empacota os NCAs num PFS0/NSP válido. Formato: header(0x10) + tabela de
     * entradas(0x18 cada) + string table (padded a 0x10) + dados concatenados.
     *
     * @param array<int,string> $ncas
     */
    private function packPfs0(string $out, array $ncas): void
    {
        $files = [];
        foreach ($ncas as $p) {
            $files[] = ['name' => basename($p), 'path' => $p, 'size' => (int) filesize($p)];
        }
        // string table
        $names = '';
        $nameOffsets = [];
        foreach ($files as $f) {
            $nameOffsets[] = strlen($names);
            $names .= $f['name'] . "\0";
        }
        $hdrLen = 0x10 + 0x18 * count($files) + strlen($names);
        $pad = (0x10 - ($hdrLen % 0x10)) % 0x10; // alinha os dados a 0x10 (PHP: módulo não-negativo)
        $names .= str_repeat("\0", $pad);
        $strTabSize = strlen($names);

        $fh = fopen($out, 'wb');
        // header
        fwrite($fh, 'PFS0' . pack('VV', count($files), $strTabSize) . "\0\0\0\0");
        // entries
        $dataOff = 0;
        foreach ($files as $i => $f) {
            fwrite($fh, pack('P', $dataOff) . pack('P', $f['size']) . pack('V', $nameOffsets[$i]) . "\0\0\0\0");
            $dataOff += $f['size'];
        }
        fwrite($fh, $names);
        // data
        foreach ($files as $f) {
            $in = fopen($f['path'], 'rb');
            stream_copy_to_stream($in, $fh);
            fclose($in);
        }
        fclose($fh);
    }

    private function manifestExists(string $tid, string $type): bool
    {
        return $this->headCode($this->cdnBase() . "games/{$tid}/{$type}/manifest.json") === 200;
    }

    private function headCode(string $u): int
    {
        $ch = curl_init($u);
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10]);
        curl_exec($ch);
        $c = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return $c;
    }

    private function headSize(string $u): int
    {
        $ch = curl_init($u);
        curl_setopt_array($ch, [CURLOPT_NOBODY => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 15]);
        curl_exec($ch);
        $len = (float) curl_getinfo($ch, CURLINFO_CONTENT_LENGTH_DOWNLOAD);
        curl_close($ch);
        return (int) $len;
    }

    private function findFile(string $dir, string $suffix): ?string
    {
        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $f) {
            if ($f->isFile() && str_ends_with(strtolower($f->getFilename()), $suffix)) {
                return $f->getPathname();
            }
        }
        return null;
    }

    private function runProc(array $cmd, bool $longTimeout = false): bool
    {
        $p = new Process($cmd);
        $p->setTimeout($longTimeout ? null : 1800);
        $p->run();
        return $p->isSuccessful();
    }

    private function rmrf(string $path): void
    {
        if (!is_dir($path)) {
            @unlink($path);
            return;
        }
        $it = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($it as $f) {
            $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
        }
        @rmdir($path);
    }

    private function cdnBase(): string
    {
        return nps_cdn_base_url() . '/';
    }
}
