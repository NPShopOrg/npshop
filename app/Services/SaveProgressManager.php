<?php

namespace App\Services;

use ZipArchive;

class SaveProgressManager
{
    public function __construct(
        private EdiZonConfigParserService $ediZonConfigParser,
        private SaveInsightExtractorService $saveInsightExtractor
    ) {
    }

    public function analyzeZip(string $bytes, string $originalName = 'save.zip', array $hints = []): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'svpm_') . '.zip';
        file_put_contents($tmp, $bytes);

        $zip = new ZipArchive();
        if ($zip->open($tmp) !== true) {
            @unlink($tmp);
            return [
                'ok' => false,
                'error' => 'invalid_zip',
                'progress_percent' => null,
                'parsed_format' => null,
                'parsed_tools' => [],
                'parsed_profiles' => [],
                'parsed_stats' => [],
            ];
        }

        $files = [];
        $tools = [
            'jksv' => false,
            'checkpoint' => false,
            'edizon' => false,
            'raw' => false,
            'npshop_switch' => false,
        ];
        $profiles = [];
        $totalUncompressed = 0;
        $progressCandidates = [];
        $saveDatCount = 0;
        $edizon = null;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i) ?? '';
            if ($name === '' || str_ends_with($name, '/')) {
                continue;
            }

            $n = str_replace('\\', '/', $name);
            $files[] = $n;

            $stat = $zip->statIndex($i);
            $size = (int)($stat['size'] ?? 0);
            if ($size > 0) {
                $totalUncompressed += $size;
            }

            if (stripos($n, 'JKSV/') === 0) {
                $tools['jksv'] = true;
                if (preg_match('#^JKSV/[^/\[]+\s*\[[A-Fa-f0-9]{16}\]/([^/]+)/#', $n, $m)) {
                    $profiles[$m[1]] = true;
                }
            }

            if (stripos($n, 'Checkpoint/') !== false) {
                $tools['checkpoint'] = true;
                if (preg_match('#Checkpoint/saves/[A-Fa-f0-9]{16}/([^/]+)/#', $n, $m)) {
                    $profiles[$m[1]] = true;
                }
            }

            if (stripos($n, 'EdiZon/') === 0) {
                $tools['edizon'] = true;
                if (preg_match('#^EdiZon/[A-Fa-f0-9]{16}/([^/]+)/#', $n, $m)) {
                    $profiles[$m[1]] = true;
                }
            }

            if (strcasecmp(basename($n), '.save_meta') === 0) {
                $tools['npshop_switch'] = true;
            }
            $baseName = basename($n);
            if (strcasecmp($baseName, 'save.dat') === 0 || strcasecmp($baseName, 'userdata.dat') === 0) {
                $tools['raw'] = true;
                $saveDatCount++;
            }

            // Tenta extrair progresso de metadados leves
            if (preg_match('/(progress|saveinfo|stats?|profile).*\.(json|txt|ini)$/i', basename($n))) {
                $raw = $zip->getFromIndex($i);
                if (is_string($raw) && strlen($raw) <= 1024 * 1024) {
                    $p = $this->extractProgressPercent($raw);
                    if ($p !== null) {
                        $progressCandidates[] = [
                            'percent' => $p,
                            'source' => $n,
                        ];
                    }
                }
            }
        }

        $edizon = $this->ediZonConfigParser->analyzeZip($zip, $hints);
        if (($edizon['progress_percent'] ?? null) !== null) {
            $progressCandidates[] = [
                'percent' => (int)$edizon['progress_percent'],
                'source' => 'edizon_config',
            ];
            $tools['edizon'] = true;
        }

        $zip->close();
        @unlink($tmp);

        $hintsProfiles = $hints['profiles'] ?? [];
        if (is_array($hintsProfiles)) {
            foreach ($hintsProfiles as $profile) {
                $profile = trim((string)$profile);
                if ($profile !== '') {
                    $profiles[$profile] = true;
                }
            }
        }

        $parsedProfiles = array_values(array_keys($profiles));
        $detectedFormat = $this->detectPrimaryFormat($tools);
        $bestProgress = $this->pickBestProgress($progressCandidates);

        $stats = [
            'entry_count' => count($files),
            'uncompressed_size' => $totalUncompressed,
            'save_dat_count' => $saveDatCount,
            'title_id_hint' => $hints['title_id'] ?? null,
            'account_uid_hint' => $hints['account_uid'] ?? null,
            'progress_source' => $bestProgress['source'] ?? null,
            'progress_candidates' => count($progressCandidates),
            'original_name' => $originalName,
            'edizon' => $edizon['stats'] ?? null,
        ];

        $stats = $this->saveInsightExtractor->enrichStats($stats, [
            'title_id' => $hints['title_id'] ?? null,
            'progress_percent' => $bestProgress['percent'] ?? null,
            'parsed_format' => $detectedFormat,
            'parsed_tools' => array_keys(array_filter($tools)),
            'parsed_profiles' => $parsedProfiles,
        ]);

        return [
            'ok' => true,
            'progress_percent' => $bestProgress['percent'] ?? null,
            'parsed_format' => $detectedFormat,
            'parsed_tools' => array_keys(array_filter($tools)),
            'parsed_profiles' => $parsedProfiles,
            'parsed_stats' => $stats,
        ];
    }

    private function detectPrimaryFormat(array $tools): ?string
    {
        foreach (['npshop_switch', 'edizon', 'jksv', 'checkpoint', 'raw'] as $name) {
            if (!empty($tools[$name])) {
                return $name;
            }
        }
        return null;
    }

    private function pickBestProgress(array $candidates): ?array
    {
        if (empty($candidates)) {
            return null;
        }

        usort($candidates, fn($a, $b) => ($b['percent'] <=> $a['percent']));
        return $candidates[0] ?? null;
    }

    private function extractProgressPercent(string $raw): ?int
    {
        $rawTrim = trim($raw);
        if ($rawTrim === '') {
            return null;
        }

        $json = json_decode($rawTrim, true);
        if (is_array($json)) {
            $found = $this->findProgressInArray($json);
            if ($found !== null) {
                return $found;
            }
        }

        if (preg_match('/(\d{1,3})(?:\s*%|\s*percent)/i', $rawTrim, $m)) {
            return $this->clampPercent((int)$m[1]);
        }

        return null;
    }

    private function findProgressInArray(array $data): ?int
    {
        $keys = [
            'progress',
            'progress_percent',
            'completion',
            'completion_percent',
            'story_progress',
            'percent',
            'save_progress',
        ];

        foreach ($keys as $key) {
            if (!array_key_exists($key, $data)) {
                continue;
            }
            $value = $data[$key];
            if (is_numeric($value)) {
                $num = (float)$value;
                if ($num <= 1.0) {
                    $num *= 100;
                }
                return $this->clampPercent((int)round($num));
            }
            if (is_string($value) && preg_match('/(\d{1,3})/', $value, $m)) {
                return $this->clampPercent((int)$m[1]);
            }
        }

        foreach ($data as $value) {
            if (is_array($value)) {
                $child = $this->findProgressInArray($value);
                if ($child !== null) {
                    return $child;
                }
            }
        }

        return null;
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
