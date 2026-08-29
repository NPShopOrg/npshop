<?php

namespace App\Services;

use Illuminate\Support\Str;

class CheatTextSanitizer
{
    /**
     * @return array{text:string,stats:array<string,int>}
     */
    public function sanitizeCheatText(string $content, bool $translateTitles = true): array
    {
        $stats = [
            'lines_total' => 0,
            'lines_removed' => 0,
            'sections_removed' => 0,
            'titles_sanitized' => 0,
        ];

        $normalized = $this->normalizeText($content);
        if ($normalized === '') {
            return ['text' => '', 'stats' => $stats];
        }

        $lines = preg_split('/\n/', $normalized) ?: [];
        $stats['lines_total'] = count($lines);

        $outputBlocks = [];
        $currentTitle = '';
        $currentLines = [];
        $currentHasCode = false;

        $flush = function () use (&$outputBlocks, &$currentTitle, &$currentLines, &$currentHasCode, &$stats): void {
            if (!$currentHasCode || $currentLines === []) {
                if ($currentLines !== []) {
                    $stats['sections_removed']++;
                }
                $currentTitle = '';
                $currentLines = [];
                $currentHasCode = false;
                return;
            }

            $safeTitle = trim($currentTitle) !== '' ? trim($currentTitle) : 'Cheat';
            $block = array_merge(['[' . $safeTitle . ']'], $currentLines);
            $outputBlocks[] = implode("\n", $block);

            $currentTitle = '';
            $currentLines = [];
            $currentHasCode = false;
        };

        foreach ($lines as $line) {
            $rawLine = rtrim((string) $line);
            $trimmed = trim($rawLine);

            if ($trimmed === '') {
                continue;
            }

            if (preg_match('/^\[(.+)\]\s*$/', $trimmed, $matches) === 1) {
                $flush();
                $sanitizedTitle = $this->sanitizeSectionTitle((string) $matches[1], $translateTitles);
                if ($sanitizedTitle === '') {
                    $stats['titles_sanitized']++;
                    $stats['lines_removed']++;
                    continue;
                }

                if ($sanitizedTitle !== trim((string) $matches[1])) {
                    $stats['titles_sanitized']++;
                }

                $currentTitle = $sanitizedTitle;
                continue;
            }

            if (preg_match('/^\{(.+)\}\s*$/', $trimmed, $matches) === 1) {
                $tag = trim((string) $matches[1]);
                if ($tag === '' || $this->isSpamText($tag)) {
                    $stats['lines_removed']++;
                    continue;
                }

                $currentLines[] = '{' . $tag . '}';
                continue;
            }

            if ($this->isCodeLine($trimmed)) {
                $currentLines[] = $this->normalizeCodeLine($trimmed);
                $currentHasCode = true;
                continue;
            }

            if ($this->isCommentLikeLine($trimmed) || $this->isSpamText($trimmed)) {
                $stats['lines_removed']++;
                continue;
            }

            // Unknown non-code line => drop as noise to keep payload deterministic.
            $stats['lines_removed']++;
        }

        $flush();

        $text = trim(implode("\n\n", $outputBlocks));
        if ($text !== '') {
            $text .= "\n";
        }

        return ['text' => $text, 'stats' => $stats];
    }

    public function sanitizeSectionTitle(string $title, bool $translateTitles = true): string
    {
        $work = $this->normalizeText($title);
        if ($work === '') {
            return '';
        }

        $work = preg_replace('/\bTID\s*:\s*[A-F0-9]{16}\b/i', ' ', $work) ?? $work;
        $work = preg_replace('/\bBID\s*:\s*[A-F0-9]{16}\b/i', ' ', $work) ?? $work;
        $work = preg_replace('/\b(?:v|ver|version)\s*\.?\s*[0-9][0-9A-Za-z\.\-\_]*/i', ' ', $work) ?? $work;
        $work = preg_replace('/\b(?:made\s*by|created\s*by|code\s*by|credits?\s*:?|by)\b.*$/i', ' ', $work) ?? $work;
        $work = preg_replace('/[@#*]+/', ' ', $work) ?? $work;
        $work = str_replace(['|', ';', ':'], ' ', $work);
        $work = Str::ascii($work);
        $work = preg_replace('/[^A-Za-z0-9\+\-\(\)\[\]\/ ]+/', ' ', $work) ?? $work;
        $work = preg_replace('/\s+/', ' ', $work) ?? $work;
        $work = trim($work);

        if ($work === '' || $this->isSpamText($work)) {
            return '';
        }

        if ($translateTitles) {
            $work = $this->translateTitleTerms($work);
        }

        $work = preg_replace('/\s+/', ' ', $work) ?? $work;
        return trim($work);
    }

    public function sanitizeTitleFileLabel(string $label): string
    {
        $work = $this->sanitizeSectionTitle($label, false);
        $work = str_replace(['\\', '/', ':', '*', '?', '"', '<', '>', '|'], ' ', $work);
        $work = preg_replace('/\s+/', ' ', $work) ?? $work;
        $work = trim($work);

        return $work !== '' ? Str::limit($work, 100, '') : '';
    }

    public function sanitizeDescription(?string $description): ?string
    {
        $value = trim($this->normalizeText((string) $description));
        if ($value === '' || $this->isSpamText($value)) {
            return null;
        }

        return Str::limit($value, 2000, '');
    }

    private function normalizeText(string $text): string
    {
        $work = str_replace("\r\n", "\n", str_replace("\r", "\n", $text));
        $work = preg_replace('/^\xEF\xBB\xBF/', '', $work) ?? $work;
        $work = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $work) ?? $work;
        return trim($work);
    }

    private function isCodeLine(string $line): bool
    {
        return preg_match('/^[0-9A-Fa-f]{8}(?:\s+[0-9A-Fa-f]{8}){0,2}$/', trim($line)) === 1;
    }

    private function normalizeCodeLine(string $line): string
    {
        $tokens = preg_split('/\s+/', trim($line)) ?: [];
        $tokens = array_values(array_filter($tokens, fn ($token) => $token !== ''));
        return strtoupper(implode(' ', $tokens));
    }

    private function isCommentLikeLine(string $line): bool
    {
        return preg_match('/^(?:#|;|\/\/|--)/', $line) === 1;
    }

    private function isSpamText(string $text): bool
    {
        $work = strtolower(Str::ascii($text));
        if ($work === '') {
            return false;
        }

        $patterns = [
            'discord',
            'telegram',
            't.me',
            'youtube',
            'patreon',
            'paypal',
            'ko-fi',
            'ko fi',
            'gbatemp',
            'cheatslips',
            'made by',
            'created by',
            'code by',
            'sxcce',
            'http://',
            'https://',
            'www.',
        ];

        foreach ($patterns as $pattern) {
            if (str_contains($work, $pattern)) {
                return true;
            }
        }

        return false;
    }

    private function translateTitleTerms(string $title): string
    {
        $replacements = [
            '/\binfinite\b/i' => 'Infinito',
            '/\binf\.?\b/i' => 'Infinito',
            '/\blives?\b/i' => 'Vidas',
            '/\bcoins?\b/i' => 'Moedas',
            '/\bmoney\b/i' => 'Dinheiro',
            '/\bcash\b/i' => 'Dinheiro',
            '/\btime\b/i' => 'Tempo',
            '/\bunlock\b/i' => 'Desbloquear',
            '/\ball\b/i' => 'Todos',
            '/\bmax(?:imum)?\b/i' => 'Maximo',
            '/\bhealth\b/i' => 'Vida',
            '/\blife\b/i' => 'Vida',
            '/\bdamage\b/i' => 'Dano',
            '/\bexp\b/i' => 'EXP',
        ];

        $work = $title;
        foreach ($replacements as $pattern => $replacement) {
            $work = preg_replace($pattern, $replacement, $work) ?? $work;
        }

        return $work;
    }
}

