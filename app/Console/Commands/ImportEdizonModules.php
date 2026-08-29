<?php

namespace App\Console\Commands;

use App\Models\ModuleBuild;
use App\Models\ModuleEntry;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class ImportEdizonModules extends Command
{
    protected $signature = 'modules:import-edizon
                            {title_id : TitleID (16 hexa chars)}
                            {--build= : Optional build/patch identifier}
                            {--force : Recreate module entries even if build already exists}';

    protected $description = 'Create translation/cheat modules from the bundled EdiZon config data.';

    public function handle(): int
    {
        $titleId = strtoupper($this->argument('title_id'));
        if (!preg_match('/^01[0-9A-Z]{14}$/', $titleId)) {
            $this->error('TitleID must follow the 01xxxxxxxxxxxxxxxx pattern.');
            return self::INVALID;
        }

        $configPath = config('services.edizon.repo_path') . DIRECTORY_SEPARATOR . 'Configs' . DIRECTORY_SEPARATOR . "{$titleId}.json";
        if (!File::exists($configPath)) {
            $this->error("Config file for {$titleId} not found at {$configPath}.");
            return self::FAILURE;
        }

        $raw = File::get($configPath);
        $json = json_decode($raw, true);
        if (!is_array($json) || empty($json['all']) || !is_array($json['all'])) {
            $this->error('Config file does not contain any sections.');
            return self::FAILURE;
        }

        $buildId = $this->option('build') ?: strtoupper(sha1($raw));

        $build = ModuleBuild::updateOrCreate(
            ['title_id' => $titleId, 'build_id' => $buildId],
            [
                'name' => $titleId,
                'notes' => 'Importado de EdiZon',
                'metadata' => [
                    'source' => 'edizon',
                    'filepath' => $configPath,
                ],
            ]
        );

        if ($this->option('force')) {
            ModuleEntry::where('module_build_id', $build->id)->delete();
        }

        $created = 0;
        foreach ($json['all'] as $section) {
            $filetype = strtolower((string)($section['filetype'] ?? ''));
            $paths = is_array($section['saveFilePaths'] ?? null) ? $section['saveFilePaths'] : [];
            $items = is_array($section['items'] ?? null) ? $section['items'] : [];
            foreach ($items as $idx => $item) {
                if (!is_array($item)) {
                    continue;
                }
                $name = trim((string)($item['name'] ?? "item_{$idx}"));
                $category = trim((string)($item['category'] ?? ''));
                $normalizedKey = $name !== '' ? Str::slug($name, '_') : "item_{$idx}";

                $commonPayload = [
                    'category' => $category,
                    'filetype' => $filetype,
                    'paths' => $paths,
                ];

                ModuleEntry::create([
                    'module_build_id' => $build->id,
                    'module_type' => 'translation',
                    'key' => "{$normalizedKey}_translation",
                    'label' => $name,
                    'description' => ($category ? "{$category} – $filetype" : $filetype),
                    'payload' => array_merge($commonPayload, [
                        'widget' => $item['widget'] ?? null,
                    ]),
                ]);

                ModuleEntry::create([
                    'module_build_id' => $build->id,
                    'module_type' => 'cheat',
                    'key' => "{$normalizedKey}_cheat",
                    'label' => $name,
                    'description' => ($category ? "{$category} – CHEAT" : 'Cheat'),
                    'payload' => array_merge($commonPayload, [
                        'intArgs' => $item['intArgs'] ?? null,
                        'strArgs' => $item['strArgs'] ?? null,
                    ]),
                ]);

                $created += 2;
            }
        }

        $this->info("Module build {$buildId} for {$titleId} imported ({$created} entries).");
        return self::SUCCESS;
    }
}
