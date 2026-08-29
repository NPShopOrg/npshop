<?php

namespace App\Services;

use App\Models\TinfoilResource;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

class TinfoilMetadataService
{
    public function ensure(string $titleId, bool $force = false): ?TinfoilResource
    {
        $resource = TinfoilResource::firstWhere('title_id', $titleId);
        if ($resource && !$force && $resource->banner_path && $resource->icon_path && $resource->scraped_at) {
            return $resource;
        }

        return $this->refresh($titleId, $resource);
    }

    public function refresh(string $titleId, ?TinfoilResource $resource = null): ?TinfoilResource
    {
        $data = $this->scrape($titleId);
        if (!$data) {
            return $resource;
        }

        $bannerUrl = $data['banner'] ?? null;
        $iconUrl = $this->buildIconUrl($titleId);

        $bannerPath = $bannerUrl ? $this->download($bannerUrl, $titleId, 'banner') : null;
        $iconPath = $this->download($iconUrl, $titleId, 'icon');

        return TinfoilResource::updateOrCreate(
            ['title_id' => $titleId],
            [
                'banner_url' => $bannerUrl,
                'banner_path' => $bannerPath,
                'icon_url' => $iconUrl,
                'icon_path' => $iconPath,
                'description' => $data['description'] ?? null,
                'fields' => $data['fields'] ?? null,
                'scraped_at' => now(),
            ]
        );
    }

    protected function scrape(string $titleId): ?array
    {
        $response = Http::timeout(10)->get("https://tinfoil.io/Title/{$titleId}");
        if (!$response->ok()) {
            return null;
        }

        libxml_use_internal_errors(true);
        $document = new DOMDocument();
        $document->loadHTML($response->body(), LIBXML_NOWARNING | LIBXML_NOERROR);
        $xpath = new DOMXPath($document);

        $banner = $this->extractBanner($xpath);
        if (!$banner) {
            $bannerNode = $xpath->query("//meta[@property='og:image']")->item(0);
            $banner = $bannerNode?->getAttribute('content');
        }

        return array_filter([
            'banner' => $banner,
            'description' => $this->extractDescription($xpath),
            'fields' => $this->extractFields($xpath),
        ]);
    }

    protected function extractBanner(DOMXPath $xpath): ?string
    {
        $node = $xpath->query("//div[contains(@class,'banner-innerpage')]")->item(0);
        if (!$node) {
            return null;
        }

        $style = $node->getAttribute('style');
        if (preg_match('/url\\(([^)]+)\\)/i', $style, $matches)) {
            return trim($matches[1], "'\"");
        }

        return null;
    }

    protected function extractDescription(DOMXPath $xpath): ?string
    {
        $node = $xpath->query("//div[h2[normalize-space(text())='Description']]//p")->item(0);
        return $node ? trim($node->textContent) : null;
    }

    protected function extractFields(DOMXPath $xpath): array
    {
        $fields = [];
        foreach ($xpath->query("//ul[contains(@class,'fields')]/li") as $li) {
            $labelNode = $xpath->query('.//h4', $li)->item(0);
            $valueNode = $xpath->query('.//div', $li)->item(0);
            if (!$labelNode || !$valueNode) {
                continue;
            }
            $label = trim($labelNode->textContent);
            $value = trim(preg_replace('/\\s+/', ' ', $valueNode->textContent));
            if ($label === '' || $value === '') {
                continue;
            }
            $fields[] = ['label' => $label, 'value' => $value];
        }

        return $fields;
    }

    protected function buildIconUrl(string $titleId): string
    {
        return "https://tinfoil.media/ti/{$titleId}/0/0/";
    }

    protected function download(string $url, string $titleId, string $kind): ?string
    {
        $disk = Storage::disk('public');
        $relative = "tinfoil/{$titleId}/{$kind}.jpg";
        if ($disk->exists($relative)) {
            return $relative;
        }

        $response = Http::timeout(10)->get($url);
        if (!$response->ok()) {
            return null;
        }

        $disk->put($relative, $response->body());
        return $relative;
    }
}
