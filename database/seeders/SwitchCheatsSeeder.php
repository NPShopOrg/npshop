<?php

namespace Database\Seeders;

use App\Models\Cheat;
use App\Models\CheatBuild;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use ZipArchive;

class SwitchCheatsSeeder extends Seeder
{
    public function run(): void
    {
        $zipUrl = config('switch-cheats.seed_zip_url');
        if (empty($zipUrl)) {
            $this->log('No SWITCH_CHEATS_SEED_ZIP_URL configured.', 'error');
            return;
        }

        $timeout = (int) config('switch-cheats.zip_timeout', 60);
        $zipPath = storage_path('app/switch-cheats-seed.zip');
        File::ensureDirectoryExists(dirname($zipPath));

        if (!$this->downloadZip($zipUrl, $zipPath, $timeout)) {
            return;
        }

        $extractPath = storage_path('app/switch-cheats-seed');
        File::deleteDirectory($extractPath);
        File::ensureDirectoryExists($extractPath);

        if (!$this->extractZip($zipPath, $extractPath)) {
            return;
        }

        $contentsDir = $extractPath . '/contents';
        if (!is_dir($contentsDir)) {
            $this->log('Extracted archive is missing contents/', 'error');
            return;
        }

        $titleDirs = array_filter(glob($contentsDir . '/01*'), 'is_dir');
        sort($titleDirs, SORT_STRING);
        $titleLimit = (int) config('switch-cheats.seed_title_count', 10);
        $cheatsPerTitle = (int) config('switch-cheats.seed_cheats_per_title', 4);
        $adminId = $this->resolveAdminId();

        $titlesSeeded = 0;
        $totalCheats = 0;

        foreach ($titleDirs as $titleDir) {
            if ($titleLimit > 0 && $titlesSeeded >= $titleLimit) {
                break;
            }

            $cheatFiles = glob($titleDir . '/cheats/*.txt');
            if (empty($cheatFiles)) {
                continue;
            }

            sort($cheatFiles, SORT_STRING);
            $cheatsSeeded = 0;
            foreach ($cheatFiles as $file) {
                if ($cheatsPerTitle > 0 && $cheatsSeeded >= $cheatsPerTitle) {
                    break;
                }

                $this->seedCheatFromFile(basename($titleDir), $file, $adminId);
                $cheatsSeeded++;
                $totalCheats++;
            }

            if ($cheatsSeeded > 0) {
                $titlesSeeded++;
            }
        }

        File::delete($zipPath);
        File::deleteDirectory($extractPath);

        $this->log("Seeded {$totalCheats} cheats from {$titlesSeeded} titles.");
    }

    protected function seedCheatFromFile(string $titleId, string $filePath, int $adminId): void
    {
        $content = File::get($filePath);
        if (trim($content) === '') {
            return;
        }

        $lines = array_values(array_filter(preg_split('/\r?\n/', $content), fn ($line) => trim($line) !== ''));
        $header = $lines[0] ?? pathinfo($filePath, PATHINFO_FILENAME);
        $titleCandidate = trim(preg_replace('/^\[|\]$/', '', $header));
        $title = $titleCandidate !== '' ? $titleCandidate : pathinfo($filePath, PATHINFO_FILENAME);
        $category = trim(Str::before($title, '(')) ?: $title;

        $metadata = [
            'source' => 'switch-cheats-db',
            'file_name' => basename($filePath),
            'title_directory' => $titleId,
            'release_tag' => config('switch-cheats.seed_release_tag'),
        ];

        $cheat = Cheat::updateOrCreate(
            [
                'titleid' => $titleId,
                'code_snippet' => $content,
            ],
            [
                'title' => $title,
                'description' => $header,
                'category' => $category,
                'metadata' => $metadata,
                'visibility' => 'public',
                'is_active' => true,
                'created_by' => $adminId,
            ]
        );

        CheatBuild::updateOrCreate(
            [
                'cheat_id' => $cheat->id,
                'build_label' => pathinfo($filePath, PATHINFO_FILENAME),
            ],
            [
                'compatibility_notes' => $header,
            ]
        );
    }

    protected function resolveAdminId(): int
    {
        $user = User::where('type', 'super admin')->first() ?? User::first();
        if (!$user) {
            $this->log('No users found to attribute cheats.', 'error');
            return 1;
        }

        return $user->id;
    }

    protected function downloadZip(string $url, string $destination, int $timeout): bool
    {
        try {
            Http::timeout($timeout)->sink($destination)->get($url);
            return true;
        } catch (RequestException $exception) {
            $this->log("Failed to download {$url}: {$exception->getMessage()}", 'error');
            return false;
        }
    }

    protected function extractZip(string $zipPath, string $destination): bool
    {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            $this->log('Unable to open downloaded cheat archive.', 'error');
            return false;
        }

        $zip->extractTo($destination);
        $zip->close();
        return true;
    }

    protected function log(string $message, string $level = 'info'): void
    {
        if ($this->command) {
            $this->command->{$level}($message);
        }
    }
}
