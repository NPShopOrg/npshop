<?php

namespace App\Services;

use Illuminate\Support\Str;
use ZipArchive;

class EdiZonConfigParserService
{
    private string $repoPath;

    public function __construct()
    {
        $configured = (string)config('services.edizon.repo_path', '');
        $this->repoPath = rtrim($configured, '/\\');
    }

    public function analyzeZip(ZipArchive $zip, array $hints = []): ?array
    {
        $titleId = strtoupper((string)($hints['title_id'] ?? ''));
        if (!preg_match('/^[A-F0-9]{16}$/', $titleId)) {
            return null;
        }

        if ($this->repoPath === '' || !is_dir($this->repoPath)) {
            return null;
        }

        $configPayload = $this->loadConfigForTitleId($titleId);
        if ($configPayload === null) {
            return null;
        }

        $sections = $this->extractSections($configPayload['json']);
        if (empty($sections)) {
            return null;
        }

        $zipEntries = $this->listZipEntries($zip);
        if (empty($zipEntries)) {
            return null;
        }

        $best = null;
        $matchedEntries = [];
        $supportedFileTypes = ['bin', 'json', 'xmls', 'mk8', 'dktf', 'yoshicw', 'smash'];
        $unsupportedFileTypes = [];
        $insightFields = [];

        foreach ($sections as $section) {
            $filetype = strtolower((string)($section['filetype'] ?? ''));
            $matchedEntry = $this->findMatchingEntry($zipEntries, $section);
            if ($matchedEntry === null) {
                continue;
            }
            $matchedEntries[] = $matchedEntry;

            if (!in_array($filetype, $supportedFileTypes, true)) {
                if ($filetype !== '') {
                    $unsupportedFileTypes[$filetype] = true;
                }
                continue;
            }

            $raw = $zip->getFromName($matchedEntry);
            if (!is_string($raw) || $raw === '') {
                continue;
            }

            $insightFields = array_merge(
                $insightFields,
                $this->extractInsightFields(
                    $raw,
                    $filetype,
                    is_array($section['items'] ?? null) ? $section['items'] : []
                )
            );

            $special = $this->deriveSpecialProgressCandidate(
                $titleId,
                $raw,
                $filetype,
                is_array($section['items'] ?? null) ? $section['items'] : []
            );
            if ($special !== null) {
                $special['source_file'] = $matchedEntry;
                $special['filetype'] = $filetype;
                if ($best === null || ($special['score'] ?? 0) > ($best['score'] ?? 0)) {
                    $best = $special;
                }
                continue;
            }

            $candidate = $this->findProgressCandidate(
                $raw,
                $filetype,
                is_array($section['items'] ?? null) ? $section['items'] : []
            );

            if ($candidate === null) {
                continue;
            }

            if ($best === null || ($candidate['score'] ?? 0) > ($best['score'] ?? 0)) {
                $candidate['source_file'] = $matchedEntry;
                $candidate['filetype'] = $filetype;
                $best = $candidate;
            }
        }

        $insightPayload = $this->buildInsightPayload(
            $insightFields,
            $best,
            array_values(array_keys($unsupportedFileTypes)),
            $matchedEntries
        );

        if ($best === null) {
            $reason = empty($matchedEntries) ? 'no_matching_entry' : 'matching_entry_without_progress_candidate';
            return [
                'progress_percent' => null,
                'stats' => [
                    'enabled' => true,
                    'title_id' => $titleId,
                    'config_path' => $configPayload['path'],
                    'match' => false,
                    'matched_entry' => $matchedEntries[0] ?? null,
                    'matched_entries_count' => count($matchedEntries),
                    'reason' => $reason,
                    'fields' => $insightPayload['fields'],
                    'highlights' => $insightPayload['highlights'],
                    'summary_text' => $insightPayload['summary_text'],
                    'warnings' => $insightPayload['warnings'],
                    'unsupported_filetypes' => array_values(array_keys($unsupportedFileTypes)),
                ],
            ];
        }

        return [
            'progress_percent' => $best['percent'],
            'stats' => [
                'enabled' => true,
                'title_id' => $titleId,
                'config_path' => $configPayload['path'],
                'match' => true,
                'source_file' => $best['source_file'] ?? null,
                'filetype' => $best['filetype'] ?? null,
                'item_name' => $best['name'] ?? null,
                'raw_value' => $best['raw_value'] ?? null,
                'confidence' => $best['confidence'] ?? 'low',
                'derived' => $best['derived'] ?? null,
                'matched_entries_count' => count($matchedEntries),
                'fields' => $insightPayload['fields'],
                'highlights' => $insightPayload['highlights'],
                'summary_text' => $insightPayload['summary_text'],
                'warnings' => $insightPayload['warnings'],
                'unsupported_filetypes' => array_values(array_keys($unsupportedFileTypes)),
            ],
        ];
    }

    private function loadConfigForTitleId(string $titleId): ?array
    {
        $current = $titleId;
        for ($i = 0; $i < 5; $i++) {
            $path = $this->repoPath . DIRECTORY_SEPARATOR . 'Configs' . DIRECTORY_SEPARATOR . $current . '.json';
            if (!is_file($path)) {
                return null;
            }

            $raw = file_get_contents($path);
            if (!is_string($raw) || trim($raw) === '') {
                return null;
            }

            $json = json_decode($raw, true);
            if (!is_array($json)) {
                return null;
            }

            $redirect = strtoupper((string)($json['useInstead'] ?? ''));
            if ($redirect !== '' && preg_match('/^([A-F0-9]{16})\.JSON$/', $redirect, $m)) {
                $current = $m[1];
                continue;
            }

            return [
                'path' => $path,
                'json' => $json,
            ];
        }

        return null;
    }

    private function extractSections(array $config): array
    {
        $sections = [];
        $metaKeys = ['author', 'scriptLanguage', 'beta', 'startupMessage', 'useInstead'];

        if (isset($config['all']) && is_array($config['all'])) {
            foreach ($config['all'] as $section) {
                if (is_array($section)) {
                    $sections[] = $section;
                }
            }
            return $sections;
        }

        foreach ($config as $key => $value) {
            if (in_array((string)$key, $metaKeys, true)) {
                continue;
            }
            if (!is_array($value)) {
                continue;
            }
            foreach ($value as $section) {
                if (is_array($section)) {
                    $sections[] = $section;
                }
            }
            if (!empty($sections)) {
                return $sections;
            }
        }

        return $sections;
    }

    private function listZipEntries(ZipArchive $zip): array
    {
        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i) ?? '';
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }
            $entries[] = str_replace('\\', '/', $name);
        }
        return $entries;
    }

    private function findMatchingEntry(array $entries, array $section): ?string
    {
        $paths = is_array($section['saveFilePaths'] ?? null) ? $section['saveFilePaths'] : [''];
        $filePattern = (string)($section['files'] ?? '');
        if ($filePattern === '') {
            return null;
        }

        foreach ($entries as $entry) {
            $fileName = basename($entry);
            if (!$this->matchesPattern($filePattern, $fileName)) {
                continue;
            }

            $dir = trim(dirname($entry), '.');
            $segments = $dir === '' ? [] : explode('/', str_replace('\\', '/', $dir));
            if ($this->matchesPathSegments($paths, $segments)) {
                return $entry;
            }
        }

        return null;
    }

    private function matchesPathSegments(array $pathPatterns, array $segments): bool
    {
        if (count($pathPatterns) === 1 && ((string)$pathPatterns[0]) === '') {
            return empty($segments);
        }

        if (count($pathPatterns) !== count($segments)) {
            return false;
        }

        foreach ($pathPatterns as $idx => $pattern) {
            if (!$this->matchesPattern((string)$pattern, (string)$segments[$idx])) {
                return false;
            }
        }

        return true;
    }

    private function findProgressCandidate(string $raw, string $filetype, array $items): ?array
    {
        if (empty($items)) {
            return null;
        }

        $jsonData = null;
        $xmlData = null;
        if ($filetype === 'json') {
            $jsonData = json_decode($raw, true);
            if (!is_array($jsonData)) {
                return null;
            }
        } elseif ($filetype === 'xmls') {
            $xmlData = @simplexml_load_string($raw);
            if ($xmlData === false) {
                return null;
            }
        }

        $best = null;

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $name = (string)($item['name'] ?? '');
            $category = (string)($item['category'] ?? '');
            $score = $this->scoreItem($name, $category);
            if ($score < 5) {
                continue;
            }

            $rawValue = $this->extractItemValue($raw, $jsonData, $xmlData, $filetype, $item);
            if ($rawValue === null) {
                continue;
            }

            $percent = $this->normalizeToPercent($rawValue, $item, $name, $category);
            if ($percent === null) {
                continue;
            }

            $candidate = [
                'name' => $name,
                'score' => $score,
                'percent' => $percent,
                'raw_value' => is_scalar($rawValue) ? (string)$rawValue : null,
                'confidence' => $score >= 8 ? 'high' : ($score >= 6 ? 'medium' : 'low'),
            ];

            if ($best === null || $candidate['score'] > $best['score']) {
                $best = $candidate;
            }
        }

        return $best;
    }

    private function scoreItem(string $name, string $category): int
    {
        $text = strtolower(trim($name . ' ' . $category));
        if ($text === '') {
            return 0;
        }

        $negative = [
            'coin', 'money', 'gold', 'rupee', 'hp', 'xp', 'heart', 'weapon', 'armor', 'item', 'ammo', 'cash',
        ];
        $positiveStrong = [
            'progress', 'completion', 'story', 'percent', '%',
        ];
        $positiveWeak = [
            'chapter', 'stage', 'episode', 'campaign', 'main', 'ending',
        ];

        $score = 0;
        foreach ($positiveStrong as $word) {
            if (str_contains($text, $word)) {
                $score += 5;
            }
        }
        foreach ($positiveWeak as $word) {
            if (str_contains($text, $word)) {
                $score += 2;
            }
        }

        foreach ($negative as $word) {
            if (str_contains($text, $word)) {
                $score -= 3;
            }
        }

        return $score;
    }

    private function extractItemValue(string $raw, ?array $jsonData, $xmlData, string $filetype, array $item): int|string|float|bool|null
    {
        return match ($filetype) {
            'bin' => $this->extractBinValue($raw, $item),
            'mk8' => $this->extractBinValue($raw, $item),
            'dktf' => $this->extractBigEndianBinValue($raw, $item),
            'yoshicw' => $this->extractYoshiCraftedWorldValue($raw, $item),
            'smash' => $this->extractSmashValue($raw, $item),
            'json' => $this->extractJsonValue($jsonData, $item),
            'xmls' => $this->extractXmlValue($xmlData, $item),
            default => null,
        };
    }

    private function deriveSpecialProgressCandidate(string $titleId, string $raw, string $filetype, array $items): ?array
    {
        // Mario Kart 8 Deluxe
        if ($titleId !== '0100152000022000' || $filetype !== 'mk8') {
            return null;
        }

        $rows = [];
        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $name = (string)($item['name'] ?? '');
            $value = $this->extractBinValue($raw, $item);
            if ($value === null) {
                continue;
            }

            if (preg_match('/^(Racing|Ballon Battle|Renegade Roundup|Bob-omb Blast|Coin Runners|Shine Thief) \((All|Gold|Silver|Bronze)\)$/i', $name, $m)) {
                $mode = strtolower($m[1]);
                $tier = strtolower($m[2]);
                if (!isset($rows[$mode])) {
                    $rows[$mode] = [
                        'all' => 0,
                        'gold' => 0,
                        'silver' => 0,
                        'bronze' => 0,
                    ];
                }
                $rows[$mode][$tier] += max(0, (int)$value);
            }
        }

        if (empty($rows)) {
            return null;
        }

        $weightedSum = 0.0;
        $weightBase = 0.0;
        foreach ($rows as $mode => $vals) {
            $all = (int)($vals['all'] ?? 0);
            if ($all <= 0) {
                continue;
            }

            $gold = max(0, (int)($vals['gold'] ?? 0));
            $silver = max(0, (int)($vals['silver'] ?? 0));
            $bronze = max(0, (int)($vals['bronze'] ?? 0));
            $score = $gold + (0.7 * $silver) + (0.4 * $bronze);
            $ratio = $all > 0 ? min(1.0, $score / $all) : 0.0;

            $weightedSum += $ratio * $all;
            $weightBase += $all;
        }

        if ($weightBase <= 0) {
            // The save matched and counters exist but are still empty; treat it as 0% progress.
            return [
                'name' => 'mk8_derived_medals',
                'score' => 40,
                'percent' => 0,
                'raw_value' => '0',
                'confidence' => 'low',
                'derived' => [
                    'formula' => 'weighted_medals_over_all',
                    'weights' => ['gold' => 1.0, 'silver' => 0.7, 'bronze' => 0.4],
                    'modes' => $rows,
                    'fallback' => 'all_rows_zero',
                ],
            ];
        }

        $percent = $this->clampPercent((int)round(($weightedSum / $weightBase) * 100));

        return [
            'name' => 'mk8_derived_medals',
            'score' => 50,
            'percent' => $percent,
            'raw_value' => null,
            'confidence' => 'medium',
            'derived' => [
                'formula' => 'weighted_medals_over_all',
                'weights' => ['gold' => 1.0, 'silver' => 0.7, 'bronze' => 0.4],
                'modes' => $rows,
            ],
        ];
    }

    private function extractBinValue(string $raw, array $item): ?int
    {
        $intArgs = is_array($item['intArgs'] ?? null) ? $item['intArgs'] : [];
        $strArgs = is_array($item['strArgs'] ?? null) ? $item['strArgs'] : [];
        if (count($intArgs) < 2 || count($strArgs) < 2) {
            return null;
        }

        $addressSize = max(1, (int)$intArgs[0]);
        $valueSize = max(1, (int)$intArgs[1]);
        $indirectHex = strtoupper((string)$strArgs[0]);
        $addressHex = strtoupper((string)$strArgs[1]);

        if (!preg_match('/^[0-9A-F]+$/', $indirectHex) || !preg_match('/^[0-9A-F]+$/', $addressHex)) {
            return null;
        }

        $indirectAddress = hexdec($indirectHex);
        $address = hexdec($addressHex);
        $offset = 0;

        if ($indirectAddress !== 0) {
            $indirect = $this->readUnsignedLittleEndian($raw, $indirectAddress, $addressSize);
            if ($indirect === null) {
                return null;
            }
            $offset = $indirect;
        }

        return $this->readUnsignedLittleEndian($raw, $offset + $address, $valueSize);
    }

    private function extractJsonValue(?array $jsonData, array $item): int|string|float|bool|null
    {
        if (!is_array($jsonData)) {
            return null;
        }
        $strArgs = is_array($item['strArgs'] ?? null) ? $item['strArgs'] : [];
        if (empty($strArgs)) {
            return null;
        }

        $value = $jsonData;
        foreach ($strArgs as $key) {
            $part = (string)$key;
            if ($part === '') {
                continue;
            }
            if (str_starts_with($part, '\\')) {
                $idx = (int)ltrim($part, '\\');
                if (!is_array($value) || !array_key_exists($idx, $value)) {
                    return null;
                }
                $value = $value[$idx];
                continue;
            }
            if (!is_array($value) || !array_key_exists($part, $value)) {
                return null;
            }
            $value = $value[$part];
        }

        return is_scalar($value) ? $value : null;
    }

    private function extractXmlValue($xmlData, array $item): int|string|float|bool|null
    {
        if ($xmlData === null) {
            return null;
        }

        $strArgs = is_array($item['strArgs'] ?? null) ? $item['strArgs'] : [];
        if (empty($strArgs)) {
            return null;
        }

        $cursor = $xmlData;
        foreach ($strArgs as $partRaw) {
            $part = (string)$partRaw;
            if ($part === '') {
                continue;
            }

            if (str_starts_with($part, '@')) {
                $attrName = substr($part, 1);
                if ($attrName === '' || !isset($cursor[$attrName])) {
                    return null;
                }
                return (string)$cursor[$attrName];
            }

            if (!isset($cursor->{$part})) {
                return null;
            }
            $cursor = $cursor->{$part};
        }

        return (string)$cursor;
    }

    private function extractInsightFields(string $raw, string $filetype, array $items): array
    {
        if (empty($items)) {
            return [];
        }

        $jsonData = null;
        $xmlData = null;
        if ($filetype === 'json') {
            $jsonData = json_decode($raw, true);
            if (!is_array($jsonData)) {
                return [];
            }
        } elseif ($filetype === 'xmls') {
            $xmlData = @simplexml_load_string($raw);
            if ($xmlData === false) {
                return [];
            }
        }

        $fields = [];
        $boolCategories = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }

            $rawValue = $this->extractItemValue($raw, $jsonData, $xmlData, $filetype, $item);
            if ($rawValue === null) {
                continue;
            }

            $field = $this->buildInsightField($rawValue, $item);
            if ($field === null) {
                continue;
            }

            if (($field['kind'] ?? '') === 'bool') {
                $categoryKey = (string)($field['category'] ?? 'Outros');
                if (!isset($boolCategories[$categoryKey])) {
                    $boolCategories[$categoryKey] = [
                        'enabled' => 0,
                        'total' => 0,
                    ];
                }
                $boolCategories[$categoryKey]['total']++;
                if (($field['value'] ?? 0) === 1) {
                    $boolCategories[$categoryKey]['enabled']++;
                }

                if (($field['importance'] ?? 0) >= 8) {
                    $fields[] = $field;
                }
                continue;
            }

            $fields[] = $field;
        }

        foreach ($boolCategories as $category => $counts) {
            if (($counts['total'] ?? 0) < 3) {
                continue;
            }

            $fields[] = [
                'key' => 'group_' . Str::slug((string)$category, '_'),
                'label' => $category,
                'category' => 'Colecao',
                'value' => $counts['enabled'] . '/' . $counts['total'],
                'display_value' => $counts['enabled'] . '/' . $counts['total'],
                'kind' => 'group',
                'importance' => 7,
            ];
        }

        usort($fields, function (array $a, array $b) {
            $importanceCompare = ((int)($b['importance'] ?? 0)) <=> ((int)($a['importance'] ?? 0));
            if ($importanceCompare !== 0) {
                return $importanceCompare;
            }

            return strcasecmp((string)($a['label'] ?? ''), (string)($b['label'] ?? ''));
        });

        return array_values(array_slice($fields, 0, 24));
    }

    private function buildInsightField(int|string|float|bool $rawValue, array $item): ?array
    {
        $label = trim((string)($item['name'] ?? ''));
        if ($label === '') {
            return null;
        }

        $category = trim((string)($item['category'] ?? 'Geral'));
        $widget = is_array($item['widget'] ?? null) ? $item['widget'] : [];
        $kind = strtolower((string)($widget['type'] ?? ''));
        if ($kind === '') {
            $kind = is_bool($rawValue) ? 'bool' : (is_numeric($rawValue) ? 'number' : 'text');
        }

        $importance = $this->scoreInsightImportance($label, $category, $kind);
        if ($importance <= 0) {
            return null;
        }

        $displayValue = $this->formatInsightValue($rawValue, $kind, $widget);

        return [
            'key' => Str::slug($category . ' ' . $label, '_'),
            'label' => $label,
            'category' => $category,
            'value' => is_bool($rawValue) ? ($rawValue ? 1 : 0) : (string)$rawValue,
            'display_value' => $displayValue,
            'kind' => $kind,
            'importance' => $importance,
        ];
    }

    private function buildInsightPayload(array $fields, ?array $best, array $unsupportedTypes, array $matchedEntries): array
    {
        $highlights = [];
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            if ((int)($field['importance'] ?? 0) < 6) {
                continue;
            }

            $highlights[] = [
                'label' => (string)($field['label'] ?? ''),
                'value' => (string)($field['display_value'] ?? ''),
            ];
        }

        $warnings = [];
        if (!empty($unsupportedTypes)) {
            $warnings[] = 'Alguns dados avancados deste jogo ainda usam formatos que nao estao totalmente cobertos.';
        }
        if (empty($fields) && !empty($matchedEntries)) {
            $warnings[] = 'O arquivo foi encontrado, mas a leitura detalhada ainda esta parcial.';
        }

        $summaryText = null;
        if (($best['percent'] ?? null) !== null) {
            $summaryText = 'Leitura avancada confirmou progresso deste save.';
        } elseif (!empty($highlights)) {
            $first = $highlights[0];
            $summaryText = trim((string)($first['label'] ?? '')) !== '' && trim((string)($first['value'] ?? '')) !== ''
                ? 'Leitura avancada encontrou ' . $first['label'] . ': ' . $first['value'] . '.'
                : 'Leitura avancada encontrou dados uteis neste save.';
        } elseif (!empty($unsupportedTypes)) {
            $summaryText = 'Existe configuracao do EdiZon para este jogo, mas parte do formato ainda nao esta suportada.';
        }

        return [
            'fields' => array_values(array_slice($fields, 0, 18)),
            'highlights' => array_values(array_slice($this->uniqueHighlights($highlights), 0, 6)),
            'warnings' => $warnings,
            'summary_text' => $summaryText,
        ];
    }

    private function uniqueHighlights(array $items): array
    {
        $seen = [];
        $out = [];

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $label = trim((string)($item['label'] ?? ''));
            $value = trim((string)($item['value'] ?? ''));
            if ($label === '' || $value === '') {
                continue;
            }

            $key = strtolower($label);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = ['label' => $label, 'value' => $value];
        }

        return $out;
    }

    private function scoreInsightImportance(string $label, string $category, string $kind): int
    {
        $text = strtolower(trim($label . ' ' . $category));
        if ($text === '') {
            return 0;
        }

        $score = 1;
        foreach (['progress', 'completion', 'story', 'chapter', 'stage', 'world', 'rank', 'rating', 'medal'] as $token) {
            if (str_contains($text, $token)) {
                $score += 5;
            }
        }
        foreach (['coin', 'gold', 'spirit', 'ticket', 'hammer', 'moon', 'star', 'banana', 'balloon', 'life'] as $token) {
            if (str_contains($text, $token)) {
                $score += 3;
            }
        }
        foreach (['inventory', 'main stats', 'online stats', 'general'] as $token) {
            if (str_contains($text, $token)) {
                $score += 2;
            }
        }
        if ($kind === 'bool' && !str_contains($text, 'unlock')) {
            $score -= 2;
        }

        return $score;
    }

    private function formatInsightValue(int|string|float|bool $rawValue, string $kind, array $widget): string
    {
        if ($kind === 'bool') {
            $onValue = $widget['onValue'] ?? 1;
            return ((string)$rawValue === (string)$onValue || $rawValue === true) ? 'Sim' : 'Nao';
        }

        if (is_int($rawValue) || (is_string($rawValue) && preg_match('/^-?\d+$/', $rawValue))) {
            return number_format((int)$rawValue, 0, ',', '.');
        }

        if (is_float($rawValue) || (is_string($rawValue) && is_numeric($rawValue))) {
            return number_format((float)$rawValue, 1, ',', '.');
        }

        return trim((string)$rawValue);
    }

    private function extractBigEndianBinValue(string $raw, array $item): ?int
    {
        $intArgs = is_array($item['intArgs'] ?? null) ? $item['intArgs'] : [];
        $strArgs = is_array($item['strArgs'] ?? null) ? $item['strArgs'] : [];
        if (count($intArgs) < 2 || count($strArgs) < 2) {
            return null;
        }

        $addressSize = max(1, (int)$intArgs[0]);
        $valueSize = max(1, (int)$intArgs[1]);
        $indirectHex = strtoupper(trim((string)$strArgs[0]));
        $addressHex = strtoupper(trim((string)$strArgs[1]));
        if (!preg_match('/^[0-9A-F]+$/', $indirectHex) || !preg_match('/^[0-9A-F]+$/', $addressHex)) {
            return null;
        }

        $indirectAddress = hexdec($indirectHex);
        $address = hexdec($addressHex);
        $offset = 0;

        if ($indirectAddress !== 0) {
            $indirect = $this->readUnsignedBigEndian($raw, $indirectAddress, $addressSize);
            if ($indirect === null) {
                return null;
            }
            $offset = $indirect;
        }

        return $this->readUnsignedBigEndian($raw, $offset + $address, $valueSize);
    }

    private function extractYoshiCraftedWorldValue(string $raw, array $item): ?int
    {
        $intArgs = is_array($item['intArgs'] ?? null) ? $item['intArgs'] : [];
        $strArgs = is_array($item['strArgs'] ?? null) ? $item['strArgs'] : [];
        if (count($intArgs) < 2 || count($strArgs) < 2) {
            return null;
        }

        $slot = ctype_xdigit((string)$strArgs[0]) ? hexdec((string)$strArgs[0]) : (int)$strArgs[0];
        $offset = ctype_xdigit((string)$strArgs[1]) ? hexdec((string)$strArgs[1]) : (int)$strArgs[1];
        $valueSize = max(1, (int)$intArgs[1]);

        $structStart = 0x0;
        $structSize = 0x208;
        $absoluteOffset = $structStart + $offset + ($slot * $structSize);

        return $this->readUnsignedLittleEndian($raw, $absoluteOffset, $valueSize);
    }

    private function extractSmashValue(string $raw, array $item): ?int
    {
        $intArgs = is_array($item['intArgs'] ?? null) ? $item['intArgs'] : [];
        $strArgs = is_array($item['strArgs'] ?? null) ? $item['strArgs'] : [];
        if (count($intArgs) < 2 || count($strArgs) < 2) {
            return null;
        }

        $startingAddressHex = strtoupper(trim((string)$strArgs[0]));
        $endingAddressHex = strtoupper(trim((string)$strArgs[1]));
        if (!preg_match('/^[0-9A-F]+$/', $startingAddressHex) || !preg_match('/^[0-9A-F]+$/', $endingAddressHex)) {
            return null;
        }

        $startingAddress = hexdec($startingAddressHex);
        $endingAddress = hexdec($endingAddressHex);
        $valueSize = max(1, (int)$intArgs[1]);

        if ($startingAddress === 0) {
            return $this->readUnsignedLittleEndian($raw, $endingAddress, $valueSize);
        }

        return match ($startingAddressHex) {
            '53FF60' => $this->extractSmashAndBlockValue($raw, $startingAddress, $endingAddress, 16, [0, 4, 8], 1),
            '426C77' => $this->extractSmashAndBlockValue($raw, $startingAddress, $endingAddress, 28, [0], 255),
            '426C76' => $this->extractSmashSequentialMaskedValue($raw, $startingAddress, $endingAddress, 28, $valueSize, 65293, 0),
            '555BB8' => $this->extractSmashAndBlockValue($raw, $startingAddress, $endingAddress, 1, [0], 255),
            '00D0' => $this->extractSmashAndBlockValue($raw, $startingAddress, $endingAddress, 1, [0], 255),
            '434750' => $this->extractSmashSequentialMaskedValue($raw, $startingAddress, $endingAddress, 52, $valueSize, 65294, 16),
            default => $this->readUnsignedLittleEndian($raw, $endingAddress, $valueSize),
        };
    }

    private function extractSmashAndBlockValue(string $raw, int $start, int $end, int $step, array $offsets, int $seed): ?int
    {
        if ($end <= $start) {
            return null;
        }

        $value = $seed;
        for ($i = 0; $i < ($end - $start); $i += $step) {
            foreach ($offsets as $offset) {
                $idx = $start + $i + $offset;
                if ($idx >= strlen($raw)) {
                    return null;
                }
                $value &= ord($raw[$idx]);
            }
        }

        return $value;
    }

    private function extractSmashSequentialMaskedValue(string $raw, int $start, int $end, int $step, int $valueSize, int $mask, int $extraOffset): ?int
    {
        if ($end <= $start) {
            return null;
        }

        $value = 0;
        for ($k = 0; $k < ($end - $start); $k += $step) {
            $read = $this->readUnsignedLittleEndian($raw, $start + $k + $extraOffset, $valueSize);
            if ($read === null) {
                return null;
            }
            $value |= $read;
            $value &= $mask;
        }

        return $value;
    }

    private function normalizeToPercent(int|string|float|bool $rawValue, array $item, string $name, string $category): ?int
    {
        $widget = is_array($item['widget'] ?? null) ? $item['widget'] : [];
        $type = strtolower((string)($widget['type'] ?? ''));

        if ($type === 'bool') {
            if (is_bool($rawValue)) {
                return $rawValue ? 100 : 0;
            }
            $onValue = $widget['onValue'] ?? 1;
            return ((string)$rawValue === (string)$onValue) ? 100 : 0;
        }

        if (!is_numeric($rawValue)) {
            return null;
        }

        $value = (float)$rawValue;
        $text = strtolower($name . ' ' . $category);

        if (str_contains($text, '%') || str_contains($text, 'percent')) {
            return $this->clampPercent((int)round($value));
        }

        $minValue = isset($widget['minValue']) && is_numeric($widget['minValue']) ? (float)$widget['minValue'] : null;
        $maxValue = isset($widget['maxValue']) && is_numeric($widget['maxValue']) ? (float)$widget['maxValue'] : null;

        if ($maxValue !== null && $minValue !== null && $maxValue > $minValue) {
            $normalized = (($value - $minValue) / ($maxValue - $minValue)) * 100.0;
            return $this->clampPercent((int)round($normalized));
        }

        if ($value >= 0 && $value <= 100) {
            return $this->clampPercent((int)round($value));
        }

        return null;
    }

    private function readUnsignedLittleEndian(string $buffer, int $offset, int $size): ?int
    {
        if ($offset < 0 || $size <= 0) {
            return null;
        }
        if (($offset + $size) > strlen($buffer)) {
            return null;
        }

        $value = 0;
        for ($i = 0; $i < $size; $i++) {
            $value |= (ord($buffer[$offset + $i]) << ($i * 8));
        }
        return $value;
    }

    private function readUnsignedBigEndian(string $buffer, int $offset, int $size): ?int
    {
        if ($offset < 0 || $size <= 0) {
            return null;
        }
        if (($offset + $size) > strlen($buffer)) {
            return null;
        }

        $value = 0;
        for ($i = 0; $i < $size; $i++) {
            $value = ($value << 8) | ord($buffer[$offset + $i]);
        }

        return $value;
    }

    private function safeRegexMatch(string $pattern, string $subject): bool
    {
        $delimited = '#^' . $pattern . '$#u';
        $ok = @preg_match($delimited, $subject);
        return $ok === 1;
    }

    private function matchesPattern(string $pattern, string $subject): bool
    {
        $pattern = trim($pattern);
        if ($pattern === '') {
            return $subject === '';
        }

        if ($this->safeRegexMatch($pattern, $subject)) {
            return true;
        }

        if (strcasecmp($pattern, $subject) === 0) {
            return true;
        }

        if (str_contains($pattern, '*') || str_contains($pattern, '?')) {
            return $this->matchWildcard($pattern, $subject);
        }

        return false;
    }

    private function matchWildcard(string $pattern, string $subject): bool
    {
        $quoted = preg_quote($pattern, '#');
        $regex = str_replace(['\\*', '\\?'], ['.*', '.'], $quoted);
        return @preg_match('#^' . $regex . '$#iu', $subject) === 1;
    }

    private function clampPercent(int $value): int
    {
        if ($value < 0) {
            return 0;
        }
        if ($value > 100) {
            return 100;
        }
        return $value;
    }
}
