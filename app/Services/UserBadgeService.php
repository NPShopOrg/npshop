<?php

namespace App\Services;

use App\Models\Badge;
use App\Models\DeviceCode;
use App\Models\Donation;
use App\Models\Game;
use App\Models\GameTorrent;
use App\Models\Post;
use App\Models\Save;
use App\Models\User;
use App\Models\UserFollow;
use App\Jobs\SyncDiscordRolesJob;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

class UserBadgeService
{
    /**
     * @var array<int,string>
     */
    private const AUTOMATIC_BADGE_SLUGS = [
        'supporter',
        'doador_12m',
        'library_curator',
        'torrent_contributor',
        'torrent_curator',
        'save_guardian',
        'social_voice',
        'people_choice',
        'device_master',
        'veteran',
        'discord_membro',
    ];

    public function syncUsersByIds(array $userIds): void
    {
        $ids = collect($userIds)->filter()->map(fn ($id) => (int)$id)->unique()->values();
        if ($ids->isEmpty()) {
            return;
        }

        $users = User::whereIn('id', $ids->all())->get();
        foreach ($users as $user) {
            $this->syncForUser($user);
        }
    }

    public function syncForUser(User $user): void
    {
        $lockKey = 'badges:sync:user:' . $user->id;
        if (!Cache::add($lockKey, 1, now()->addMinutes(10))) {
            return;
        }

        $this->ensureDefaults();

        $metrics = $this->collectMetrics($user);
        $earnedSlugs = $this->evaluateEarnedSlugs($metrics);
        $badgeIds = Badge::query()
            ->where('is_active', true)
            ->whereIn('slug', $earnedSlugs)
            ->pluck('id')
            ->all();

        $currentAutomatic = $user->badges()
            ->whereIn('badges.slug', self::AUTOMATIC_BADGE_SLUGS)
            ->wherePivot('is_manual', false)
            ->pluck('badges.id')
            ->all();
        $toAttach = array_values(array_diff($badgeIds, $currentAutomatic));
        $toDetach = array_values(array_diff($currentAutomatic, $badgeIds));

        if (!empty($toAttach)) {
            $payload = [];
            foreach ($toAttach as $badgeId) {
                $payload[$badgeId] = [
                    'earned_at' => now(),
                    'is_manual' => false,
                ];
            }
            $user->badges()->attach($payload);
        }

        if (!empty($toDetach)) {
            $user->badges()->detach($toDetach);
        }

        // Sincroniza cargos Discord quando badges mudam
        if ((!empty($toAttach) || !empty($toDetach)) && trim((string) data_get($user, 'discord_id')) !== '') {
            SyncDiscordRolesJob::dispatch((int) $user->id);
        }

        $finalBadges = Badge::query()
            ->whereIn('id', $user->badges()->pluck('badges.id')->all())
            ->orderByDesc('priority')
            ->get();

        $validPrimary = $user->primary_badge_id
            && $finalBadges->contains('id', (int)$user->primary_badge_id);

        if (!$validPrimary) {
            $user->primary_badge_id = optional($finalBadges->first())->id;
            $user->save();
        }
    }

    private function collectMetrics(User $user): array
    {
        $now = Carbon::now();
        $since12m = $now->copy()->subMonths(12);

        $paidDonationStatuses = ['approved', 'paid'];

        return [
            'donations_total' => Donation::where('user_id', $user->id)
                ->whereIn('status', $paidDonationStatuses)
                ->count(),
            'donations_12m' => Donation::where('user_id', $user->id)
                ->whereIn('status', $paidDonationStatuses)
                ->where(function ($q) use ($since12m) {
                    $q->where('paid_at', '>=', $since12m)
                        ->orWhere(function ($q2) use ($since12m) {
                            $q2->whereNull('paid_at')->where('created_at', '>=', $since12m);
                        });
                })
                ->count(),
            'saves_count' => Save::where('user_id', $user->id)->count(),
            'games_count' => Game::where('user_id', $user->id)
                
                ->count(),
            // Contribuicao com a biblioteca: torrents ENVIADOS por este usuario que
            // passaram na validacao do servidor. "Validado" = entrou no catalogo
            // (published_at) E casou pelo menos um arquivo com title-ID (files).
            // Envio bruto nao conta -- senao bastaria despejar um zip de lixo.
            //
            // A contagem e monotonica na pratica, o que importa porque o syncForUser
            // faz DETACH do que nao e mais merecido: um selo que oscilasse ficaria
            // aparecendo e sumindo do perfil.
            'validated_torrents' => GameTorrent::where('created_by', $user->id)
                ->whereNotNull('published_at')
                ->whereHas('files')
                ->count(),
            'posts_count' => Post::where('user_id', $user->id)->count(),
            'followers_count' => UserFollow::where('user_id', $user->id)->count(),
            'devices_count' => DeviceCode::where('user_id', $user->id)->count(),
            'account_days' => (int)($user->created_at ? $user->created_at->diffInDays($now) : 0),
            'premium_grant_lifetime' => (bool)($user->premium_grant_lifetime ?? false),
            'has_discord' => trim((string) ($user->discord_id ?? '')) !== '',
        ];
    }

    private function evaluateEarnedSlugs(array $m): array
    {
        $out = [];

        if (($m['donations_total'] ?? 0) >= 1 || ($m['premium_grant_lifetime'] ?? false)) {
            $out[] = 'supporter';
        }
        if (($m['donations_12m'] ?? 0) >= 1) {
            $out[] = 'doador_12m';
        }
        if (($m['saves_count'] ?? 0) >= 100) {
            $out[] = 'save_guardian';
        }
        if (($m['games_count'] ?? 0) >= 50) {
            $out[] = 'library_curator';
        }
        if (($m['validated_torrents'] ?? 0) >= 5) {
            $out[] = 'torrent_contributor';
        }
        if (($m['validated_torrents'] ?? 0) >= 50) {
            $out[] = 'torrent_curator';
        }
        if (($m['posts_count'] ?? 0) >= 20) {
            $out[] = 'social_voice';
        }
        if (($m['followers_count'] ?? 0) >= 50) {
            $out[] = 'people_choice';
        }
        if (($m['devices_count'] ?? 0) >= 3) {
            $out[] = 'device_master';
        }
        if (($m['account_days'] ?? 0) >= 365) {
            $out[] = 'veteran';
        }
        if (!empty($m['has_discord'])) {
            $out[] = 'discord_membro';
        }

        return $out;
    }

    private function ensureDefaults(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }

        $rows = [
            [
                'slug' => 'supporter',
                'name' => 'Supporter',
                'description' => 'Apoiou a plataforma com pelo menos uma doação.',
                'icon' => 'bi-heart-fill',
                'color' => '#b91c1c',
                'bg_color' => '#fee2e2',
                'priority' => 100,
                'is_active' => true,
            ],
            [
                'slug' => 'doador_12m',
                'name' => 'Doador 12M',
                'description' => 'Realizou doação aprovada nos últimos 12 meses.',
                'icon' => 'bi-cash-coin',
                'color' => '#92400e',
                'bg_color' => '#fef3c7',
                'priority' => 95,
                'is_active' => true,
            ],
            // Aposentados: o compartilhamento pessoal foi descontinuado. Mantidos
            // inativos para preservar o histórico de quem já os conquistou.
            [
                'slug' => 'community_pro',
                'name' => 'Community Pro',
                'description' => 'Compartilhou 10+ jogos com a comunidade.',
                'icon' => 'bi-people-fill',
                'color' => '#1d4ed8',
                'bg_color' => '#dbeafe',
                'priority' => 90,
                'is_active' => false,
            ],
            [
                'slug' => 'community_legend',
                'name' => 'Community Legend',
                'description' => 'Compartilhou 25+ jogos com a comunidade.',
                'icon' => 'bi-stars',
                'color' => '#065f46',
                'bg_color' => '#d1fae5',
                'priority' => 89,
                'is_active' => false,
            ],
            [
                'slug' => 'torrent_curator',
                'name' => 'Curador da Biblioteca',
                'description' => 'Contribuiu com 50+ torrents validados para o catálogo.',
                'icon' => 'bi-magnet-fill',
                'color' => '#7c2d12',
                'bg_color' => '#ffedd5',
                'priority' => 85,
                'is_active' => true,
            ],
            [
                'slug' => 'torrent_contributor',
                'name' => 'Contribuidor',
                'description' => 'Contribuiu com 5+ torrents validados para o catálogo.',
                'icon' => 'bi-magnet',
                'color' => '#9a3412',
                'bg_color' => '#fff7ed',
                'priority' => 45,
                'is_active' => true,
            ],
            [
                'slug' => 'library_curator',
                'name' => 'Library Curator',
                'description' => 'Organizou 50+ jogos base na biblioteca.',
                'icon' => 'bi-collection-fill',
                'color' => '#1e3a8a',
                'bg_color' => '#dbeafe',
                'priority' => 80,
                'is_active' => true,
            ],
            [
                'slug' => 'save_guardian',
                'name' => 'Save Guardian',
                'description' => 'Sincronizou 100+ saves na plataforma.',
                'icon' => 'bi-shield-check',
                'color' => '#0f766e',
                'bg_color' => '#ccfbf1',
                'priority' => 70,
                'is_active' => true,
            ],
            [
                'slug' => 'social_voice',
                'name' => 'Social Voice',
                'description' => 'Publicou 20+ posts no mural da comunidade.',
                'icon' => 'bi-chat-left-dots-fill',
                'color' => '#6d28d9',
                'bg_color' => '#ede9fe',
                'priority' => 60,
                'is_active' => true,
            ],
            [
                'slug' => 'people_choice',
                'name' => 'People Choice',
                'description' => 'Conquistou 50+ seguidores no mural.',
                'icon' => 'bi-hand-thumbs-up-fill',
                'color' => '#1e40af',
                'bg_color' => '#dbeafe',
                'priority' => 50,
                'is_active' => true,
            ],
            [
                'slug' => 'device_master',
                'name' => 'Device Master',
                'description' => 'Conectou 3+ consoles à plataforma.',
                'icon' => 'bi-cpu-fill',
                'color' => '#374151',
                'bg_color' => '#e5e7eb',
                'priority' => 40,
                'is_active' => true,
            ],
            [
                'slug' => 'veteran',
                'name' => 'Veterano',
                'description' => 'Conta ativa há pelo menos 1 ano.',
                'icon' => 'bi-calendar-check-fill',
                'color' => '#92400e',
                'bg_color' => '#fef3c7',
                'priority' => 30,
                'is_active' => true,
            ],
            [
                'slug' => 'discord_membro',
                'name' => 'Discord Membro',
                'description' => 'Conectou a conta Discord à NPShop.',
                'icon' => 'bi-discord',
                'color' => '#5865F2',
                'bg_color' => '#eef0ff',
                'priority' => 25,
                'is_active' => true,
            ],
        ];

        Badge::upsert(
            $rows,
            ['slug'],
            ['name', 'description', 'icon', 'color', 'bg_color', 'priority', 'is_active', 'updated_at']
        );

        $loaded = true;
    }
}
