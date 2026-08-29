<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;

class AuditMissingFileIdFallbackCommand extends Command
{
    protected $signature = 'downloads:audit-missing-file-id
        {--date= : Data YYYY-MM-DD (default: hoje)}
        {--top=20 : Quantidade de agrupamentos no resultado}';

    protected $description = 'Audita ocorrências hb_ticket_missing_file_id_after_fallback nos logs do Laravel.';

    public function handle(): int
    {
        $date = trim((string) ($this->option('date') ?: now()->toDateString()));
        try {
            $day = Carbon::parse($date);
        } catch (\Throwable) {
            $this->error('Data inválida. Use --date=YYYY-MM-DD');
            return self::INVALID;
        }

        $top = max(1, min(200, (int) $this->option('top')));
        $path = storage_path('logs/laravel-' . $day->format('Y-m-d') . '.log');
        if (!File::exists($path)) {
            $this->error('Log não encontrado: ' . $path);
            return self::FAILURE;
        }

        $counts = [];
        $total = 0;
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            if (!str_contains($line, 'hb_ticket_missing_file_id_after_fallback')) {
                continue;
            }
            $total++;

            $device = $this->extractField($line, 'device_id');
            $title = $this->extractField($line, 'title_id');
            $provider = $this->extractField($line, 'provider');
            $key = ($device ?: '-') . '|' . ($title ?: '-') . '|' . ($provider ?: '-');
            $counts[$key] = ($counts[$key] ?? 0) + 1;
        }

        arsort($counts);
        $rows = array_slice($counts, 0, $top, true);

        $this->info("Data: {$day->format('Y-m-d')} | ocorrências totais: {$total}");
        $this->line('Top agrupamentos (device_id | title_id | provider):');
        foreach ($rows as $key => $count) {
            [$device, $title, $provider] = explode('|', $key);
            $this->line(sprintf('%6d  %s | %s | %s', $count, $device, $title, $provider));
        }

        return self::SUCCESS;
    }

    private function extractField(string $line, string $field): ?string
    {
        if (preg_match('/"' . preg_quote($field, '/') . '":"([^"]*)"/', $line, $m) === 1) {
            return trim((string) $m[1]);
        }
        return null;
    }
}
