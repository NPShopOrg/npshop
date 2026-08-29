<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DirectMessage;
use App\Models\Game;
use App\Models\GameRequest;
use App\Services\DirectMessageNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CatalogCurationController extends Controller
{
    public function __construct(
        private readonly DirectMessageNotifier $notifier,
    ) {
    }

    /**
     * Cockpit de curadoria de catálogo: fila de game requests (com DM),
     * updates antigos e jogos precisando de metadados/assets.
     */
    /**
     * KPIs de curadoria (cacheados 5min). Compartilhado com o Dashboard admin
     * para o card de Curadoria em destaque.
     */
    public static function kpiSnapshot(): array
    {
        return Cache::remember('admin_curation_kpis:v3', 300, function () {
            $staleThreshold = now()->subMonths(6);

            return [
                'games_active' => Game::query()->where('is_active', 1)->count(),
                // Portão real de visibilidade: is_active=0 = jogo escondido do catálogo.
                'inactive' => Game::query()->where('is_active', 0)->count(),
                'updates' => DB::table('game_updates')->count(),
                'dlcs' => DB::table('game_dlcs')->count(),
                'requests_open' => GameRequest::query()->where('status', '!=', 'completed')->count(),
                // needs_repair só cobria games ativos; updates/DLCs em reparo eram invisíveis.
                'needs_repair' => Game::query()->where('is_active', 1)->whereNotNull('needs_repair_at')->count(),
                'needs_repair_updates' => DB::table('game_updates')->whereNotNull('needs_repair_at')->count(),
                'needs_repair_dlcs' => DB::table('game_dlcs')->whereNotNull('needs_repair_at')->count(),
                'missing_metadata' => Game::query()
                    ->where('is_active', 1)
                    ->where(self::missingMetadataFilter())
                    ->count(),
                'stale_updates' => DB::table('game_updates')->where('created_at', '<', $staleThreshold)->count(),
            ];
        });
    }

    /**
     * Cockpit de curadoria de catálogo: fila de game requests (com DM),
     * updates antigos e jogos precisando de metadados/assets.
     */
    public function index(Request $request): View
    {
        $staleThreshold = now()->subMonths(6);
        $kpis = self::kpiSnapshot();

        // 1) Fila de game requests (núcleo acionável)
        $showCompleted = $request->boolean('show_completed', false);
        $requests = GameRequest::query()
            ->with(['user:id,name,username,email', 'matchedGame:id,title,titleid,storage_provider'])
            ->when(!$showCompleted, fn ($q) => $q->where('status', '!=', 'completed'))
            ->latest('id')
            ->limit(60)
            ->get();

        // Demanda: jogos mais pedidos (o que priorizar no sourcing).
        $topRequested = GameRequest::query()
            ->where('status', '!=', 'completed')
            ->select([
                DB::raw('LOWER(TRIM(requested_title)) as norm'),
                DB::raw('MAX(requested_title) as title'),
                DB::raw('COUNT(*) as total'),
                DB::raw('COUNT(DISTINCT user_id) as users'),
                DB::raw('MAX(matched_game_id) as any_match'),
            ])
            ->groupBy(DB::raw('LOWER(TRIM(requested_title))'))
            ->orderByDesc('total')
            ->orderByDesc('users')
            ->limit(12)
            ->get();

        // 2) Updates mais antigos (candidatos a re-sourcing)
        $staleUpdates = DB::table('game_updates as gu')
            ->leftJoin('games as g', function ($join) {
                $join->whereRaw('UPPER(TRIM(g.titleid)) = UPPER(TRIM(gu.base_title_id))');
            })
            ->select([
                'gu.id',
                'gu.base_title_id',
                'gu.version',
                'gu.storage_provider',
                'gu.created_at',
                'gu.needs_repair_at',
                DB::raw('MAX(g.title) as game_title'),
                DB::raw('MAX(g.id) as game_id'),
            ])
            ->groupBy('gu.id', 'gu.base_title_id', 'gu.version', 'gu.storage_provider', 'gu.created_at', 'gu.needs_repair_at')
            ->orderBy('gu.created_at')
            ->limit(25)
            ->get();

        // 3) Jogos ativos precisando de metadados/assets
        $needsMetadata = Game::query()
            ->where('is_active', 1)
            ->where(self::missingMetadataFilter())
            ->orderByDesc('id')
            ->limit(24)
            ->get(['id', 'title', 'titleid', 'console', 'image', 'banner', 'description', 'age_rating', 'created_at']);

        return view('admin.catalog.curation', [
            'kpis' => $kpis,
            'requests' => $requests,
            'topRequested' => $topRequested,
            'staleUpdates' => $staleUpdates,
            'needsMetadata' => $needsMetadata,
            'showCompleted' => $showCompleted,
            'staleThreshold' => $staleThreshold,
        ]);
    }

    /**
     * Manda uma DM do curador (admin logado) para quem pediu o jogo.
     */
    public function dm(Request $request, GameRequest $gameRequest): RedirectResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:2000'],
        ]);

        $admin = $request->user();
        $recipientId = (int) $gameRequest->user_id;

        if ($recipientId <= 0 || $recipientId === (int) $admin->id) {
            return back()->with('error', __('Não é possível enviar DM para este pedido.'));
        }

        $message = DirectMessage::query()->create([
            'sender_id' => (int) $admin->id,
            'recipient_id' => $recipientId,
            'body' => trim((string) $data['body']),
        ]);

        $this->notifier->notifyNewMessage($message);

        // Registra o contato no histórico do pedido.
        $metadata = (array) ($gameRequest->metadata ?? []);
        $metadata['curator_contacts'][] = [
            'by_user_id' => (int) $admin->id,
            'at' => now()->toIso8601String(),
            'direct_message_id' => (int) $message->getKey(),
        ];
        $gameRequest->metadata = $metadata;
        $gameRequest->save();

        return back()->with('success', __('DM enviada para o solicitante.'));
    }

    /**
     * Filtro de jogos com metadados/assets incompletos.
     *
     * Sinal real de curadoria neste catálogo: age_rating ausente (~69%).
     * image/banner ficam como guarda defensiva; `description` na tabela games
     * é sempre vazio (a descrição real vive em outra relação), então não entra.
     */
    private static function missingMetadataFilter(): \Closure
    {
        return function ($query) {
            $query->whereNull('age_rating')
                ->orWhereNull('image')
                ->orWhere('image', '')
                ->orWhereNull('banner')
                ->orWhere('banner', '');
        };
    }
}
