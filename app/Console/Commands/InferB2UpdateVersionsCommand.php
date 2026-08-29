<?php

namespace App\Console\Commands;

use App\Models\GameUpdate;
use App\Models\User;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class InferB2UpdateVersionsCommand extends Command
{
    protected $signature = 'updates:infer-b2-versions
                            {--dry-run : Mostra o que seria feito sem alterar o banco}
                            {--ids= : Comma-separated list of update IDs (optional)}';

    protected $description = 'Lê PFS0/CNMT via range request nos arquivos b2 e preenche version_int onde está 0';

    private const HEADER_READ = 16_384; // 16 KB — suficiente para PFS0 header + string table

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $idsRaw = (string) ($this->option('ids') ?? '');

        $query = GameUpdate::where('storage_provider', 'b2')
            ->where(fn($q) => $q->where('version_int', 0)->orWhereNull('version_int'));

        if ($idsRaw !== '') {
            $ids = array_filter(array_map('intval', explode(',', $idsRaw)));
            $query->whereIn('id', $ids);
        }

        $updates = $query->orderBy('id')->get();

        if ($updates->isEmpty()) {
            $this->info('Nenhum update b2 com version=0 encontrado.');
            return 0;
        }

        $this->info("Encontrados {$updates->count()} updates. " . ($dryRun ? '[DRY-RUN]' : ''));

        $b2   = app(B2StorageProvider::class);
        $user = User::first();

        $fixed = 0;
        $failed = 0;

        foreach ($updates as $update) {
            $fileId = (string) ($update->url ?: $update->drive_file_id);
            $this->line("  id={$update->id} [{$fileId}]");

            try {
                $version = $this->extractVersionFromPfs0($b2, $user, $fileId);
            } catch (\Throwable $e) {
                $this->warn("    ERRO: " . $e->getMessage());
                Log::warning('InferB2Versions: exception', ['id' => $update->id, 'err' => $e->getMessage()]);
                $failed++;
                continue;
            }

            if ($version === null || $version <= 0) {
                $this->warn("    versão não encontrada");
                $failed++;
                continue;
            }

            $versionLabel = "[v{$version}]";
            $this->info("    → version_int={$version} ({$versionLabel})");

            if (!$dryRun) {
                $update->version_int = $version;
                $update->version     = $versionLabel;
                $update->save();
            }

            $fixed++;
        }

        $this->newLine();
        $this->info("Resultado: {$fixed} corrigidos, {$failed} falhas." . ($dryRun ? ' [DRY-RUN — nada gravado]' : ''));

        return 0;
    }

    /**
     * Lê o PFS0 header, localiza o cnmt.xml e extrai <Version>.
     * O cnmt.xml é plaintext mesmo em NSPs com NCAs encriptadas.
     */
    private function extractVersionFromPfs0(B2StorageProvider $b2, User $user, string $fileId): ?int
    {
        $lower = strtolower($fileId);
        if (str_ends_with($lower, '.nsz') || str_ends_with($lower, '.xcz')) {
            return null;
        }

        $blob = '';
        foreach ([self::HEADER_READ, 4096] as $readSize) {
            try {
                $blob = $b2->downloadRange($user, $fileId, 0, $readSize);
                if (strlen($blob) >= 0x10) break;
            } catch (\Throwable) {
                // tenta tamanho menor
            }
        }
        if (strlen($blob) < 0x10) {
            return null;
        }

        $magic = substr($blob, 0, 4);
        if ($magic !== 'PFS0') {
            return null;
        }

        $parsed = $this->parsePfs0Entries($blob, 0);
        if (!$parsed['ok']) {
            return null;
        }

        foreach ($parsed['entries'] as $entry) {
            $name = strtolower((string) ($entry['name'] ?? ''));
            if (!str_ends_with($name, '.cnmt.xml')) {
                continue;
            }

            $size   = min((int) $entry['size'], 8192);
            $absOff = (int) $entry['offset'];

            // O blob já foi lido até HEADER_READ; o cnmt.xml pode estar além disso
            if ($absOff + $size <= strlen($blob)) {
                $xml = substr($blob, $absOff, $size);
            } else {
                $xml = $b2->downloadRange($user, $fileId, $absOff, $size);
            }

            return $this->parseVersionFromCnmtXml($xml);
        }

        return null;
    }

    private function parseVersionFromCnmtXml(string $xml): ?int
    {
        if (preg_match('/<Version>\s*(\d+)\s*<\/Version>/i', $xml, $m)) {
            $v = (int) $m[1];
            return $v > 0 ? $v : null;
        }
        return null;
    }

    /* ─── PFS0 / HFS0 parsers ─── */

    private function parsePfs0Entries(string $blob, int $baseAbsOff = 0): array
    {
        if (strlen($blob) < 0x10) return ['ok' => false];

        $fileCount      = unpack('V', substr($blob, 0x04, 4))[1] ?? 0;
        $strTableSize   = unpack('V', substr($blob, 0x08, 4))[1] ?? 0;

        if ($fileCount <= 0 || $fileCount > 200_000) return ['ok' => false];

        $entriesOff   = 0x10;
        $strTableOff  = $entriesOff + ($fileCount * 0x18);

        if ($strTableOff + $strTableSize > strlen($blob)) return ['ok' => false];

        $stringTable = substr($blob, $strTableOff, $strTableSize);
        $dataOff     = ($strTableOff + $strTableSize + 0xF) & ~0xF;

        $entries = [];
        for ($i = 0; $i < $fileCount; $i++) {
            $e      = substr($blob, $entriesOff + $i * 0x18, 0x18);
            if (strlen($e) < 0x18) continue;
            $relOff  = $this->u64le(substr($e, 0x00, 8));
            $size    = $this->u64le(substr($e, 0x08, 8));
            $nameOff = unpack('V', substr($e, 0x10, 4))[1] ?? 0;
            $name    = $this->readCString($stringTable, (int) $nameOff);
            $absOff  = $baseAbsOff + (int) $dataOff + (int) $relOff;
            $entries[] = ['name' => $name, 'offset' => $absOff, 'size' => (int) $size];
        }

        return ['ok' => true, 'entries' => $entries];
    }

    private function parseHfs0Entries(string $blob, int $baseAbsOff = 0): array
    {
        if (strlen($blob) < 0x10) return ['ok' => false];

        $fileCount    = unpack('V', substr($blob, 0x04, 4))[1] ?? 0;
        $strTableSize = unpack('V', substr($blob, 0x08, 4))[1] ?? 0;

        if ($fileCount <= 0 || $fileCount > 200_000) return ['ok' => false];

        $entriesOff  = 0x10;
        $strTableOff = $entriesOff + ($fileCount * 0x40);

        if ($strTableOff + $strTableSize > strlen($blob)) return ['ok' => false];

        $stringTable = substr($blob, $strTableOff, $strTableSize);
        $dataOff     = ($strTableOff + $strTableSize + 0xF) & ~0xF;

        $entries = [];
        for ($i = 0; $i < $fileCount; $i++) {
            $e      = substr($blob, $entriesOff + $i * 0x40, 0x40);
            if (strlen($e) < 0x18) continue;
            $relOff  = $this->u64le(substr($e, 0x00, 8));
            $size    = $this->u64le(substr($e, 0x08, 8));
            $nameOff = unpack('V', substr($e, 0x10, 4))[1] ?? 0;
            $name    = $this->readCString($stringTable, (int) $nameOff);
            $absOff  = $baseAbsOff + (int) $dataOff + (int) $relOff;
            $entries[] = ['name' => $name, 'offset' => $absOff, 'size' => (int) $size];
        }

        return ['ok' => true, 'entries' => $entries];
    }

    private function readCString(string $table, int $offset): string
    {
        if ($offset < 0 || $offset >= strlen($table)) return '';
        $s   = substr($table, $offset);
        $pos = strpos($s, "\0");
        return $pos === false ? $s : substr($s, 0, $pos);
    }

    private function u64le(string $bytes): int
    {
        $p  = unpack('V2', $bytes);
        $lo = (int) ($p[1] ?? 0);
        $hi = (int) ($p[2] ?? 0);
        return ($hi << 32) | $lo;
    }
}
