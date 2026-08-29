<?php

namespace App\Http\Controllers;

use App\Models\BrokenReport;
use App\Models\Game;
use App\Support\StorageProviderCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ReportBrokenGameController extends Controller
{
    public function __invoke(Request $request, Game $game): JsonResponse
    {
        $userId = $request->user()?->id ?? auth()->id();
        $targetGame = $this->canonicalBrokenGame($game);
        $provider = strtolower(trim((string)($targetGame->storage_provider ?? 'google')));
        // game_shares deixou de ser requisito: um jogo publicado (visível) é
        // comunitário, mesmo sem share row (jogos via pipeline/contrib não criam share).
        $isSharedCommunity = strtolower(trim((string) ($targetGame->status ?? ''))) === 'active'
            && (int) ($targetGame->is_active ?? 0) === 1;
        $deviceId = $this->resolveDeviceId($request);
        $deviceFingerprint = $this->resolveDeviceFingerprint($request, $userId, $deviceId);

        $duplicate = BrokenReport::query()
            ->where('game_id', $targetGame->id)
            ->where('reason', BrokenReport::REASON_USER_REPORT)
            ->where('auto_detected', false)
            ->where('device_fingerprint', $deviceFingerprint)
            ->where('created_at', '>=', now()->subHours(12))
            ->exists();

        if ($duplicate) {
            return response()->json([
                'ok' => true,
                'duplicate' => true,
                'game_id' => (int)$targetGame->id,
                'reported_game_id' => (int)$game->id,
            ]);
        }

        BrokenReport::create([
            'game_id' => $targetGame->id,
            'user_id' => $userId,
            'device_id' => $deviceId !== '' ? $deviceId : null,
            'device_fingerprint' => $deviceFingerprint,
            'library' => $isSharedCommunity
                ? BrokenReport::LIBRARY_COMMUNITY
                : (in_array($provider, StorageProviderCatalog::premium(), true)
                    ? BrokenReport::LIBRARY_PREMIUM
                    : BrokenReport::LIBRARY_COMMUNITY),
            'reason' => BrokenReport::REASON_USER_REPORT,
            'auto_detected' => false,
        ]);

        return response()->json([
            'ok' => true,
            'game_id' => (int)$targetGame->id,
            'reported_game_id' => (int)$game->id,
        ]);
    }

    private function canonicalBrokenGame(Game $game): Game
    {
        return $game;
    }

    private function resolveDeviceId(Request $request): string
    {
        $raw = (string)(
            $request->input('device_id')
            ?? $request->header('X-Device-ID')
            ?? $request->header('device_id')
            ?? $request->query('device_id', '')
        );

        $normalized = strtoupper(trim($raw));
        $normalized = preg_replace('/[^A-Z0-9_\-]/', '', $normalized) ?? '';

        return Str::limit($normalized, 64, '');
    }

    private function resolveDeviceFingerprint(Request $request, ?int $userId, string $deviceId): string
    {
        if ($deviceId !== '') {
            return hash('sha256', 'device:' . $deviceId);
        }

        $ip = trim((string)$request->ip());
        $ua = Str::limit(trim((string)$request->userAgent()), 180, '');
        $userKey = $userId ? 'user:' . $userId : 'guest';

        return hash('sha256', implode('|', [$userKey, $ip, $ua]));
    }
}
