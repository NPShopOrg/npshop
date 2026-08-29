<?php

namespace App\Console\Commands;

use App\Models\NswpediaGameMetadata;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SyncNswpediaMetadataCommand extends Command
{
    protected $signature = 'games:sync-nswpedia-metadata
        {--titleid= : Sync only one Title ID}
        {--chunk=100 : Batch size}
        {--limit=0 : Max distinct titles to process}
        {--sleep-ms=200 : Delay between requests to avoid hammering}
        {--force : Re-sync even if metadata already exists}';

    protected $description = 'Collect and store NSWpedia metadata for games in a separate table.';

    public function handle(): int
    {
        $titleFilter = $this->normalizeTitleId($this->option('titleid'));
        $chunk = max(10, (int) $this->option('chunk'));
        $limit = max(0, (int) $this->option('limit'));
        $sleepMs = max(0, (int) $this->option('sleep-ms'));
        $force = (bool) $this->option('force');

        $query = DB::table('games')
            ->selectRaw('MIN(id) as game_id')
            ->selectRaw('UPPER(TRIM(titleid)) as titleid')
            ->selectRaw('MAX(NULLIF(TRIM(title), "")) as title')
            ->whereNotNull('titleid')
            ->whereRaw("TRIM(titleid) <> ''")
            ->groupByRaw('UPPER(TRIM(titleid))')
            ->orderByRaw('UPPER(TRIM(titleid))');

        if ($titleFilter !== null) {
            $query->havingRaw('UPPER(TRIM(titleid)) = ?', [$titleFilter]);
        }

        if ($limit > 0) {
            $query->limit($limit);
        }

        $rows = $query->get();
        if ($rows->isEmpty()) {
            $this->info('Nenhum jogo para sincronizar.');
            return self::SUCCESS;
        }

        $this->info('Total de Title IDs para varrer: ' . $rows->count());
        $bar = $this->output->createProgressBar($rows->count());
        $bar->start();

        $processed = 0;
        $updated = 0;
        $skipped = 0;
        $failed = 0;

        $rows->chunk($chunk)->each(function ($batch) use (
            $force,
            $sleepMs,
            &$processed,
            &$updated,
            &$skipped,
            &$failed,
            $bar
        ) {
            foreach ($batch as $gameRow) {
                $processed++;
                $titleId = $this->normalizeTitleId($gameRow->titleid);
                if ($titleId === null) {
                    $failed++;
                    $bar->advance();
                    continue;
                }

                if (!$force) {
                    $alreadySynced = NswpediaGameMetadata::query()
                        ->where('titleid', $titleId)
                        ->whereNotNull('last_synced_at')
                        ->exists();

                    if ($alreadySynced) {
                        $skipped++;
                        $bar->advance();
                        continue;
                    }
                }

                $title = trim((string) ($gameRow->title ?? ''));
                $best = $this->findBestCandidate($titleId, $title);
                if ($best === null) {
                    NswpediaGameMetadata::query()->updateOrCreate(
                        ['titleid' => $titleId],
                        [
                            'game_id' => (int) $gameRow->game_id,
                            'source_search_query' => $titleId,
                            'raw_json' => [
                                'status' => 'no_match',
                                'title' => $title !== '' ? $title : null,
                            ],
                            'last_synced_at' => now(),
                        ]
                    );
                    $failed++;
                    $bar->advance();
                    if ($sleepMs > 0) {
                        usleep($sleepMs * 1000);
                    }
                    continue;
                }

                $payload = $best['data'];
                $payload['titleid'] = $titleId;
                $payload['game_id'] = (int) $gameRow->game_id;
                $payload['last_synced_at'] = now();

                NswpediaGameMetadata::query()->updateOrCreate(
                    ['titleid' => $titleId],
                    $payload
                );

                $updated++;
                $bar->advance();

                if ($sleepMs > 0) {
                    usleep($sleepMs * 1000);
                }
            }
        });

        $bar->finish();
        $this->newLine(2);
        $this->info("Processados: {$processed}");
        $this->info("Atualizados: {$updated}");
        $this->info("Pulados: {$skipped}");
        $this->info("Sem match/falha: {$failed}");

        return self::SUCCESS;
    }

    protected function findBestCandidate(string $titleId, string $title): ?array
    {
        $queries = array_values(array_unique(array_filter([
            $titleId,
            $this->cleanSearchTitle($title),
        ])));

        $best = null;

        foreach ($queries as $searchQuery) {
            $resultLinks = $this->searchLinks($searchQuery);
            if (empty($resultLinks)) {
                continue;
            }

            foreach (array_slice($resultLinks, 0, 5) as $url) {
                $data = $this->parseDetailPage($url);
                if ($data === null) {
                    continue;
                }

                $score = $this->calculateMatchScore($titleId, $title, $data);
                $candidate = [
                    'score' => $score,
                    'data' => array_merge($data, [
                        'source_search_query' => $searchQuery,
                        'match_score' => $score,
                    ]),
                ];

                if ($best === null || $candidate['score'] > $best['score']) {
                    $best = $candidate;
                }

                if ($score >= 100) {
                    return $candidate;
                }
            }
        }

        if ($best === null || $best['score'] < 50) {
            return null;
        }

        return $best;
    }

    protected function searchLinks(string $query): array
    {
        $response = Http::timeout(20)
            ->retry(2, 300, throw: false)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; NPSHOP-Bot/1.0; +https://npshop.com)',
            ])
            ->get('https://nswpedia.com/', ['s' => $query]);

        if (!$response->ok()) {
            return [];
        }

        $dom = $this->parseHtml($response->body());
        if ($dom === null) {
            return [];
        }

        $xpath = new DOMXPath($dom);
        $links = [];

        foreach ($xpath->query("//a[contains(@class,'link-title') and @href]") as $node) {
            $href = trim((string) $node->attributes?->getNamedItem('href')?->nodeValue);
            if ($this->isGamePostUrl($href)) {
                $links[] = $href;
            }
        }

        foreach ($xpath->query("//a[contains(@href,'/nintendo-switch-roms/') and @href]") as $node) {
            $href = trim((string) $node->attributes?->getNamedItem('href')?->nodeValue);
            if ($this->isGamePostUrl($href)) {
                $links[] = $href;
            }
        }

        return array_values(array_unique($links));
    }

    protected function parseDetailPage(string $url): ?array
    {
        $response = Http::timeout(20)
            ->retry(2, 300, throw: false)
            ->withHeaders([
                'User-Agent' => 'Mozilla/5.0 (compatible; NPSHOP-Bot/1.0; +https://npshop.com)',
            ])
            ->get($url);

        if (!$response->ok()) {
            return null;
        }

        $html = $response->body();
        $dom = $this->parseHtml($html);
        if ($dom === null) {
            return null;
        }

        $xpath = new DOMXPath($dom);

        $infoFields = $this->extractInfoFields($xpath);
        $description = $this->extractPanelTextByHeading($xpath, 'Game description');
        $installation = $this->extractPanelTextByHeading($xpath, 'Installation Instruction');
        $modNotes = $this->extractKeywordNotes($xpath, ['mod', 'patch', 'fps', 'texture', 'cheat']);
        $cheatUsage = $this->extractCheatUsageSection($xpath);
        $usefulLinks = $this->extractUsefulLinks($xpath);

        $titleId = $this->normalizeTitleId((string) ($infoFields['title id'] ?? ''));
        $sourceTitle = $this->firstNodeText($xpath, '//h1');

        $sourcePublishedAt = $this->metaContent($xpath, 'article:published_time');
        $sourceUpdatedAt = $this->metaContent($xpath, 'article:modified_time');
        $sourcePostId = $this->bodyDataPid($xpath);
        $screenshots = $this->extractScreenshots($xpath);

        $path = parse_url($url, PHP_URL_PATH);
        $slug = is_string($path) ? trim((string) basename($path)) : null;

        return [
            'source_url' => $url,
            'source_slug' => $slug !== '' ? $slug : null,
            'source_post_id' => $sourcePostId,
            'source_title' => $sourceTitle,
            'source_published_at' => $sourcePublishedAt,
            'source_updated_at' => $sourceUpdatedAt,
            'version' => $this->toNullable($infoFields['version'] ?? null),
            'required_firmware' => $this->toNullable($infoFields['required firmware'] ?? null),
            'language' => $this->toNullable($infoFields['language'] ?? null),
            'file_size' => $this->toNullable($infoFields['file size'] ?? null),
            'description' => $description,
            'installation_instruction' => $installation,
            'mod_notes' => $modNotes,
            'cheats_usage' => $cheatUsage,
            'useful_links_json' => $usefulLinks,
            'extra_fields' => $infoFields,
            'screenshots_json' => $screenshots,
            'raw_json' => [
                'matched_titleid' => $titleId,
                'meta_description' => $this->metaNameContent($xpath, 'description'),
                'og_description' => $this->metaContent($xpath, 'og:description'),
            ],
        ];
    }

    protected function parseHtml(string $html): ?DOMDocument
    {
        if (trim($html) === '') {
            return null;
        }

        libxml_use_internal_errors(true);
        $dom = new DOMDocument();
        $ok = $dom->loadHTML($html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();

        return $ok ? $dom : null;
    }

    protected function extractInfoFields(DOMXPath $xpath): array
    {
        $fields = [];

        foreach ($xpath->query("//div[contains(@class,'info-block')]") as $block) {
            $label = $this->firstNodeText($xpath, ".//span[contains(@class,'gray')]", $block);
            if ($label === null) {
                continue;
            }

            $value = $this->firstNodeText($xpath, ".//span[not(contains(@class,'gray'))]", $block);
            if ($value === null) {
                continue;
            }

            $key = strtolower(trim($label));
            if ($key === '') {
                continue;
            }

            $fields[$key] = $value;
        }

        return $fields;
    }

    protected function extractScreenshots(DOMXPath $xpath): array
    {
        $items = [];

        foreach ($xpath->query("//*[@id='lightgallery']//a[@href]") as $a) {
            $href = trim((string) $a->attributes?->getNamedItem('href')?->nodeValue);
            if ($href === '') {
                continue;
            }
            $items[] = $href;
        }

        return array_values(array_unique($items));
    }

    protected function extractPanelTextByHeading(DOMXPath $xpath, string $heading): ?string
    {
        $needle = strtolower($heading);
        $panels = $xpath->query("//div[contains(@class,'panel')][.//h3]");

        foreach ($panels as $panel) {
            $title = strtolower((string) $this->firstNodeText($xpath, ".//h3", $panel));
            if ($title === '' || !str_contains($title, $needle)) {
                continue;
            }

            $body = $xpath->query(".//div[contains(@class,'panel-body')]", $panel)->item(0);
            if (!$body instanceof DOMElement) {
                continue;
            }

            return $this->nodeTextWithBreaks($body);
        }

        return null;
    }

    protected function extractKeywordNotes(DOMXPath $xpath, array $keywords): ?string
    {
        $nodes = $xpath->query("//div[contains(@class,'panel-body')]//*[self::h2 or self::h3 or self::p or self::li]");
        $lines = [];

        foreach ($nodes as $node) {
            $text = trim((string) preg_replace('/\s+/', ' ', $node->textContent));
            if ($text === '') {
                continue;
            }

            $lower = strtolower($text);
            foreach ($keywords as $keyword) {
                if (str_contains($lower, strtolower($keyword))) {
                    $lines[] = $text;
                    break;
                }
            }
        }

        $lines = array_values(array_unique($lines));
        if (empty($lines)) {
            return null;
        }

        return implode("\n", array_slice($lines, 0, 20));
    }

    protected function extractCheatUsageSection(DOMXPath $xpath): ?string
    {
        $target = null;
        foreach ($xpath->query('//h2|//h3') as $heading) {
            $text = strtolower(trim((string) $heading->textContent));
            if ($text !== '' && str_contains($text, 'how to use the cheat code')) {
                $target = $heading;
                break;
            }
        }

        if (!$target) {
            return null;
        }

        $parts = [];
        $cursor = $target->nextSibling;
        while ($cursor) {
            if ($cursor instanceof DOMElement && in_array(strtolower($cursor->nodeName), ['h2', 'h3'], true)) {
                break;
            }

            if ($cursor instanceof DOMElement) {
                $text = $this->nodeTextWithBreaks($cursor);
                if ($text !== null) {
                    $parts[] = $text;
                }
            }

            $cursor = $cursor->nextSibling;
        }

        $content = trim(implode("\n", array_filter($parts)));
        return $content !== '' ? $content : null;
    }

    protected function extractUsefulLinks(DOMXPath $xpath): array
    {
        $items = [];

        foreach ($xpath->query('//a[@href]') as $a) {
            $href = trim((string) $a->attributes?->getNamedItem('href')?->nodeValue);
            if ($href === '' || str_starts_with($href, '#') || str_starts_with($href, 'javascript:')) {
                continue;
            }

            $text = trim((string) preg_replace('/\s+/', ' ', $a->textContent));
            $lowerText = strtolower($text);
            $lowerHref = strtolower($href);

            $isDownloadLike =
                str_contains($lowerText, 'download') ||
                str_contains($lowerText, 'direct') ||
                str_contains($lowerText, 'install') ||
                str_contains($lowerHref, '/download/') ||
                str_contains($lowerHref, 'drive.google.com') ||
                str_contains($lowerHref, 'mega.nz') ||
                str_contains($lowerHref, '1fichier.com') ||
                str_contains($lowerHref, 'mediafire.com');

            if (!$isDownloadLike) {
                continue;
            }

            $items[] = [
                'label' => $text !== '' ? $text : null,
                'url' => $href,
            ];
        }

        $unique = [];
        $seen = [];
        foreach ($items as $item) {
            $key = strtolower((string) ($item['url'] ?? ''));
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $item;
        }

        return $unique;
    }

    protected function nodeTextWithBreaks(DOMNode $node): ?string
    {
        $html = '';
        foreach ($node->childNodes as $child) {
            $html .= $node->ownerDocument?->saveHTML($child) ?? '';
        }

        if (trim($html) === '') {
            return null;
        }

        $html = preg_replace('/<\s*br\s*\/?>/i', "\n", $html);
        $html = preg_replace('/<\s*\/p\s*>/i', "\n", $html);
        $html = preg_replace('/<\s*\/li\s*>/i', "\n", $html);
        $html = preg_replace('/<\s*\/h[1-6]\s*>/i', "\n", $html);

        $text = strip_tags($html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text);
        $text = preg_replace('/\n{3,}/', "\n\n", (string) $text);
        $text = trim((string) $text);

        return $text !== '' ? $text : null;
    }

    protected function firstNodeText(DOMXPath $xpath, string $query, ?DOMNode $contextNode = null): ?string
    {
        $node = $xpath->query($query, $contextNode)->item(0);
        if (!$node) {
            return null;
        }

        $text = trim((string) preg_replace('/\s+/', ' ', $node->textContent));
        return $text !== '' ? $text : null;
    }

    protected function metaContent(DOMXPath $xpath, string $property): ?string
    {
        $node = $xpath->query("//meta[@property='{$property}']")->item(0);
        if (!$node) {
            return null;
        }
        $content = trim((string) $node->attributes?->getNamedItem('content')?->nodeValue);
        return $content !== '' ? $content : null;
    }

    protected function metaNameContent(DOMXPath $xpath, string $name): ?string
    {
        $node = $xpath->query("//meta[@name='{$name}']")->item(0);
        if (!$node) {
            return null;
        }
        $content = trim((string) $node->attributes?->getNamedItem('content')?->nodeValue);
        return $content !== '' ? $content : null;
    }

    protected function bodyDataPid(DOMXPath $xpath): ?int
    {
        $node = $xpath->query('//body[@data-pid]')->item(0);
        if (!$node) {
            return null;
        }

        $raw = trim((string) $node->attributes?->getNamedItem('data-pid')?->nodeValue);
        return ctype_digit($raw) ? (int) $raw : null;
    }

    protected function calculateMatchScore(string $titleId, string $localTitle, array $data): int
    {
        $matchedTitleId = $this->normalizeTitleId((string) ($data['raw_json']['matched_titleid'] ?? ''));
        if ($matchedTitleId !== null && $matchedTitleId === $titleId) {
            return 100;
        }

        $score = 0;

        $sourceTitle = (string) ($data['source_title'] ?? '');
        $a = $this->normalizeForComparison($localTitle);
        $b = $this->normalizeForComparison($sourceTitle);

        if ($a !== '' && $b !== '') {
            similar_text($a, $b, $pct);
            $score = max($score, (int) round(min(95, $pct)));
        }

        $url = strtolower((string) ($data['source_url'] ?? ''));
        if ($url !== '' && str_contains($url, strtolower($titleId))) {
            $score = max($score, 90);
        }

        $ogDescription = strtolower((string) ($data['raw_json']['og_description'] ?? ''));
        if (str_contains($ogDescription, 'dlc')) {
            $score = max($score, 55);
        }

        return $score;
    }

    protected function normalizeForComparison(string $value): string
    {
        $value = Str::ascii($value);
        $value = strtolower($value);
        $value = preg_replace('/[^a-z0-9]+/', ' ', $value);
        return trim((string) $value);
    }

    protected function normalizeTitleId(?string $titleId): ?string
    {
        $raw = strtoupper(trim((string) $titleId));
        if ($raw === '') {
            return null;
        }

        if (preg_match('/([A-F0-9]{16})/', $raw, $match) !== 1) {
            return null;
        }

        return $match[1];
    }

    protected function cleanSearchTitle(string $title): ?string
    {
        $title = trim($title);
        if ($title === '') {
            return null;
        }

        $title = preg_replace('/\b(NSP|XCI|DLC|Update)\b/i', ' ', $title);
        $title = preg_replace('/\s+/', ' ', (string) $title);
        $title = trim((string) $title);

        return $title !== '' ? $title : null;
    }

    protected function isGamePostUrl(?string $url): bool
    {
        if (!is_string($url) || trim($url) === '') {
            return false;
        }

        if (!str_starts_with($url, 'https://nswpedia.com/')) {
            return false;
        }

        return str_contains($url, '/nintendo-switch-roms/');
    }

    protected function toNullable(?string $value): ?string
    {
        $value = trim((string) $value);
        return $value !== '' ? $value : null;
    }
}
