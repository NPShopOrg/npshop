<?php

namespace App\Http\Controllers;

use App\Jobs\CreateDiscordTicketThreadJob;
use App\Models\Game;
use App\Models\Save;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\DiscordService;
use App\Services\HbAppUpdateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class DiscordIntegrationController extends Controller
{
    public function interactions(Request $request): JsonResponse
    {
        $publicKey = trim((string) config('services.discord.public_key'));
        if ($publicKey === '' || !function_exists('sodium_crypto_sign_verify_detached')) {
            return response()->json(['error' => 'discord_interactions_not_configured'], 503);
        }

        $signature = trim((string) $request->header('X-Signature-Ed25519', ''));
        $timestamp = trim((string) $request->header('X-Signature-Timestamp', ''));
        $body = (string) $request->getContent();

        if (!$this->verifyDiscordSignature($publicKey, $signature, $timestamp, $body)) {
            return response()->json(['error' => 'invalid_request_signature'], 401);
        }

        $payload = $request->json()->all();
        $type = (int) data_get($payload, 'type', 0);

        // Discord PING
        if ($type === 1) {
            return response()->json(['type' => 1]);
        }

        // Application Command (slash commands)
        if ($type === 2) {
            return $this->handleApplicationCommand($payload);
        }

        return response()->json([
            'type' => 4,
            'data' => [
                'content' => 'Integração NPShop ativa.',
                'flags' => 64,
            ],
        ]);
    }

    private function handleApplicationCommand(array $payload): JsonResponse
    {
        $commandName = trim((string) data_get($payload, 'data.name', ''));
        $discordUserId = trim((string) data_get($payload, 'member.user.id', ''));

        if ($discordUserId === '') {
            $discordUserId = trim((string) data_get($payload, 'user.id', ''));
        }

        return match ($commandName) {
            'verificar'        => $this->commandVerificar($discordUserId),
            'biblioteca'       => $this->commandBiblioteca($discordUserId),
            'badges'           => $this->commandBadges($discordUserId),
            'ticket'           => $this->commandTicket($payload, $discordUserId),
            'doar'             => $this->commandDoar($discordUserId),
            default            => $this->ephemeralReply('Comando não reconhecido.'),
        };
    }

    /**
     * /verificar — Mostra status de conta NPShop do membro
     */
    private function commandVerificar(string $discordUserId): JsonResponse
    {
        $user = $this->findUserByDiscordId($discordUserId);
        if (!$user) {
            return $this->ephemeralReply('❌ Sua conta Discord não está vinculada à NPShop. Acesse o site e conecte pelo perfil.');
        }

        $isPremium = $user->hasReachedAnnualSupport();
        $snapshot = $user->premiumAccessSnapshot();
        $isBeta = (bool) data_get($user, 'is_beta', false);
        $badgeCount = $user->badges()->where('badges.is_active', true)->count();
        $primaryBadge = $user->primaryBadge;

        $statusEmoji = $isPremium ? '⭐' : '👤';
        $premiumLabel = $snapshot['label'] ?? ($isPremium ? 'Premium' : 'Padrão');
        $premiumDetail = $snapshot['detail'] ?? '';

        $fields = [
            ['name' => 'Status', 'value' => "{$statusEmoji} **{$premiumLabel}**" . ($premiumDetail ? "\n{$premiumDetail}" : ''), 'inline' => true],
            ['name' => 'Beta', 'value' => $isBeta ? '✅ Ativo' : '❌ Inativo', 'inline' => true],
            ['name' => 'Badges', 'value' => "{$badgeCount} desbloqueada(s)", 'inline' => true],
        ];

        if ($primaryBadge) {
            $fields[] = ['name' => 'Badge Principal', 'value' => $primaryBadge->name, 'inline' => true];
        }

        return $this->embedReply([
            'title' => "Conta NPShop • {$user->name}",
            'color' => $isPremium ? 0xF59E0B : 0x6B7280,
            'fields' => $fields,
            'footer' => ['text' => 'NPShop • Verificação de conta'],
            'timestamp' => now()->toIso8601String(),
        ], ephemeral: true);
    }

    /**
     * /biblioteca — Mostra estatísticas de biblioteca do membro
     */
    private function commandBiblioteca(string $discordUserId): JsonResponse
    {
        $user = $this->findUserByDiscordId($discordUserId);
        if (!$user) {
            return $this->ephemeralReply('❌ Sua conta Discord não está vinculada à NPShop.');
        }

        $gamesCount = Game::where('user_id', $user->id)->count();
        $savesCount = Save::where('user_id', $user->id)->count();
        $devicesCount = \App\Models\DeviceCode::where('user_id', $user->id)->count();

        $accountDays = $user->created_at ? (int) $user->created_at->diffInDays(now()) : 0;

        $fields = [
            ['name' => '🎮 Jogos', 'value' => (string) $gamesCount, 'inline' => true],
            ['name' => '💾 Saves', 'value' => (string) $savesCount, 'inline' => true],
            ['name' => '📱 Consoles', 'value' => (string) $devicesCount, 'inline' => true],
            ['name' => '📅 Dias de conta', 'value' => (string) $accountDays, 'inline' => true],
        ];

        return $this->embedReply([
            'title' => "📚 Biblioteca • {$user->name}",
            'color' => 0x3B82F6,
            'fields' => $fields,
            'footer' => ['text' => 'NPShop • Estatísticas de biblioteca'],
            'timestamp' => now()->toIso8601String(),
        ], ephemeral: true);
    }

    /**
     * /badges — Mostra badges desbloqueadas do membro
     */
    private function commandBadges(string $discordUserId): JsonResponse
    {
        $user = $this->findUserByDiscordId($discordUserId);
        if (!$user) {
            return $this->ephemeralReply('❌ Sua conta Discord não está vinculada à NPShop.');
        }

        $badges = $user->badges()
            ->where('badges.is_active', true)
            ->orderByDesc('badges.priority')
            ->get();

        if ($badges->isEmpty()) {
            return $this->ephemeralReply('Você ainda não desbloqueou nenhuma badge. Continue usando a NPShop!');
        }

        $primaryId = (int) ($user->primary_badge_id ?? 0);
        $lines = $badges->map(function ($badge) use ($primaryId) {
            $star = (int) $badge->id === $primaryId ? ' ⭐' : '';
            return "**{$badge->name}**{$star} — {$badge->description}";
        })->join("\n");

        return $this->embedReply([
            'title' => "🏅 Badges • {$user->name}",
            'description' => $lines,
            'color' => 0x8B5CF6,
            'footer' => ['text' => $badges->count() . ' badge(s) desbloqueada(s)'],
            'timestamp' => now()->toIso8601String(),
        ], ephemeral: true);
    }

    /**
     * /doar — mostra link de doação com contexto da conta vinculada
     */
    private function commandDoar(string $discordUserId): JsonResponse
    {
        $donateUrl = url('/contribute');
        $user = $this->findUserByDiscordId($discordUserId);

        if ($user) {
            $isPremium  = $user->hasReachedAnnualSupport();
            $snapshot   = $user->premiumAccessSnapshot();
            $statusLine = $isPremium
                ? ('⭐ Você já é Premium — ' . ($snapshot['detail'] ?? ''))
                : '👤 Você ainda não atingiu o suporte anual.';

            return $this->embedReply([
                'title'       => '❤️ Apoiar a NPShop',
                'description' => "Sua contribuição mantém a plataforma funcionando!\n\n{$statusLine}",
                'color'       => 0xE91E63,
                'fields'      => [
                    ['name' => '🔗 Link de doação', 'value' => $donateUrl, 'inline' => false],
                ],
                'footer'      => ['text' => 'NPShop • Obrigado pelo apoio!'],
            ], ephemeral: true);
        }

        return $this->embedReply([
            'title'       => '❤️ Apoiar a NPShop',
            'description' => "Contribua para manter a plataforma viva!\nVincule sua conta Discord para acompanhar seu status de Premium.",
            'color'       => 0xE91E63,
            'fields'      => [
                ['name' => '🔗 Link de doação',      'value' => $donateUrl,          'inline' => false],
                ['name' => '🔗 Vincular conta',       'value' => url('/profile'),     'inline' => false],
            ],
            'footer'      => ['text' => 'NPShop • Obrigado pelo apoio!'],
        ], ephemeral: true);
    }

    /**
     * /ticket — subcomandos: listar | abrir | responder
     */
    private function commandTicket(array $payload, string $discordUserId): JsonResponse
    {
        $user = $this->findUserByDiscordId($discordUserId);
        if (!$user) {
            return $this->ephemeralReply('❌ Conta Discord não vinculada à NPShop. Acesse o site e conecte pelo perfil.');
        }

        $subCommand = trim((string) data_get($payload, 'data.options.0.name', ''));

        return match ($subCommand) {
            'listar'    => $this->ticketListar($user),
            'abrir'     => $this->ticketAbrir($user, $payload),
            'responder' => $this->ticketResponder($user, $payload),
            'status'    => $this->ticketMudarStatus($user, $payload),
            default     => $this->ephemeralReply('Subcomando inválido. Use `/ticket listar`, `/ticket abrir`, `/ticket responder` ou `/ticket status`.'),
        };
    }

    private function ticketListar(User $user): JsonResponse
    {
        $tickets = SupportTicket::query()
            ->where('user_id', $user->id)
            ->whereIn('status', [SupportTicket::STATUS_PENDING_SUPPORT, SupportTicket::STATUS_PENDING_USER])
            ->orderByDesc('last_message_at')
            ->limit(5)
            ->get();

        if ($tickets->isEmpty()) {
            return $this->ephemeralReply('✅ Você não tem tickets abertos no momento.');
        }

        $lines = $tickets->map(function (SupportTicket $t) {
            $statusEmoji = $t->status === SupportTicket::STATUS_PENDING_USER ? '⏳' : '📬';
            return "{$statusEmoji} **{$t->ticket_number}** — {$t->subject} ({$t->statusLabel()})";
        })->join("\n");

        return $this->embedReply([
            'title' => '🎫 Seus tickets abertos',
            'description' => $lines,
            'color' => 0x6366F1,
            'footer' => ['text' => 'Use /ticket responder <número> <mensagem> para responder'],
        ], ephemeral: true);
    }

    private function ticketAbrir(User $user, array $payload): JsonResponse
    {
        $options = collect(data_get($payload, 'data.options.0.options', []));
        $subject  = trim((string) ($options->firstWhere('name', 'assunto')['value'] ?? ''));
        $message  = trim((string) ($options->firstWhere('name', 'mensagem')['value'] ?? ''));

        if ($subject === '' || $message === '') {
            return $this->ephemeralReply('❌ Assunto e mensagem são obrigatórios.');
        }

        $ticket = SupportTicket::query()->create([
            'user_id'          => $user->id,
            'subject'          => mb_substr($subject, 0, 160),
            'category'         => 'general',
            'priority'         => 'normal',
            'status'           => SupportTicket::STATUS_PENDING_SUPPORT,
            'last_message_at'  => now(),
            'last_user_reply_at' => now(),
            'meta'             => ['source' => 'discord'],
        ]);

        $ticket->addMessage($user, $message, false);
        CreateDiscordTicketThreadJob::dispatch((int) $ticket->id)->delay(now()->addSeconds(2));

        return $this->embedReply([
            'title' => '✅ Ticket criado',
            'description' => "Ticket **{$ticket->ticket_number}** aberto com sucesso.\nNossa equipe responderá em breve.",
            'color' => 0x22C55E,
            'footer' => ['text' => $ticket->ticket_number],
        ], ephemeral: true);
    }

    private function ticketResponder(User $user, array $payload): JsonResponse
    {
        $options      = collect(data_get($payload, 'data.options.0.options', []));
        $ticketNumber = strtoupper(trim((string) ($options->firstWhere('name', 'ticket')['value'] ?? '')));
        $message      = trim((string) ($options->firstWhere('name', 'mensagem')['value'] ?? ''));

        if ($ticketNumber === '' || $message === '') {
            return $this->ephemeralReply('❌ Número do ticket e mensagem são obrigatórios.');
        }

        $isAdmin = $user->isSuperAdmin();

        // Admins podem responder qualquer ticket; usuários comuns só os próprios
        $ticketQuery = SupportTicket::query()->where('ticket_number', $ticketNumber);
        if (!$isAdmin) {
            $ticketQuery->where('user_id', $user->id);
        }

        $ticket = $ticketQuery->first();

        if (!$ticket) {
            return $this->ephemeralReply("❌ Ticket **{$ticketNumber}** não encontrado" . ($isAdmin ? '.' : ' ou não pertence à sua conta.'));
        }

        if (in_array($ticket->status, [SupportTicket::STATUS_RESOLVED, SupportTicket::STATUS_CLOSED], true) && !$isAdmin) {
            return $this->ephemeralReply("❌ Ticket **{$ticketNumber}** está {$ticket->statusLabel()} e não aceita mais respostas.");
        }

        $ticketMsg = $ticket->addMessage($user, $message, $isAdmin);

        if ($isAdmin) {
            $ticket->update([
                'assigned_admin_id'  => $user->id,
                'status'             => SupportTicket::STATUS_PENDING_USER,
                'last_admin_reply_at' => now(),
            ]);
            app(\App\Services\DiscordTicketService::class)->notifyStatusChange($ticket->fresh());
        } else {
            $ticket->update([
                'status'             => SupportTicket::STATUS_PENDING_SUPPORT,
                'last_user_reply_at' => now(),
            ]);
        }

        $label = $isAdmin ? 'Resposta de admin enviada' : 'Resposta enviada';

        return $this->embedReply([
            'title'       => "✅ {$label}",
            'description' => "Mensagem adicionada ao ticket **{$ticketNumber}**.",
            'color'       => 0x22C55E,
        ], ephemeral: true);
    }

    private function ticketMudarStatus(User $user, array $payload): JsonResponse
    {
        if (!$user->isSuperAdmin()) {
            return $this->ephemeralReply('❌ Apenas administradores podem alterar o status de tickets.');
        }

        $options      = collect(data_get($payload, 'data.options.0.options', []));
        $ticketNumber = strtoupper(trim((string) ($options->firstWhere('name', 'ticket')['value'] ?? '')));
        $newStatus    = trim((string) ($options->firstWhere('name', 'status')['value'] ?? ''));

        if ($ticketNumber === '' || $newStatus === '') {
            return $this->ephemeralReply('❌ Número do ticket e novo status são obrigatórios.');
        }

        if (!array_key_exists($newStatus, SupportTicket::statuses())) {
            return $this->ephemeralReply('❌ Status inválido. Valores: `pending_support`, `pending_user`, `resolved`, `closed`.');
        }

        $ticket = SupportTicket::query()->where('ticket_number', $ticketNumber)->first();
        if (!$ticket) {
            return $this->ephemeralReply("❌ Ticket **{$ticketNumber}** não encontrado.");
        }

        $ticket->update([
            'assigned_admin_id' => $user->id,
            'status'            => $newStatus,
            'resolved_at'       => $newStatus === SupportTicket::STATUS_RESOLVED ? now() : null,
            'closed_at'         => $newStatus === SupportTicket::STATUS_CLOSED ? now() : null,
        ]);

        app(\App\Services\DiscordTicketService::class)->notifyStatusChange($ticket->fresh());

        return $this->embedReply([
            'title'       => '✅ Status atualizado',
            'description' => "Ticket **{$ticketNumber}** → **{$ticket->statusLabel()}**.",
            'color'       => 0x22C55E,
        ], ephemeral: true);
    }

    public function linkedRoleVerify(DiscordService $discordService, HbAppUpdateService $hbAppUpdateService)
    {
        if (!Auth::check()) {
            session(['url.intended' => route('discord.linked-role.verify')]);
            return redirect()->route('login');
        }

        $user = Auth::user();
        $discordLinked = trim((string) data_get($user, 'discord_id')) !== '';
        $discordConfigured = $discordService->isConfigured();

        $isBetaEligible = (bool) data_get($user, 'is_beta', false);
        if (!$isBetaEligible) {
            $isBetaEligible = $hbAppUpdateService->isBetaEligible($user, '');
        }
        $isPremiumEligible = $user->hasReachedAnnualSupport();

        $status = [
            'in_guild' => null,
            'has_beta_role' => null,
            'has_premium_role' => null,
            'error' => null,
        ];

        if ($discordConfigured && $discordLinked) {
            try {
                $member = $discordService->fetchMember($user);
                $roleIds = is_array($member) ? array_map('strval', (array) data_get($member, 'roles', [])) : [];
                $betaRoleId = trim((string) config('services.discord.roles.beta_testers'));
                $premiumRoleId = trim((string) config('services.discord.roles.premium'));

                $status['in_guild'] = is_array($member);
                if ($betaRoleId !== '') {
                    $status['has_beta_role'] = in_array($betaRoleId, $roleIds, true);
                }
                if ($premiumRoleId !== '') {
                    $status['has_premium_role'] = in_array($premiumRoleId, $roleIds, true);
                }
            } catch (\Throwable $e) {
                $status['error'] = $e->getMessage();
            }
        }

        return view('site.discord-linked-role-verify', [
            'user' => $user,
            'discordLinked' => $discordLinked,
            'discordConfigured' => $discordConfigured,
            'isBetaEligible' => $isBetaEligible,
            'isPremiumEligible' => $isPremiumEligible,
            'status' => $status,
        ]);
    }

    // ─── Helpers ───────────────────────────────────────────

    private function findUserByDiscordId(string $discordId): ?User
    {
        if ($discordId === '') {
            return null;
        }

        return User::query()
            ->where('discord_id', $discordId)
            ->first();
    }

    private function ephemeralReply(string $content): JsonResponse
    {
        return response()->json([
            'type' => 4,
            'data' => [
                'content' => $content,
                'flags' => 64, // EPHEMERAL
            ],
        ]);
    }

    private function embedReply(array $embed, bool $ephemeral = false): JsonResponse
    {
        $data = [
            'embeds' => [$embed],
        ];

        if ($ephemeral) {
            $data['flags'] = 64;
        }

        return response()->json([
            'type' => 4,
            'data' => $data,
        ]);
    }

    private function verifyDiscordSignature(string $publicKey, string $signature, string $timestamp, string $body): bool
    {
        if ($publicKey === '' || $signature === '' || $timestamp === '' || $body === '') {
            return false;
        }

        if (!ctype_xdigit($publicKey) || !ctype_xdigit($signature)) {
            return false;
        }

        $publicKeyBin = @hex2bin($publicKey);
        $signatureBin = @hex2bin($signature);
        if ($publicKeyBin === false || $signatureBin === false) {
            return false;
        }

        return sodium_crypto_sign_verify_detached(
            $signatureBin,
            $timestamp . $body,
            $publicKeyBin
        );
    }
}
