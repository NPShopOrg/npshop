<?php

namespace App\Services;

class SaveInsightExtractorService
{
    public function enrichStats(array $stats, array $context = []): array
    {
        $npshop = isset($stats['npshop']) && is_array($stats['npshop']) ? $stats['npshop'] : [];
        $npshop['insights'] = $this->buildInsights($stats, $context);
        $stats['npshop'] = $npshop;

        return $stats;
    }

    public function buildInsights(array $stats, array $context = []): array
    {
        $titleId = strtoupper((string)($context['title_id'] ?? ''));
        $progress = is_numeric($context['progress_percent'] ?? null) ? (int)round((float)$context['progress_percent']) : null;
        $format = strtolower(trim((string)($context['parsed_format'] ?? 'unknown')));
        $profiles = is_array($context['parsed_profiles'] ?? null) ? $context['parsed_profiles'] : [];
        $tools = is_array($context['parsed_tools'] ?? null) ? $context['parsed_tools'] : [];

        $edizon = isset($stats['edizon']) && is_array($stats['edizon']) ? $stats['edizon'] : [];
        $fields = is_array($edizon['fields'] ?? null) ? array_values($edizon['fields']) : [];
        $genericHighlights = is_array($edizon['highlights'] ?? null) ? array_values($edizon['highlights']) : [];
        $genericWarnings = is_array($edizon['warnings'] ?? null) ? array_values($edizon['warnings']) : [];

        $insights = [
            'version' => 1,
            'summary_text' => $this->buildGenericSummary($progress, $edizon, $fields),
            'highlights' => $this->prependProgressHighlight($progress, $genericHighlights),
            'stats' => $this->buildGenericStats($progress, $format, $profiles, $tools, $edizon),
            'warnings' => $genericWarnings,
            'parser' => [
                'format' => $format !== '' ? $format : 'unknown',
                'edizon_match' => !empty($edizon['match']),
                'confidence' => (string)($edizon['confidence'] ?? 'low'),
            ],
        ];

        $adapter = $this->buildTitleAdapterInsights($titleId, $progress, $fields, $edizon);
        if (!empty($adapter)) {
            if (!empty($adapter['summary_text'])) {
                $insights['summary_text'] = (string)$adapter['summary_text'];
            }
            if (!empty($adapter['highlights']) && is_array($adapter['highlights'])) {
                $insights['highlights'] = $this->mergeLabeledItems($adapter['highlights'], $insights['highlights']);
            }
            if (!empty($adapter['stats']) && is_array($adapter['stats'])) {
                $insights['stats'] = $this->mergeLabeledItems($adapter['stats'], $insights['stats']);
            }
            if (!empty($adapter['warnings']) && is_array($adapter['warnings'])) {
                $insights['warnings'] = array_values(array_unique(array_merge($insights['warnings'], $adapter['warnings'])));
            }
        }

        $insights['highlights'] = array_values(array_slice($insights['highlights'], 0, 6));
        $insights['stats'] = array_values(array_slice($insights['stats'], 0, 8));
        $insights['warnings'] = array_values(array_slice(array_unique($insights['warnings']), 0, 4));

        return $insights;
    }

    private function buildGenericSummary(?int $progress, array $edizon, array $fields): string
    {
        if ($progress !== null) {
            return $progress >= 90
                ? 'Save muito avancado, perto de completar o jogo.'
                : ($progress >= 60
                    ? "Save com progresso forte, em torno de {$progress}%."
                    : ($progress >= 25
                        ? "Save em andamento, com cerca de {$progress}% de progresso."
                        : "Save em fase inicial, com cerca de {$progress}% de progresso."));
        }

        if (!empty($edizon['summary_text'])) {
            return (string)$edizon['summary_text'];
        }

        if (!empty($fields)) {
            return 'Leitura avancada encontrou dados uteis deste save.';
        }

        if (!empty($edizon['unsupported_filetypes'])) {
            $types = implode(', ', array_map('strtoupper', array_slice((array)$edizon['unsupported_filetypes'], 0, 3)));
            return "Existe configuracao avancada para este jogo, mas o formato {$types} ainda nao esta totalmente interpretado.";
        }

        return 'Ainda nao foi possivel ler dados detalhados deste save automaticamente.';
    }

    private function buildGenericStats(?int $progress, string $format, array $profiles, array $tools, array $edizon): array
    {
        $stats = [];

        if ($progress !== null) {
            $stats[] = ['label' => 'Progresso', 'value' => "{$progress}%"];
        }

        if ($format !== '' && $format !== 'unknown') {
            $stats[] = ['label' => 'Formato', 'value' => strtoupper($format)];
        }

        if (!empty($profiles)) {
            $stats[] = ['label' => 'Perfis detectados', 'value' => (string)count($profiles)];
        }

        if (!empty($tools)) {
            $stats[] = ['label' => 'Origem do backup', 'value' => strtoupper((string)$tools[0])];
        }

        if (!empty($edizon['matched_entries_count'])) {
            $stats[] = ['label' => 'Arquivos lidos', 'value' => (string)$edizon['matched_entries_count']];
        }

        return $stats;
    }

    private function prependProgressHighlight(?int $progress, array $highlights): array
    {
        if ($progress === null) {
            return $highlights;
        }

        array_unshift($highlights, [
            'label' => 'Progresso',
            'value' => "{$progress}%",
        ]);

        return $this->mergeLabeledItems($highlights, []);
    }

    private function buildTitleAdapterInsights(string $titleId, ?int $progress, array $fields, array $edizon): array
    {
        return match ($titleId) {
            '0100152000022000' => $this->buildMarioKart8Insights($progress, $fields, $edizon),
            '0100C1F0051B6000' => $this->buildDonkeyKongInsights($fields),
            '01006000040C2000' => $this->buildYoshiInsights($fields),
            '01006A800016E000' => $this->buildSmashInsights($fields),
            default => [],
        };
    }

    private function buildMarioKart8Insights(?int $progress, array $fields, array $edizon): array
    {
        $coins = $this->findFieldValue($fields, 'Coins');
        $raceRating = $this->findFieldValue($fields, 'Race Rating');
        $battleRating = $this->findFieldValue($fields, 'Battle Rating');
        $drifts = $this->findFieldValue($fields, 'Drifts');
        $miniTurbos = $this->findFieldValue($fields, 'Mini-Turbos');
        $derived = is_array($edizon['derived'] ?? null) ? $edizon['derived'] : [];
        $modes = is_array($derived['modes'] ?? null) ? $derived['modes'] : [];

        $medals = 0;
        foreach ($modes as $mode) {
            if (!is_array($mode)) {
                continue;
            }
            $medals += (int)($mode['gold'] ?? 0);
            $medals += (int)($mode['silver'] ?? 0);
            $medals += (int)($mode['bronze'] ?? 0);
        }

        $summary = $progress !== null
            ? ($progress >= 85
                ? 'Seu save do Mario Kart 8 Deluxe parece bem avancado, com boa parte do conteudo online liberado.'
                : 'Seu save do Mario Kart 8 Deluxe ja tem sinais claros de progresso e historico de corrida.')
            : 'Leitura avancada do Mario Kart 8 Deluxe ativa.';

        $highlights = [];
        if ($coins !== null) {
            $highlights[] = ['label' => 'Moedas', 'value' => $coins];
        }
        if ($raceRating !== null) {
            $highlights[] = ['label' => 'Rating de corrida', 'value' => $raceRating];
        }
        if ($battleRating !== null) {
            $highlights[] = ['label' => 'Rating de batalha', 'value' => $battleRating];
        }
        if ($medals > 0) {
            $highlights[] = ['label' => 'Medalhas registradas', 'value' => (string)$medals];
        }

        $stats = [];
        if ($drifts !== null) {
            $stats[] = ['label' => 'Drifts', 'value' => $drifts];
        }
        if ($miniTurbos !== null) {
            $stats[] = ['label' => 'Mini-turbos', 'value' => $miniTurbos];
        }

        return [
            'summary_text' => $summary,
            'highlights' => $highlights,
            'stats' => $stats,
        ];
    }

    private function buildDonkeyKongInsights(array $fields): array
    {
        $bananaCoins = $this->findFieldValue($fields, 'Banana Coins');
        $redBalloon = $this->findFieldValue($fields, 'Red Balloon');
        $blueBalloon = $this->findFieldValue($fields, 'Blue Balloon');
        $greenBalloon = $this->findFieldValue($fields, 'Green Balloon');
        $squawks = $this->findFieldValue($fields, 'Squawks');

        $highlights = [];
        if ($bananaCoins !== null) {
            $highlights[] = ['label' => 'Banana Coins', 'value' => $bananaCoins];
        }
        if ($redBalloon !== null) {
            $highlights[] = ['label' => 'Baloes vermelhos', 'value' => $redBalloon];
        }
        if ($squawks !== null) {
            $highlights[] = ['label' => 'Squawks', 'value' => $squawks];
        }

        $stats = [];
        if ($blueBalloon !== null) {
            $stats[] = ['label' => 'Baloes azuis', 'value' => $blueBalloon];
        }
        if ($greenBalloon !== null) {
            $stats[] = ['label' => 'Baloes verdes', 'value' => $greenBalloon];
        }

        if (empty($highlights) && empty($stats)) {
            return [];
        }

        return [
            'summary_text' => 'Leitura do Donkey Kong Country: Tropical Freeze com inventario principal disponivel.',
            'highlights' => $highlights,
            'stats' => $stats,
        ];
    }

    private function buildYoshiInsights(array $fields): array
    {
        $coins = $this->findFieldValue($fields, 'Coins');
        if ($coins === null) {
            return [];
        }

        return [
            'summary_text' => 'Leitura do Yoshi\'s Crafted World ativa com moedas do slot atual.',
            'highlights' => [
                ['label' => 'Moedas', 'value' => $coins],
            ],
        ];
    }

    private function buildSmashInsights(array $fields): array
    {
        $gold = $this->findFieldValue($fields, 'Gold');
        $sp = $this->findFieldValue($fields, 'Spirit Points (SP)');
        $skillPoints = $this->findFieldValue($fields, 'Skill Points');
        $tickets = $this->findFieldValue($fields, 'Tickets');
        $hammers = $this->findFieldValue($fields, 'Hammers');

        $highlights = [];
        if ($gold !== null) {
            $highlights[] = ['label' => 'Gold', 'value' => $gold];
        }
        if ($sp !== null) {
            $highlights[] = ['label' => 'Spirit Points', 'value' => $sp];
        }
        if ($skillPoints !== null) {
            $highlights[] = ['label' => 'Skill Points', 'value' => $skillPoints];
        }

        $stats = [];
        if ($tickets !== null) {
            $stats[] = ['label' => 'Tickets', 'value' => $tickets];
        }
        if ($hammers !== null) {
            $stats[] = ['label' => 'Hammers', 'value' => $hammers];
        }

        if (empty($highlights) && empty($stats)) {
            return [];
        }

        return [
            'summary_text' => 'Leitura do Super Smash Bros. Ultimate ativa com recursos principais do save.',
            'highlights' => $highlights,
            'stats' => $stats,
        ];
    }

    private function findFieldValue(array $fields, string $name): ?string
    {
        foreach ($fields as $field) {
            if (!is_array($field)) {
                continue;
            }
            if (strcasecmp((string)($field['label'] ?? ''), $name) !== 0) {
                continue;
            }

            $value = $field['display_value'] ?? $field['value'] ?? null;
            if ($value === null || $value === '') {
                return null;
            }

            return (string)$value;
        }

        return null;
    }

    private function mergeLabeledItems(array $primary, array $secondary): array
    {
        $seen = [];
        $out = [];

        foreach (array_merge($primary, $secondary) as $item) {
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
            $out[] = [
                'label' => $label,
                'value' => $value,
            ];
        }

        return $out;
    }
}
