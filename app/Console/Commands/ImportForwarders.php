<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ImportForwarders extends Command
{
    protected $signature = 'forwarders:import
        {--file= : Caminho para o arquivo JSON local}
        {--url=  : URL do JSON remoto}';

    protected $description = 'Importa/atualiza forwarders a partir de um JSON (arquivo ou URL).';

    public function handle(): int
    {
        $source = $this->option('file') ?: $this->option('url');

        if (!$source) {
            $this->error('Informe --file=... ou --url=...');
            return self::INVALID;
        }

        // Carrega conteúdo
        if ($path = $this->option('file')) {
            $fullPath = str_starts_with($path, 'storage/')
                ? base_path($path)
                : (str_starts_with($path, '/')
                    ? $path
                    : base_path($path));

            if (!is_file($fullPath)) {
                $this->error("Arquivo não encontrado: {$fullPath}");
                return self::FAILURE;
            }
            $json = file_get_contents($fullPath);
        } else {
            // URL
            $context = stream_context_create([
                'http' => ['timeout' => 20],
                'https' => ['timeout' => 20],
            ]);
            $json = @file_get_contents($this->option('url'), false, $context);
            if ($json === false) {
                $this->error('Falha ao baixar a URL.');
                return self::FAILURE;
            }
        }

        // Decodifica
        $data = json_decode($json, true);
        if (!is_array($data)) {
            $this->error('JSON inválido.');
            return self::FAILURE;
        }

        // O JSON vem como objeto com chaves = id; queremos apenas os valores
        $records = array_values($data);
        $total = count($records);
        if ($total === 0) {
            $this->warn('Nada para importar.');
            return self::SUCCESS;
        }

        $this->info("Lidos {$total} registros. Preparando upsert...");

        // Mapeia linhas e extrai "console" de iconUrl
        $rows = array_map(function (array $item) {
            $icon = $item['iconUrl'] ?? '';
            // Extrai entre "main/" e a próxima "/" (ex.: 3ds, switch, gba etc.)
            $console = 'unknown';
            if (preg_match('#main/([^/]+)/#', $icon, $m)) {
                $console = $this->normalizeConsole((string)$m[1]);
            }

            return [
                'id'          => (string)($item['id'] ?? ''),
                'name'        => $item['name'] ?? '',
                'console'     => $console,
                'icon_url'    => $icon,
                'region'      => $item['region'] ?? null,
                'description' => $item['description'] ?? null,
                'size_bytes'  => (int)($item['size'] ?? 0),
                'created_at'  => now(),
                'updated_at'  => now(),
            ];
        }, $records);

        // Validação básica (opcional)
        $rows = array_values(array_filter($rows, fn ($r) =>
            $r['id'] !== '' && $r['name'] !== '' && $r['icon_url'] !== ''
        ));

        // Upsert em chunks para não estourar o pacote de bind
        $chunkSize = 1000;
        $inserted = 0;

        foreach (array_chunk($rows, $chunkSize) as $chunk) {
            DB::table('forwarders')->upsert(
                $chunk,
                ['id'], // chave única/PK
                ['name','console','icon_url','region','description','size_bytes','updated_at']
            );
            $inserted += count($chunk);
            $this->line("Upsert: +".count($chunk)." (total {$inserted}/{$total})");
        }

        $this->info("Concluído. Registros processados: {$inserted}");
        return self::SUCCESS;
    }

    private function normalizeConsole(string $value): string
    {
        $raw = strtolower(trim($value));
        if ($raw === '') {
            return 'other';
        }

        $map = [
            'ps1' => 'psx',
            'playstation' => 'psx',
            'playstation 1' => 'psx',
            'psx' => 'psx',
            'playstation portable' => 'psp',
            'psp' => 'psp',
            'playstation mini' => 'pspm',
            'ps mini' => 'pspm',
            'pspm' => 'pspm',
            'sega game gear' => 'gg',
            'game gear' => 'gg',
            'gg' => 'gg',
            'sega cd' => 'scd',
            'scd' => 'scd',
            'sega dreamcast' => 'sdc',
            'dreamcast' => 'sdc',
            'sdc' => 'sdc',
            'sega 32x' => '32x',
            '32x' => '32x',
            'atari 2600' => 'a26',
            'a26' => 'a26',
            'atari 7800' => 'a78',
            'a78' => 'a78',
            'atari jaguar' => 'jag',
            'jag' => 'jag',
            'commodore 64' => 'c64',
            'c64' => 'c64',
            'neo geo' => 'ngeo',
            'ngeo' => 'ngeo',
            'turbografx-16' => 'tg16',
            'turbografx16' => 'tg16',
            'tg16' => 'tg16',
            'master system' => 'sms',
            'sms' => 'sms',
            'sg-1000' => 'sg',
            'sg1000' => 'sg',
            'sg' => 'sg',
            'nintendo 64' => 'n64',
            'n64' => 'n64',
            'nintendo ds' => 'nds',
            'nds' => 'nds',
            'nintendo 3ds' => '3ds',
            '3ds' => '3ds',
            'game boy' => 'gb',
            'gb' => 'gb',
            'game boy color' => 'gbc',
            'gbc' => 'gbc',
            'game boy advance' => 'gba',
            'gba' => 'gba',
            'nes' => 'nes',
            'snes' => 'snes',
            'saturn' => 'saturn',
            'megadrive' => 'megadrive',
            'mega drive' => 'megadrive',
            'other' => 'other',
            'unknown' => 'other',
        ];

        return $map[$raw] ?? $raw;
    }
}
