<?php

namespace App\Http\Controllers;

use App\Models\BrokenReport;
use App\Models\BrokenReportAttachment;
use App\Models\Game;
use App\Models\GameRequest;
use App\Models\RetroGameMetadata;
use App\Models\User;
use App\Models\UserPushNotification;
use App\Services\LibnxEshopLookupService;
use App\Support\AdminGovernance;
use App\Support\StorageProviderCatalog;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;

class GameRequestController extends Controller
{
    public function __construct(
        private readonly LibnxEshopLookupService $libnxEshopLookup,
    ) {
    }

    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $showCompleted = (bool) $request->boolean('show_completed', false);
        $user = $request->user();
        $canManageRequests = $this->canManageRequests($user);

        $existingGames = collect();
        $metadataMatches = collect();
        $premiumMatches = collect();
        $eshopExternalMatches = collect();

        if ($search !== '') {
            $existingGames = Game::query()
                ->where('status', 'active')
                ->where(function ($query) use ($search) {
                    $like = '%' . str_replace('%', '\\%', $search) . '%';
                    $query->where('title', 'like', $like)
                        ->orWhere('titleid', 'like', $like);
                })
                ->orderByDesc('id')
                ->with(['gameData', 'retroMetadata'])
                ->get()
                ->unique(fn (Game $game) => strtoupper(trim((string) $game->titleid)))
                ->take(16)
                ->values();

            $metadataMatches = RetroGameMetadata::query()
                ->where(function ($query) use ($search) {
                    $like = '%' . str_replace('%', '\\%', Str::lower($search)) . '%';
                    $query->whereRaw("LOWER(COALESCE(normalized_name, '')) like ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(source_id, '')) like ?", [$like])
                        ->orWhereRaw("LOWER(COALESCE(titleid, '')) like ?", [$like]);
                })
                ->orderByDesc('match_score')
                ->limit(12)
                ->get()
                ->reject(function (RetroGameMetadata $meta) use ($existingGames) {
                    return $existingGames->contains(function (Game $game) use ($meta) {
                        return strtoupper(trim((string) $game->titleid)) === strtoupper(trim((string) $meta->titleid));
                    });
                })
                ->values();

            $premiumMatches = $this->buildPremiumMatches($search);
            $eshopExternalMatches = collect($this->libnxEshopLookup->search($search, 'BR', 8));
        }

        $recentRequests = GameRequest::query()
            ->with(['matchedGame'])
            ->where('user_id', (int) $user->id)
            ->when(!$showCompleted, fn ($q) => $q->where('status', '!=', 'completed'))
            ->latest('id')
            ->get();

        $manageableRequests = collect();
        if ($canManageRequests) {
            $manageableRequests = GameRequest::query()
                ->with(['user:id,name,email', 'matchedGame:id,title,titleid,storage_provider'])
                ->when(!$showCompleted, fn ($q) => $q->where('status', '!=', 'completed'))
                ->latest('id')
                ->limit(40)
                ->get();
        }

        return view('shares.game_requests', [
            'search' => $search,
            'existingGames' => $existingGames,
            'metadataMatches' => $metadataMatches,
            'recentRequests' => $recentRequests,
            'premiumMatches' => $premiumMatches,
            'eshopExternalMatches' => $eshopExternalMatches,
            'canManageRequests' => $canManageRequests,
            'manageableRequests' => $manageableRequests,
            'showCompleted' => $showCompleted,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'requested_title' => 'required|string|max:180',
            'search_query' => 'nullable|string|max:180',
            'notes' => 'nullable|string|max:1500',
            'matched_game_id' => 'nullable|integer|exists:games,id',
            'photos' => 'nullable|array|max:4',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $user = $request->user();

        $gameRequest = GameRequest::create([
            'user_id' => (int) $user->id,
            'matched_game_id' => !empty($validated['matched_game_id']) ? (int) $validated['matched_game_id'] : null,
            'requested_title' => trim((string) $validated['requested_title']),
            'search_query' => trim((string) ($validated['search_query'] ?? '')) ?: null,
            'notes' => trim((string) ($validated['notes'] ?? '')) ?: null,
            'status' => 'open',
            'metadata' => [
                'submitted_from' => 'community_game_requests',
                'ip' => (string) $request->ip(),
                'ua' => Str::limit((string) $request->userAgent(), 180, ''),
                'eshop_lookup' => [
                    'query' => trim((string) ($validated['search_query'] ?? $validated['requested_title'] ?? '')),
                    'region' => 'BR',
                    'captured_at' => now()->toIso8601String(),
                ],
            ],
        ]);

        foreach ((array) $request->file('photos', []) as $photo) {
            if (!$photo || !$photo->isValid()) {
                continue;
            }

            $path = $photo->store('game-requests/' . $gameRequest->id, 'public');

            $gameRequest->attachments()->create([
                'path' => $path,
                'original_name' => (string) $photo->getClientOriginalName(),
                'mime' => (string) $photo->getClientMimeType(),
                'size_bytes' => (int) $photo->getSize(),
            ]);
        }

        return redirect()
            ->route('games.requests.index', ['q' => $validated['search_query'] ?? null])
            ->with('success', __('Pedido enviado com sucesso. Vamos analisar para adicionar ao catálogo.'));
    }

    public function markCompleted(Request $request, GameRequest $gameRequest): RedirectResponse
    {
        abort_unless($this->canManageRequests($request->user()), 403);

        $validated = $request->validate([
            'premium_game_id' => 'nullable|integer',
            'premium_titleid' => 'nullable|string|max:32',
            'resolution_notes' => 'nullable|string|max:800',
        ]);

        $linkedPremium = $this->resolvePremiumGameFromPayload([
            'premium_game_id' => $validated['premium_game_id'] ?? null,
            'premium_titleid' => $validated['premium_titleid'] ?? null,
        ]);
        if ($linkedPremium) {
            $metadata = (array) ($gameRequest->metadata ?? []);
            $metadata['premium_link'] = [
                'linked_by' => (int) $request->user()->id,
                'linked_at' => now()->toIso8601String(),
                'titleid' => (string) $linkedPremium->titleid,
                'game_id' => (int) $linkedPremium->id,
                'game_title' => (string) ($linkedPremium->title ?? $linkedPremium->titleid),
            ];
            $gameRequest->matched_game_id = (int) $linkedPremium->id;
            $gameRequest->metadata = $metadata;
        }

        $metadata = (array) ($gameRequest->metadata ?? []);
        $metadata['resolved'] = [
            'by_user_id' => (int) $request->user()->id,
            'at' => now()->toIso8601String(),
            'notes' => trim((string) ($validated['resolution_notes'] ?? '')) ?: 'Adicionado!',
        ];

        $gameRequest->status = 'completed';
        $gameRequest->metadata = $metadata;
        $gameRequest->save();

        $this->notifyRequestOwner($gameRequest, (int) $request->user()->id, true);

        return back()->with('success', __('Pedido marcado como concluído e o usuário foi notificado.'));
    }

    public function linkPremiumGame(Request $request, GameRequest $gameRequest): RedirectResponse
    {
        abort_unless($this->canManageRequests($request->user()), 403);

        $validated = $request->validate([
            'premium_game_id' => 'nullable|integer',
            'premium_titleid' => 'nullable|string|max:32',
        ]);

        $premiumGame = $this->resolvePremiumGameFromPayload($validated);

        if (!$premiumGame) {
            return back()->with('error', __('Não encontramos este TitleID na biblioteca.'));
        }

        $metadata = (array) ($gameRequest->metadata ?? []);
        $metadata['premium_link'] = [
            'linked_by' => (int) $request->user()->id,
            'linked_at' => now()->toIso8601String(),
            'titleid' => (string) $premiumGame->titleid,
            'game_id' => (int) $premiumGame->id,
            'game_title' => (string) ($premiumGame->title ?? $premiumGame->titleid),
        ];

        $gameRequest->matched_game_id = (int) $premiumGame->id;
        $gameRequest->metadata = $metadata;
        $gameRequest->save();

        return back()->with('success', __('Pedido vinculado ao jogo premium com sucesso.'));
    }

    public function searchPremiumGames(Request $request): JsonResponse
    {
        abort_unless($this->canManageRequests($request->user()), 403);

        $query = trim((string) $request->query('q', ''));
        if ($query === '') {
            return response()->json(['items' => []]);
        }

        $like = '%' . str_replace('%', '\\%', $query) . '%';
        $normalizedQuery = Str::lower(preg_replace('/[^a-z0-9]/i', '', $query) ?? '');
        $tokens = collect(preg_split('/\s+/', Str::lower($query)) ?: [])
            ->map(fn ($token) => trim((string) preg_replace('/[^a-z0-9]/i', '', (string) $token)))
            ->filter(fn ($token) => $token !== '' && strlen($token) >= 3)
            ->take(8)
            ->values();
        $catalogItems = Game::query()
            ->select(['id', 'titleid', 'title', 'storage_provider', 'status', 'updated_at'])
            ->whereIn('storage_provider', StorageProviderCatalog::premium())
            ->where(function ($builder) use ($like, $normalizedQuery, $tokens) {
                $builder->where('title', 'like', $like)
                    ->orWhere('titleid', 'like', $like);

                if ($normalizedQuery !== '') {
                    $builder->orWhereRaw(
                        "REPLACE(REPLACE(REPLACE(REPLACE(LOWER(COALESCE(title,'')),'-',''),' ',''),'_',''),'.','') LIKE ?",
                        ['%' . $normalizedQuery . '%']
                    );
                }

                foreach ($tokens as $token) {
                    $builder->orWhere('title', 'like', '%' . $token . '%');
                }
            })
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->limit(40)
            ->get()
            ->unique(function (Game $game): string {
                return strtoupper(trim((string) $game->titleid)) . '|' . strtolower(trim((string) $game->storage_provider));
            })
            ->values()
            ->map(fn (Game $game) => [
                'id' => (int) $game->id,
                'titleid' => (string) $game->titleid,
                'title' => (string) ($game->title ?: $game->titleid),
                'provider' => (string) $game->storage_provider,
                'status' => (string) ($game->status ?? 'unknown'),
                'recently_synced' => optional($game->updated_at)?->gte(now()->subHours(24)) ?? false,
            ])
            ->values();
        $items = $catalogItems
            ->filter(fn (array $item): bool => trim((string) ($item['titleid'] ?? '')) !== '')
            ->unique(function (array $item): string {
                return strtoupper(trim((string) ($item['titleid'] ?? ''))) . '|' . strtolower(trim((string) ($item['provider'] ?? '')));
            })
            ->values();

        $typedTitleId = nps_normalize_titleid($query);
        if ($typedTitleId !== null && !$items->contains(fn (array $item): bool => strtoupper(trim((string) ($item['titleid'] ?? ''))) === $typedTitleId)) {
            $items->prepend([
                'id' => null,
                'titleid' => $typedTitleId,
                'title' => 'TitleID manual (' . $typedTitleId . ')',
                'provider' => 'manual',
                'status' => 'manual',
                'recently_synced' => false,
            ]);
        }

        return response()->json(['items' => $items->take(20)->values()->all()]);
    }

    public function reopen(Request $request, GameRequest $gameRequest): RedirectResponse
    {
        abort_unless($this->canManageRequests($request->user()), 403);

        $gameRequest->status = 'open';
        $metadata = (array) ($gameRequest->metadata ?? []);
        $metadata['reopened'] = [
            'by_user_id' => (int) $request->user()->id,
            'at' => now()->toIso8601String(),
        ];
        $gameRequest->metadata = $metadata;
        $gameRequest->save();

        $this->notifyRequestOwner($gameRequest, (int) $request->user()->id, false);

        return back()->with('success', __('Pedido reaberto e o usuário foi notificado.'));
    }

    public function reportDownloadIssue(Request $request, Game $game): RedirectResponse
    {
        $validated = $request->validate([
            'details' => 'nullable|string|max:1500',
            'photos' => 'nullable|array|max:4',
            'photos.*' => 'image|mimes:jpg,jpeg,png,webp|max:5120',
        ]);

        $targetGame = $game;
        $provider = strtolower(trim((string) ($targetGame->storage_provider ?? '')));
        $deviceId = $this->resolveDeviceId($request);
        $deviceFingerprint = $this->resolveDeviceFingerprint($request, (int) $request->user()->id, $deviceId);

        $recentDuplicate = BrokenReport::query()
            ->where('game_id', (int) $targetGame->id)
            ->where('reason', BrokenReport::REASON_USER_REPORT)
            ->where('auto_detected', false)
            ->where('device_fingerprint', $deviceFingerprint)
            ->where('created_at', '>=', now()->subHours(12))
            ->latest('id')
            ->first();

        $report = $recentDuplicate;

        if (!$report) {
            // game_shares deixou de ser requisito: jogo publicado (visível) é comunitário.
            $isSharedCommunity = strtolower(trim((string) ($targetGame->status ?? ''))) === 'active'
                && (int) ($targetGame->is_active ?? 0) === 1;
            $library = $isSharedCommunity
                ? BrokenReport::LIBRARY_COMMUNITY
                : (in_array($provider, StorageProviderCatalog::premium(), true)
                    ? BrokenReport::LIBRARY_PREMIUM
                    : BrokenReport::LIBRARY_COMMUNITY);

            $report = BrokenReport::create([
                'game_id' => (int) $targetGame->id,
                'user_id' => (int) $request->user()->id,
                'device_id' => $deviceId !== '' ? $deviceId : null,
                'device_fingerprint' => $deviceFingerprint,
                'library' => $library,
                'reason' => BrokenReport::REASON_USER_REPORT,
                'auto_detected' => false,
            ]);
        }

        foreach ((array) $request->file('photos', []) as $photo) {
            if (!$photo || !$photo->isValid()) {
                continue;
            }

            $path = $photo->store('broken-reports/' . $report->id, 'public');

            BrokenReportAttachment::create([
                'broken_report_id' => (int) $report->id,
                'user_id' => (int) $request->user()->id,
                'path' => $path,
                'original_name' => (string) $photo->getClientOriginalName(),
                'mime' => (string) $photo->getClientMimeType(),
                'size_bytes' => (int) $photo->getSize(),
            ]);
        }

        if (!empty($validated['details'])) {
            GameRequest::create([
                'user_id' => (int) $request->user()->id,
                'matched_game_id' => (int) $targetGame->id,
                'requested_title' => (string) ($targetGame->title ?: $targetGame->titleid),
                'search_query' => (string) ($targetGame->title ?: ''),
                'notes' => trim((string) $validated['details']),
                'status' => 'open',
                'metadata' => [
                    'source' => 'download_issue_report',
                    'broken_report_id' => (int) $report->id,
                ],
            ]);
        }

        return redirect()
            ->route('games.requests.index', ['q' => (string) ($targetGame->title ?? '')])
            ->with('success', __('Erro de download reportado. Obrigado pelo feedback.'));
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

    private function resolveDeviceFingerprint(Request $request, int $userId, string $deviceId): string
    {
        if ($deviceId !== '') {
            return hash('sha256', 'device:' . $deviceId);
        }

        $ip = trim((string) $request->ip());
        $ua = Str::limit(trim((string) $request->userAgent()), 180, '');

        return hash('sha256', implode('|', ['user:' . $userId, $ip, $ua]));
    }

    private function buildPremiumMatches(string $search): Collection
    {
        $like = '%' . str_replace('%', '\\%', trim($search)) . '%';

        return Game::query()
            ->select(['id', 'titleid', 'title', 'image', 'storage_provider'])
            ->where('status', 'active')
            ->whereIn('storage_provider', StorageProviderCatalog::premium())
            ->where(function ($query) use ($like) {
                $query->where('title', 'like', $like)
                    ->orWhere('titleid', 'like', $like);
            })
            ->orderByDesc('id')
            ->limit(12)
            ->get()
            ->unique(fn (Game $game) => strtoupper(trim((string) $game->titleid)))
            ->values();
    }

    private function notifyRequestOwner(GameRequest $gameRequest, int $actorId, bool $completed): void
    {
        $ownerId = (int) ($gameRequest->user_id ?? 0);
        if ($ownerId <= 0) {
            return;
        }

        $actionUrl = route('games.requests.index', [], false);
        $linkedGame = $gameRequest->matchedGame;
        if (
            $linkedGame
            && in_array(strtolower(trim((string) $linkedGame->storage_provider)), StorageProviderCatalog::premium(), true)
        ) {
            $actionUrl = route('shares.premium.show', [
                'titleId' => (string) ($linkedGame->titleid ?: $linkedGame->title ?: $gameRequest->requested_title),
            ], false);
        }

        UserPushNotification::query()->create([
            'user_id' => $ownerId,
            'created_by' => $actorId,
            'type' => 'system',
            'title' => $completed
                ? 'Seu pedido de jogo foi concluído'
                : 'Seu pedido de jogo foi reaberto',
            'message' => $completed
                ? sprintf('Atualizamos o pedido "%s" como concluído.', (string) $gameRequest->requested_title)
                : sprintf('O pedido "%s" voltou para análise.', (string) $gameRequest->requested_title),
            'action_url' => $actionUrl,
            'payload' => [
                'context' => 'game_request',
                'game_request_id' => (int) $gameRequest->id,
                'status' => $completed ? 'completed' : 'open',
            ],
            'is_read' => false,
            'read_at' => null,
            'expires_at' => null,
        ]);
    }

    private function resolvePremiumGameFromPayload(array $payload): ?Game
    {
        if (!empty($payload['premium_game_id'])) {
            return Game::query()
                ->where('id', (int) $payload['premium_game_id'])
                ->whereIn('storage_provider', StorageProviderCatalog::premium())
                ->first();
        }

        $rawTitleId = strtoupper(trim((string) ($payload['premium_titleid'] ?? '')));
        if (!preg_match('/[A-F0-9]{16}/', $rawTitleId, $matches)) {
            return null;
        }

        $titleId = $matches[0];
        return Game::query()
            ->whereIn('storage_provider', StorageProviderCatalog::premium())
            ->whereRaw('UPPER(TRIM(titleid)) = ?', [$titleId])
            ->latest('id')
            ->first();
    }

    private function canManageRequests(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return $user->isSuperAdmin() || AdminGovernance::canAccessDomain($user, 'catalog');
    }
}
