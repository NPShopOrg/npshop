<?php

namespace App\Console\Commands;

use App\Models\Game;
use App\Models\User;
use App\Services\Nsp\NcaMetadataExporter;
use App\Services\Storage\B2StorageProvider;
use Illuminate\Console\Command;

class GenerateNcaMetadataCommand extends Command
{
    protected $signature = 'npshop:generate-nca-metadata
        {--file= : Caminho local do NSP base}
        {--b2-file= : Caminho do NSP no B2}
        {--titleid= : Title ID base para resolver via banco}
        {--user-id=15906 : Usuario usado para provider B2}
        {--output= : Caminho local ou B2 do meta.json}
        {--hash=1 : Calcula SHA-256 integral de cada NCA}
        {--validate=1 : Extrai o Program NCA para /tmp/test_program.nca e valida size/magic/hash}
        {--tmp=/tmp/test_program.nca : Arquivo temporario para validacao do Program NCA}';

    protected $description = 'Gera metadados de NCAs internos de um NSP sem alterar o pipeline de instalacao.';

    public function handle(NcaMetadataExporter $exporter): int
    {
        try {
            [$mode, $source, $output] = $this->resolveSourceAndOutput();
            $hashContents = ((int) $this->option('hash')) === 1;

            if ($mode === 'local') {
                $meta = $exporter->exportLocal($source, $hashContents);
                $this->writeLocalMeta($output, $meta);
                $this->report($meta, $source, $output);
                if ($hashContents && ((int) $this->option('validate')) === 1) {
                    $this->validateLocalRange($source, $meta, (string) $this->option('tmp'));
                } elseif (!$hashContents && ((int) $this->option('validate')) === 1) {
                    $this->warn('Validacao de hash ignorada porque --hash=0.');
                }
                return self::SUCCESS;
            }

            $provider = app(B2StorageProvider::class);
            $user = User::find((int) $this->option('user-id'));
            if (!$user) {
                throw new \RuntimeException('Usuario B2 nao encontrado.');
            }

            $fileMeta = $provider->getFileMeta($user, $source);
            if (!$fileMeta) {
                throw new \RuntimeException("Arquivo B2 nao encontrado: {$source}");
            }

            $meta = $exporter->exportProvider($provider, $user, $source, (int) $fileMeta->size, $hashContents);
            $this->writeB2Meta($provider, $user, $output, $meta);
            $this->report($meta, $source, $output);

            return self::SUCCESS;
        } catch (\Throwable $e) {
            $this->error($e->getMessage());
            return self::FAILURE;
        }
    }

    /**
     * @return array{0:string,1:string,2:string}
     */
    private function resolveSourceAndOutput(): array
    {
        $local = trim((string) $this->option('file'));
        $b2 = trim((string) $this->option('b2-file'));
        $titleId = strtoupper(trim((string) $this->option('titleid')));

        if ($local !== '') {
            if (!is_file($local)) {
                throw new \RuntimeException("Arquivo local nao encontrado: {$local}");
            }
            return ['local', $local, $this->defaultOutputForLocal($local)];
        }

        if ($b2 === '' && $titleId !== '') {
            $game = Game::query()
                ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
                ->where('storage_provider', 'b2')
                ->first();
            if ($game) {
                $b2 = (string) ($game->url ?: $game->drive_file_id);
            }
        }

        if ($b2 !== '') {
            return ['b2', ltrim($b2, '/'), $this->defaultOutputForB2($b2)];
        }

        throw new \RuntimeException('Informe --file, --b2-file ou --titleid.');
    }

    private function defaultOutputForLocal(string $source): string
    {
        $explicit = trim((string) $this->option('output'));
        if ($explicit !== '') {
            return $explicit;
        }

        $dir = dirname($source);
        if (preg_match('#^(.*)/games/[A-F0-9]{16}/base(?:/.*)?$#i', $dir)) {
            return dirname($dir) . '/meta.json';
        }

        return $dir . '/meta.json';
    }

    private function defaultOutputForB2(string $source): string
    {
        $explicit = trim((string) $this->option('output'));
        if ($explicit !== '') {
            return ltrim($explicit, '/');
        }

        $dir = trim(dirname($source), '/');
        if (preg_match('#^(.*?/games/[A-F0-9]{16})/base(?:/.*)?$#i', $dir, $m) === 1) {
            return trim((string) $m[1], '/') . '/meta.json';
        }

        return ($dir === '' || $dir === '.') ? 'meta.json' : ($dir . '/meta.json');
    }

    /**
     * @param array<string,mixed> $meta
     */
    private function writeLocalMeta(string $path, array $meta): void
    {
        $existing = [];
        if (is_file($path)) {
            $decoded = json_decode((string) file_get_contents($path), true);
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }

        $payload = array_merge($existing, [
            'title_id' => $meta['title_id'],
            'version' => $meta['version'],
            'nsp_size' => $meta['nsp_size'],
            'contents' => $meta['contents'],
            'nca_metadata_schema_version' => $meta['schema_version'],
            'nca_metadata_generated_at' => $meta['generated_at'],
        ]);

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (!is_string($json)) {
            throw new \RuntimeException('Falha ao serializar meta.json.');
        }

        if (!is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        file_put_contents($path, $json . PHP_EOL);
    }

    /**
     * @param array<string,mixed> $meta
     */
    private function writeB2Meta(B2StorageProvider $provider, User $user, string $path, array $meta): void
    {
        $existing = [];
        $existingMeta = $provider->getFileMeta($user, $path);
        if ($existingMeta && (int) $existingMeta->size > 0 && (int) $existingMeta->size <= 10 * 1024 * 1024) {
            $decoded = json_decode($provider->downloadRange($user, $path, 0, (int) $existingMeta->size), true);
            if (is_array($decoded)) {
                $existing = $decoded;
            }
        }

        $payload = array_merge($existing, [
            'title_id' => $meta['title_id'],
            'version' => $meta['version'],
            'nsp_size' => $meta['nsp_size'],
            'contents' => $meta['contents'],
            'nca_metadata_schema_version' => $meta['schema_version'],
            'nca_metadata_generated_at' => $meta['generated_at'],
        ]);

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (!is_string($json)) {
            throw new \RuntimeException('Falha ao serializar meta.json.');
        }

        $payload = $json . PHP_EOL;
        if ($provider->uploadString($payload, $path)) {
            return;
        }

        $tmp = tempnam(sys_get_temp_dir(), 'nca-meta-');
        if (!is_string($tmp) || file_put_contents($tmp, $payload) === false) {
            throw new \RuntimeException("Falha ao salvar meta.json no B2: {$path}");
        }
        try {
            if ($provider->uploadLocalFile($tmp, $path)) {
                return;
            }
        } finally {
            @unlink($tmp);
        }

        $localCache = storage_path('app/nca-metadata/' . ltrim($path, '/'));
        if (!is_dir(dirname($localCache))) {
            mkdir(dirname($localCache), 0775, true);
        }
        if (file_put_contents($localCache, $payload) === false) {
            throw new \RuntimeException("Falha ao salvar meta.json no B2/cache local: {$path}");
        }
        $this->warn("Upload B2 falhou; meta salvo em cache local: {$localCache}");
    }

    /**
     * @param array<string,mixed> $meta
     */
    private function report(array $meta, string $source, string $output): void
    {
        $contents = is_array($meta['contents'] ?? null) ? $meta['contents'] : [];
        $types = [];
        $total = 0;
        foreach ($contents as $content) {
            $type = (string) ($content['type'] ?? 'Unknown');
            $types[$type] = ($types[$type] ?? 0) + 1;
            $total += (int) ($content['size'] ?? 0);
        }

        $this->line("Fonte: {$source}");
        $this->line("meta.json: {$output}");
        $this->line('NCAs encontradas: ' . count($contents));
        $this->line('Tipos: ' . json_encode($types, JSON_UNESCAPED_SLASHES));
        $this->line('Tamanho total NCAs: ' . $total);
        $this->newLine();

        $rows = array_map(static fn (array $content): array => [
            (string) ($content['filename'] ?? ''),
            (string) ($content['offset'] ?? 0),
            (string) ($content['size'] ?? 0),
            (string) ($content['type'] ?? 'Unknown'),
        ], $contents);
        $this->table(['Nome NCA', 'Offset', 'Tamanho', 'Tipo'], $rows);

        $example = [
            'title_id' => $meta['title_id'],
            'version' => $meta['version'],
            'nsp_size' => $meta['nsp_size'],
            'contents' => array_slice($contents, 0, 2),
        ];
        $this->newLine();
        $this->line('Exemplo JSON:');
        $this->line((string) json_encode($example, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param array<string,mixed> $meta
     */
    private function validateLocalRange(string $source, array $meta, string $tmpPath): void
    {
        $program = collect($meta['contents'] ?? [])->first(fn ($content): bool => ($content['type'] ?? '') === 'Program');
        if (!is_array($program)) {
            $this->warn('Validacao: nenhum Program NCA identificado.');
            return;
        }

        $start = (int) $program['offset'];
        $size = (int) $program['size'];
        $end = $start + $size - 1;

        $cmd = sprintf(
            'curl -L --fail --silent --show-error -r %d-%d %s -o %s',
            $start,
            $end,
            escapeshellarg('file://' . realpath($source)),
            escapeshellarg($tmpPath)
        );
        $output = [];
        $code = 0;
        exec($cmd . ' 2>&1', $output, $code);
        if ($code !== 0) {
            throw new \RuntimeException('curl range local falhou: ' . implode("\n", $output));
        }

        $actualSize = (int) filesize($tmpPath);
        $hash = hash_file('sha256', $tmpPath);
        $header = (string) file_get_contents($tmpPath, false, null, 0, 0x210);
        $magic = substr($header, 0x200, 4);
        $magicOk = in_array($magic, ['NCA2', 'NCA3'], true);
        if (!$magicOk) {
            $nszMagic = $this->detectNcaMagicWithNsz($tmpPath);
            if ($nszMagic !== null) {
                $magic = $nszMagic;
                $magicOk = true;
            }
        }

        $this->newLine();
        $this->line('Validacao Program NCA:');
        $this->line('Arquivo: ' . $tmpPath);
        $this->line("Range: {$start}-{$end}");
        $this->line('Size JSON: ' . $size);
        $this->line('Size extraido: ' . $actualSize);
        $this->line('Magic @0x200: ' . ($magic !== '' ? $magic : '(vazio)'));
        $this->line('Hash JSON: ' . (string) $program['sha256']);
        $this->line('Hash extraido: ' . $hash);
        $this->line('Conclusao: ' . (
            $actualSize === $size && $hash === (string) $program['sha256'] && $magicOk
                ? 'offset/size/hash corretos; um unico Range recuperou o NCA completo.'
                : 'validacao falhou; conferir offset/size/hash/magic.'
        ));
    }

    private function detectNcaMagicWithNsz(string $path): ?string
    {
        $nsz = trim((string) shell_exec('command -v nsz 2>/dev/null'));
        if ($nsz === '') {
            return null;
        }

        $output = shell_exec(escapeshellarg($nsz) . ' -i ' . escapeshellarg($path) . ' 2>&1');
        if (!is_string($output) || $output === '') {
            return null;
        }

        if (preg_match("/magic\\s*=\\s*b'((?:NCA2|NCA3))'/", $output, $m) === 1) {
            return (string) $m[1];
        }

        return null;
    }
}
