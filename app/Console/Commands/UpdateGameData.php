<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\GameData;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class UpdateGameData extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'games:update-data';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Atualiza os dados do GameData a partir de um JSON remoto.';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        $prioritySources = [
            // Prioridade PT
            ['url' => 'https://raw.githubusercontent.com/blawar/titledb/master/BR.pt.json', 'locale' => 'pt', 'weight' => 100],
            ['url' => 'https://raw.githubusercontent.com/blawar/titledb/master/PT.pt.json', 'locale' => 'pt', 'weight' => 90],
            // Fallback EN-US
            ['url' => 'https://raw.githubusercontent.com/blawar/titledb/master/US.en.json', 'locale' => 'en-US', 'weight' => 80],
            ['url' => 'https://raw.githubusercontent.com/blawar/titledb/master/BR.en.json', 'locale' => 'en-US', 'weight' => 70],
        ];

        $catalog = [];
        $loadedAny = false;

        foreach ($prioritySources as $src) {
            $this->line("Buscando catálogo {$src['locale']}: {$src['url']}");
            $response = Http::timeout(35)->retry(2, 300)->get($src['url']);
            if ($response->failed()) {
                $this->warn("Falha ao buscar {$src['url']}");
                continue;
            }

            $payload = $response->json();
            if (!is_array($payload) || empty($payload)) {
                $this->warn("Resposta vazia/inválida em {$src['url']}");
                continue;
            }

            $loadedAny = true;
            foreach ($payload as $nsuId => $game) {
                if (empty($game['id'])) {
                    continue;
                }

                $titleId = strtoupper(trim((string)$game['id']));
                if ($titleId === '') {
                    continue;
                }

                $candidate = $this->toCandidate($game, (string)$src['locale'], (int)$src['weight']);
                if (!isset($catalog[$titleId])) {
                    $catalog[$titleId] = $candidate;
                    continue;
                }

                $catalog[$titleId] = $this->mergeCandidates($catalog[$titleId], $candidate);
            }
        }

        if (!$loadedAny) {
            $this->error('Falha ao buscar todos os catálogos remotos.');
            return 1;
        }

        $this->info('Atualizando base local...');

        $supportsI18nColumns = Schema::hasColumns('gamedata', [
            'source_locale',
            'name_i18n',
            'description_i18n',
            'languages_json',
            'categories_json',
            'screenshots_json',
            'cover_url',
        ]);

        foreach ($catalog as $titleId => $meta) {
            $namePt = $meta['name_i18n']['pt'] ?? null;
            $nameEn = $meta['name_i18n']['en-US'] ?? null;
            $descriptionPt = $meta['description_i18n']['pt'] ?? null;
            $descriptionEn = $meta['description_i18n']['en-US'] ?? null;

            $resolvedName = $namePt ?: $nameEn ?: 'Unknown';
            $resolvedDescription = $descriptionPt ?: $descriptionEn;
            $resolvedImage = (string)($meta['cover_url'] ?? '');
            $sourceLocale = $namePt ? 'pt' : (($nameEn || $descriptionEn) ? 'en-US' : ($meta['source_locale'] ?? 'pt'));

            $payload = [
                'name' => Str::limit((string)$resolvedName, 256, ''),
                'image' => Str::limit($resolvedImage, 512, ''),
                'description' => $resolvedDescription,
                'publisher' => Str::limit((string)($meta['publisher'] ?? 'Unknown'), 64, ''),
                'languages' => Str::limit(implode(', ', $meta['languages'] ?? []), 256, ''),
                'rating' => isset($meta['rating']) ? (int)$meta['rating'] : 0,
                'size' => Str::limit((string)($meta['size'] ?? ''), 16, ''),
            ];

            if ($supportsI18nColumns) {
                $payload = array_merge($payload, [
                    'source_locale' => $sourceLocale,
                    'name_i18n' => $meta['name_i18n'] ?? null,
                    'description_i18n' => $meta['description_i18n'] ?? null,
                    'languages_json' => $meta['languages'] ?? null,
                    'categories_json' => $meta['categories'] ?? null,
                    'screenshots_json' => $meta['screenshots'] ?? null,
                    'cover_url' => $meta['cover_url'] ?? null,
                ]);
            }

            GameData::updateOrCreate(['titleid' => $titleId], $payload);
        }

        $this->info('Dados do GameData atualizados com sucesso!');
        return 0;
    }

    private function toCandidate(array $game, string $locale, int $weight): array
    {
        $name = trim((string)($game['name'] ?? ''));
        $description = trim((string)($game['description'] ?? ''));
        $languages = array_values(array_filter((array)($game['languages'] ?? [])));
        $categories = array_values(array_filter((array)($game['category'] ?? [])));
        $screenshots = array_values(array_filter((array)($game['screenshots'] ?? [])));

        $cover = (string)($game['bannerUrl'] ?? '');
        if ($cover === '') {
            $cover = (string)($game['iconUrl'] ?? '');
        }

        return [
            'source_locale' => $locale,
            'source_weight' => $weight,
            'name' => $name,
            'description' => $description,
            'publisher' => trim((string)($game['publisher'] ?? 'Unknown')),
            'languages' => $languages,
            'categories' => $categories,
            'screenshots' => $screenshots,
            'cover_url' => $cover ?: null,
            'rating' => isset($game['rating']) ? (int)$game['rating'] : null,
            'size' => (string)($game['size'] ?? ''),
            'name_i18n' => $name !== '' ? [$locale => $name] : [],
            'description_i18n' => $description !== '' ? [$locale => $description] : [],
        ];
    }

    private function mergeCandidates(array $base, array $incoming): array
    {
        $baseWeight = (int)($base['source_weight'] ?? 0);
        $incomingWeight = (int)($incoming['source_weight'] ?? 0);
        $preferIncoming = $incomingWeight >= $baseWeight;

        $merged = $base;

        $merged['source_locale'] = $preferIncoming ? ($incoming['source_locale'] ?? $base['source_locale']) : $base['source_locale'];
        $merged['source_weight'] = max($baseWeight, $incomingWeight);

        foreach (['name', 'description', 'publisher', 'cover_url', 'rating', 'size'] as $k) {
            $incomingVal = $incoming[$k] ?? null;
            $baseVal = $base[$k] ?? null;
            $isIncomingUseful = !($incomingVal === null || $incomingVal === '');
            if (($preferIncoming && $isIncomingUseful) || ($baseVal === null || $baseVal === '')) {
                $merged[$k] = $incomingVal;
            }
        }

        $merged['languages'] = array_values(array_unique(array_merge(
            (array)($base['languages'] ?? []),
            (array)($incoming['languages'] ?? [])
        )));
        $merged['categories'] = array_values(array_unique(array_merge(
            (array)($base['categories'] ?? []),
            (array)($incoming['categories'] ?? [])
        )));
        $merged['screenshots'] = array_values(array_unique(array_merge(
            (array)($base['screenshots'] ?? []),
            (array)($incoming['screenshots'] ?? [])
        )));

        $merged['name_i18n'] = array_merge(
            (array)($base['name_i18n'] ?? []),
            (array)($incoming['name_i18n'] ?? [])
        );
        $merged['description_i18n'] = array_merge(
            (array)($base['description_i18n'] ?? []),
            (array)($incoming['description_i18n'] ?? [])
        );

        return $merged;
    }
}
