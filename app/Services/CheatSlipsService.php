<?php

namespace App\Services;

use App\Models\Cheat;
use App\Models\CheatBuild;
use App\Models\Game;
use App\Models\ModuleBuild;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CheatSlipsService
{
    private string $apiToken;
    private string $baseUrl;

    public function __construct(private readonly CheatTextSanitizer $cheatTextSanitizer)
    {
        $this->apiToken = (string) config('switch-cheats.cheatslips.api_token', '');
        $this->baseUrl = rtrim((string) config('switch-cheats.cheatslips.base_url', 'https://www.cheatslips.com/api/v1/cheats'), '/');
    }

    /**
     * Sync cheats for a specific Title ID from CheatSlips.
     */
    public function syncCheatsForTitleId(string $titleId): array
    {
        $normalizedTitleId = nps_normalize_titleid($titleId);
        if (!$normalizedTitleId) {
            return ['ok' => false, 'error' => 'invalid_titleid'];
        }

        if (empty($this->apiToken)) {
            return ['ok' => false, 'error' => 'missing_api_token'];
        }

        $url = "{$this->baseUrl}/{$normalizedTitleId}";

        try {
            $response = Http::timeout(20)
                ->withHeaders(['X-API-TOKEN' => $this->apiToken])
                ->get($url);

            if (!$response->successful()) {
                Log::warning("CheatSlips API error for {$normalizedTitleId}: " . $response->status());
                return ['ok' => false, 'error' => 'api_error', 'status' => $response->status()];
            }

            $data = $response->json();
            if (!is_array($data)) {
                return ['ok' => false, 'error' => 'invalid_response'];
            }

            // CheatSlips return an array of games (even if we requested one)
            // or sometimes a single object depending on the version.
            // Based on Swagger, it's an array of Game objects.
            $games = isset($data[0]) ? $data : [$data];
            $counts = [
                'created' => 0,
                'updated' => 0,
                'builds_synced' => 0,
            ];

            foreach ($games as $gameData) {
                if (!isset($gameData['cheats']) || !is_array($gameData['cheats'])) {
                    continue;
                }

                $this->persistGameCheats($normalizedTitleId, $gameData, $counts);
            }

            return ['ok' => true, 'counts' => $counts];

        } catch (\Throwable $e) {
            Log::error("CheatSlips sync failed for {$normalizedTitleId}: " . $e->getMessage());
            return ['ok' => false, 'error' => 'exception', 'message' => $e->getMessage()];
        }
    }

    private function persistGameCheats(string $titleId, array $gameData, array &$counts): void
    {
        $systemUserId = $this->resolveSystemUserId();
        $gameId = Game::whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])->value('id');
        $gameName = $gameData['name'] ?? null;

        DB::transaction(function () use ($titleId, $gameData, $gameId, $gameName, $systemUserId, &$counts) {
            foreach ($gameData['cheats'] as $cheatData) {
                $rawContent = trim((string) ($cheatData['content'] ?? ''));
                if ($rawContent === '') {
                    continue;
                }

                $sanitizedPayload = $this->cheatTextSanitizer->sanitizeCheatText($rawContent, true);
                $cleanContent = trim((string) ($sanitizedPayload['text'] ?? ''));
                if ($cleanContent === '') {
                    continue;
                }

                $buildId = strtoupper(trim((string) ($cheatData['buildId'] ?? '')));
                if ($buildId === '') {
                    // Extract build ID from content if possible (common in consolidated files)
                    if (preg_match('/\[ID:\s*([A-F0-9]{16})\]/i', $cleanContent, $matches)) {
                        $buildId = $matches[1];
                    }
                }

                $rawCheatTitle = $this->extractCheatTitle($cleanContent) ?: ($gameName ?: "Cheat for {$titleId}");
                $cheatTitle = $this->cheatTextSanitizer->sanitizeSectionTitle((string) $rawCheatTitle, true);
                if ($cheatTitle === '') {
                    $cheatTitle = "Cheat for {$titleId}";
                }
                $description = $this->cheatTextSanitizer->sanitizeDescription('Importado automaticamente via CheatSlips.');

                $metadata = [
                    'source' => 'cheatslips.com',
                    'cheatslips_id' => $cheatData['id'] ?? null,
                    'credits' => $cheatData['credits'] ?? null,
                    'game_name' => $gameName,
                    'captured_at' => now()->toIso8601String(),
                ];

                // Create or update Cheat
                $cheat = Cheat::updateOrCreate(
                    [
                        'titleid' => $titleId,
                        'title' => $cheatTitle,
                        'category' => 'cheatslips.com',
                        'pid' => $buildId ?: null,
                    ],
                    [
                        'game_id' => $gameId,
                        'description' => $description,
                        'code_snippet' => $cleanContent . "\n",
                        'metadata' => $metadata,
                        'is_active' => true,
                        'visibility' => 'public',
                        'created_by' => $systemUserId,
                        'approved_by' => $systemUserId,
                    ]
                );

                if ($cheat->wasRecentlyCreated) {
                    $counts['created']++;
                } else {
                    $counts['updated']++;
                }

                // Sync with ModuleBuild/CheatBuild if Build ID is present
                if ($buildId) {
                    $moduleBuild = ModuleBuild::updateOrCreate(
                        ['title_id' => $titleId, 'build_id' => $buildId],
                        [
                            'name' => $gameName ?: $titleId,
                            'notes' => 'Auto-created via CheatSlips sync',
                        ]
                    );

                    CheatBuild::updateOrCreate(
                        [
                            'cheat_id' => $cheat->id,
                            'module_build_id' => $moduleBuild->id,
                        ],
                        [
                            'build_label' => "Build {$buildId}",
                            'compatibility_notes' => 'Imported from CheatSlips',
                        ]
                    );
                    $counts['builds_synced']++;
                }
            }
        });
    }

    private function extractCheatTitle(string $content): ?string
    {
        $lines = explode("\n", $content);
        foreach ($lines as $line) {
            if (preg_match('/\[(.+)\]/', $line, $matches)) {
                return trim($matches[1]);
            }
        }
        return null;
    }

    private function resolveSystemUserId(): int
    {
        return User::whereIn('type', ['super admin', 'admin', 'moderator'])->value('id')
            ?? User::orderBy('id')->value('id');
    }
}
