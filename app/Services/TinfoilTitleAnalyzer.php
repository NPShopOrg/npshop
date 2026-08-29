<?php

namespace App\Services;

use App\Models\Cheat;
use App\Models\CheatBuild;
use App\Models\Game;
use App\Models\ModuleBuild;
use App\Models\User;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class TinfoilTitleAnalyzer
{
    public function analyzeTitle(string $titleId): array
    {
        $normalizedTitleId = nps_normalize_titleid($titleId);
        if ($normalizedTitleId === null) {
            return ['ok' => false, 'reason' => 'invalid_titleid'];
        }

        $url = $this->buildTitleUrl($normalizedTitleId);

        try {
            $response = Http::timeout(20)
                ->connectTimeout(8)
                ->retry(2, 400)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0 (compatible; NPSHopBot/1.0; +https://npshop.com)',
                    'Accept' => 'text/html,application/xhtml+xml',
                ])
                ->get($url);
        } catch (\Throwable $e) {
            return ['ok' => false, 'reason' => 'request_failed', 'message' => $e->getMessage(), 'title_id' => $normalizedTitleId];
        }

        if (!$response->successful()) {
            return [
                'ok' => false,
                'reason' => 'http_' . $response->status(),
                'message' => 'Falha ao carregar página da Tinfoil.',
                'title_id' => $normalizedTitleId,
                'status' => $response->status(),
            ];
        }

        return $this->parseHtml($response->body(), $normalizedTitleId, $url);
    }

    public function parseHtml(string $html, string $titleId, ?string $sourceUrl = null): array
    {
        $normalizedTitleId = nps_normalize_titleid($titleId);
        if ($normalizedTitleId === null) {
            return ['ok' => false, 'reason' => 'invalid_titleid'];
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $loaded = $document->loadHTML($html);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if (!$loaded) {
            return ['ok' => false, 'reason' => 'html_parse_failed', 'title_id' => $normalizedTitleId];
        }

        $xpath = new DOMXPath($document);
        $title = $this->extractText($xpath, '//*[@id="title"]//*[contains(concat(" ", normalize-space(@class), " "), " title ")]');
        $fields = $this->parseFields($xpath);
        $patches = $this->parseSimpleTable($xpath, 'Patches', ['date', 'version']);
        $buildIds = $this->parseSimpleTable($xpath, "Build ID's", ['build_id', 'version']);
        $cheats = $this->parseCheatTable($xpath);
        $versionBuildMap = $this->buildVersionBuildMap($buildIds);

        foreach ($cheats as &$cheat) {
            $versionKey = $this->normalizeVersionLabel($cheat['patch'] ?? null);
            $mappedBuild = $versionBuildMap[$versionKey] ?? null;
            $cheat['build_id'] = $mappedBuild['build_id'] ?? null;
            $cheat['build_id_short'] = $mappedBuild['build_id_short'] ?? null;
        }
        unset($cheat);

        return [
            'ok' => true,
            'title_id' => $normalizedTitleId,
            'source_url' => $sourceUrl ?: $this->buildTitleUrl($normalizedTitleId),
            'title' => $title !== '' ? $title : Game::resolveTitleByTitleId($normalizedTitleId, $normalizedTitleId),
            'fields' => $fields,
            'patches' => $patches,
            'build_ids' => $buildIds,
            'cheats' => $cheats,
            'summary' => [
                'patch_count' => count($patches),
                'build_count' => count($buildIds),
                'cheat_count' => count($cheats),
                'version_build_map' => $versionBuildMap,
            ],
        ];
    }

    public function analyzeAndPersist(string $titleId): array
    {
        $analysis = $this->analyzeTitle($titleId);
        if (!($analysis['ok'] ?? false)) {
            return $analysis;
        }

        return array_merge($analysis, ['persisted' => $this->persistAnalysis($analysis)]);
    }

    public function persistAnalysis(array $analysis): array
    {
        $titleId = nps_normalize_titleid((string) ($analysis['title_id'] ?? null));
        if ($titleId === null) {
            throw new \InvalidArgumentException('TitleID inválido para persistência.');
        }

        $systemUserId = $this->resolveSystemUserId();
        if ($systemUserId === null) {
            throw new \RuntimeException('Nenhum usuário elegível encontrado para created_by.');
        }

        $gameId = Game::query()
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->orderByRaw("COALESCE(title, '') ASC")
            ->value('id');

        $title = trim((string) ($analysis['title'] ?? '')) ?: Game::resolveTitleByTitleId($titleId, $titleId);
        $sourceUrl = trim((string) ($analysis['source_url'] ?? $this->buildTitleUrl($titleId)));
        $fields = is_array($analysis['fields'] ?? null) ? $analysis['fields'] : [];
        $patches = is_array($analysis['patches'] ?? null) ? $analysis['patches'] : [];
        $buildIds = is_array($analysis['build_ids'] ?? null) ? $analysis['build_ids'] : [];
        $cheats = is_array($analysis['cheats'] ?? null) ? $analysis['cheats'] : [];
        $patchMap = [];

        foreach ($patches as $patch) {
            $versionKey = $this->normalizeVersionLabel($patch['version'] ?? null);
            if ($versionKey === null) {
                continue;
            }

            $patchMap[$versionKey] = [
                'date' => trim((string) ($patch['date'] ?? '')) ?: null,
                'version' => $patch['version'] ?? null,
            ];
        }

        $counts = [
            'module_builds_upserted' => 0,
            'cheats_created' => 0,
            'cheats_updated' => 0,
            'cheat_builds_upserted' => 0,
        ];

        DB::transaction(function () use (
            $titleId,
            $title,
            $sourceUrl,
            $fields,
            $patches,
            $buildIds,
            $cheats,
            $patchMap,
            $gameId,
            $systemUserId,
            &$counts
        ) {
            $moduleBuildMap = [];
            $buildGroups = [];

            foreach ($buildIds as $buildRow) {
                $buildId = $this->normalizeBuildId($buildRow['build_id'] ?? null);
                $version = $this->normalizeVersionLabel($buildRow['version'] ?? null);
                if ($buildId === null) {
                    continue;
                }

                if (!isset($buildGroups[$buildId])) {
                    $buildGroups[$buildId] = [
                        'build_id' => $buildId,
                        'versions' => [],
                        'patch_dates' => [],
                    ];
                }

                if ($version !== null) {
                    $buildGroups[$buildId]['versions'][] = $version;
                    $buildGroups[$buildId]['patch_dates'][$version] = $patchMap[$version]['date'] ?? null;
                }
            }

            foreach ($buildGroups as $buildId => $group) {
                $versions = array_values(array_unique(array_filter($group['versions'])));
                sort($versions, SORT_NATURAL);
                $primaryVersion = end($versions) ?: null;
                $patchDates = array_filter($group['patch_dates'], fn ($value) => $value !== null && $value !== '');

                $metadata = [
                    'source' => 'tinfoil.media',
                    'tinfoil' => [
                        'source_url' => $sourceUrl,
                        'version' => $primaryVersion,
                        'versions' => $versions,
                        'build_id' => $buildId,
                        'build_id_short' => $this->shortBuildId($buildId),
                        'patch_date' => $primaryVersion ? ($patchDates[$primaryVersion] ?? null) : null,
                        'patch_dates' => $patchDates,
                        'fields' => $fields,
                        'captured_at' => now()->toIso8601String(),
                    ],
                ];

                $moduleBuild = ModuleBuild::query()->updateOrCreate(
                    [
                        'title_id' => $titleId,
                        'build_id' => $buildId,
                    ],
                    [
                        'name' => $title,
                        'notes' => 'Analisado via tinfoil.media',
                        'metadata' => $metadata,
                    ]
                );

                $counts['module_builds_upserted']++;
                foreach ($versions as $version) {
                    $moduleBuildMap[$version] = $moduleBuild;
                }
            }

            foreach ($cheats as $cheatRow) {
                $cheatTitle = trim((string) ($cheatRow['name'] ?? ''));
                $codeLines = array_values(array_filter(
                    array_map(fn ($line) => trim((string) $line), $cheatRow['codes'] ?? []),
                    fn ($line) => $line !== ''
                ));

                if ($cheatTitle === '' || $codeLines === []) {
                    continue;
                }

                $version = $this->normalizeVersionLabel($cheatRow['patch'] ?? null);
                $buildId = $this->normalizeBuildId($cheatRow['build_id'] ?? null);
                $codeSnippet = implode("\n", $codeLines);
                $dateAdded = trim((string) ($cheatRow['date_added'] ?? '')) ?: null;
                $description = 'Importado automaticamente da Tinfoil para ' . ($cheatRow['patch'] ?? 'versão desconhecida') . '.';

                $metadata = [
                    'source' => 'tinfoil.media',
                    'game_title' => $title,
                    'game_platform' => 'Nintendo Switch',
                    'tinfoil' => [
                        'source_url' => $sourceUrl,
                        'patch_version' => $cheatRow['patch'] ?? null,
                        'build_id' => $buildId,
                        'build_id_short' => $buildId ? $this->shortBuildId($buildId) : null,
                        'date_added' => $dateAdded,
                        'patch_date' => $patchMap[$version]['date'] ?? null,
                        'code_hash' => sha1($codeSnippet),
                        'captured_at' => now()->toIso8601String(),
                        'fields' => $fields,
                    ],
                ];

                $existing = Cheat::query()
                    ->where('created_by', $systemUserId)
                    ->where('titleid', $titleId)
                    ->where('title', $cheatTitle)
                    ->where('category', 'tinfoil.media')
                    ->where('description', $description)
                    ->where(function ($query) use ($buildId) {
                        if ($buildId === null) {
                            $query->whereNull('pid');
                        } else {
                            $query->where('pid', $buildId);
                        }
                    })
                    ->first();

                if ($existing) {
                    $existing->fill([
                        'game_id' => $gameId ?: $existing->game_id,
                        'description' => $description,
                        'code_snippet' => $codeSnippet,
                        'visibility' => 'private',
                        'metadata' => $metadata,
                        'is_active' => true,
                        'approved_by' => $systemUserId,
                    ])->save();
                    $cheat = $existing;
                    $counts['cheats_updated']++;
                } else {
                    $cheat = Cheat::query()->create([
                        'game_id' => $gameId,
                        'title' => $cheatTitle,
                        'titleid' => $titleId,
                        'pid' => $buildId,
                        'category' => 'tinfoil.media',
                        'description' => $description,
                        'code_snippet' => $codeSnippet,
                        'metadata' => $metadata,
                        'is_active' => true,
                        'visibility' => 'private',
                        'created_by' => $systemUserId,
                        'approved_by' => $systemUserId,
                    ]);
                    $counts['cheats_created']++;
                }

                $moduleBuild = $version !== null ? ($moduleBuildMap[$version] ?? null) : null;
                if ($moduleBuild) {
                    CheatBuild::query()->updateOrCreate(
                        [
                            'cheat_id' => $cheat->id,
                            'module_build_id' => $moduleBuild->id,
                        ],
                        [
                            'build_label' => $cheatRow['patch'] ?? null,
                            'compatibility_notes' => $buildId
                                ? 'Tinfoil build ' . $this->shortBuildId($buildId)
                                : 'Tinfoil sem build id associado',
                        ]
                    );

                    $counts['cheat_builds_upserted']++;
                }
            }
        });

        return $counts;
    }

    private function parseFields(DOMXPath $xpath): array
    {
        $result = [];
        $nodes = $xpath->query('//*[@id="title"]//ul[contains(concat(" ", normalize-space(@class), " "), " fields ")]/li');
        if (!$nodes) {
            return $result;
        }

        foreach ($nodes as $node) {
            $labelNode = $xpath->query('.//h4[1]', $node)?->item(0);
            $valueNode = $xpath->query('.//div[1]', $node)?->item(0);
            if (!$labelNode || !$valueNode) {
                continue;
            }

            $label = $this->normalizeLabel($labelNode->textContent);
            $value = $this->normalizeText($valueNode->textContent);

            if ($label === '' || $value === '') {
                continue;
            }

            $result[$label] = $value;
        }

        return $result;
    }

    private function parseSimpleTable(DOMXPath $xpath, string $heading, array $keys): array
    {
        $headingNode = $xpath->query(sprintf('//*[self::h2 or self::h4][normalize-space()="%s"][1]', $heading))->item(0);
        if (!$headingNode) {
            return [];
        }

        $rows = $xpath->query('./following-sibling::*[1]//tbody/tr', $headingNode);
        if (!$rows) {
            return [];
        }

        $items = [];
        foreach ($rows as $row) {
            $cols = $xpath->query('./td', $row);
            if (!$cols || $cols->length < count($keys)) {
                continue;
            }

            $item = [];
            foreach ($keys as $index => $key) {
                $item[$key] = $this->normalizeText($cols->item($index)?->textContent ?? '');
            }

            if (array_filter($item, fn ($value) => $value !== '')) {
                $items[] = $item;
            }
        }

        return $items;
    }

    private function parseCheatTable(DOMXPath $xpath): array
    {
        $headingNode = $xpath->query('//*[self::h2 or self::h4][normalize-space()="Cheats"][1]')->item(0);
        if (!$headingNode) {
            return [];
        }

        $rows = $xpath->query('./following-sibling::*[1]//tbody/tr', $headingNode);
        if (!$rows) {
            return [];
        }

        $items = [];
        foreach ($rows as $row) {
            $cols = $xpath->query('./td', $row);
            if (!$cols || $cols->length < 4) {
                continue;
            }

            $codes = [];
            $codeNodes = $xpath->query('.//ul[contains(concat(" ", normalize-space(@class), " "), " cheat ")]/li', $cols->item(3));
            if ($codeNodes) {
                foreach ($codeNodes as $codeNode) {
                    $line = $this->normalizeText($codeNode->textContent);
                    if ($line !== '') {
                        $codes[] = $line;
                    }
                }
            }

            $items[] = [
                'name' => $this->normalizeText($cols->item(0)?->textContent ?? ''),
                'patch' => $this->normalizeText($cols->item(1)?->textContent ?? ''),
                'date_added' => $this->normalizeText($cols->item(2)?->textContent ?? ''),
                'codes' => $codes,
            ];
        }

        return array_values(array_filter($items, fn ($item) => ($item['name'] ?? '') !== ''));
    }

    private function buildVersionBuildMap(array $buildIds): array
    {
        $map = [];

        foreach ($buildIds as $row) {
            $version = $this->normalizeVersionLabel($row['version'] ?? null);
            $buildId = $this->normalizeBuildId($row['build_id'] ?? null);
            if ($version === null || $buildId === null) {
                continue;
            }

            $map[$version] = [
                'version' => $row['version'] ?? null,
                'build_id' => $buildId,
                'build_id_short' => $this->shortBuildId($buildId),
            ];
        }

        return $map;
    }

    private function extractText(DOMXPath $xpath, string $query): string
    {
        return $this->normalizeText($xpath->query($query)->item(0)?->textContent ?? '');
    }

    private function normalizeText(?string $value): string
    {
        $text = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/\s+/u', ' ', $text) ?? $text;

        return trim($text);
    }

    private function normalizeLabel(?string $value): string
    {
        $label = Str::of($this->normalizeText($value))
            ->lower()
            ->replaceMatches('/[^a-z0-9]+/', '_')
            ->trim('_')
            ->value();

        return $label;
    }

    private function normalizeVersionLabel(?string $value): ?string
    {
        $version = strtoupper(trim((string) $value));
        if ($version === '') {
            return null;
        }

        return $version;
    }

    private function normalizeBuildId(?string $value): ?string
    {
        $buildId = strtoupper(trim((string) $value));
        if ($buildId === '') {
            return null;
        }

        if (!preg_match('/^[A-F0-9]{16,64}$/', $buildId)) {
            return null;
        }

        return $buildId;
    }

    private function shortBuildId(string $buildId): string
    {
        return substr($buildId, 0, 16);
    }

    private function buildTitleUrl(string $titleId): string
    {
        return 'https://tinfoil.media/Title/' . strtoupper($titleId);
    }

    private function resolveSystemUserId(): ?int
    {
        return User::query()
            ->whereIn('type', ['super admin', 'super_admin', 'admin'])
            ->orderBy('id')
            ->value('id')
            ?? User::query()->orderBy('id')->value('id');
    }
}
