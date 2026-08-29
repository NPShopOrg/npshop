<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class DiscordRegisterCommandsCommand extends Command
{
    protected $signature = 'discord:register-commands
        {--delete : Remove todos os comandos registrados antes de re-registrar}';

    protected $description = 'Registra os slash commands da NPShop na aplicação Discord.';

    private const API_BASE = 'https://discord.com/api/v10';

    public function handle(): int
    {
        $botToken = trim((string) config('services.discord.bot_token'));
        $appId = trim((string) config('services.discord.client_id'));

        if ($botToken === '' || $appId === '') {
            $this->error('DISCORD_BOT_TOKEN e DISCORD_CLIENT_ID são obrigatórios.');
            return self::INVALID;
        }

        $headers = [
            'Authorization' => "Bot {$botToken}",
        ];

        if ($this->option('delete')) {
            $this->info('Removendo comandos existentes...');
            $existing = Http::withHeaders($headers)
                ->get(self::API_BASE . "/applications/{$appId}/commands")
                ->json();

            if (is_array($existing)) {
                foreach ($existing as $cmd) {
                    $cmdId = $cmd['id'] ?? '';
                    $cmdName = $cmd['name'] ?? '?';
                    Http::withHeaders($headers)
                        ->delete(self::API_BASE . "/applications/{$appId}/commands/{$cmdId}");
                    $this->line("  Removido: /{$cmdName} ({$cmdId})");
                }
            }
        }

        $commands = [
            [
                'name' => 'verificar',
                'description' => 'Verifica o status da sua conta NPShop (premium, beta, badges).',
                'type' => 1, // CHAT_INPUT
            ],
            [
                'name' => 'biblioteca',
                'description' => 'Mostra estatísticas da sua biblioteca NPShop (jogos, saves, consoles).',
                'type' => 1,
            ],
            [
                'name' => 'badges',
                'description' => 'Lista todas as badges que você desbloqueou na NPShop.',
                'type' => 1,
            ],
            [
                'name'        => 'doar',
                'description' => 'Mostra o link de doação e seu status de apoio à NPShop.',
                'type'        => 1,
            ],
            [
                'name' => 'ticket',
                'description' => 'Gerencia tickets de suporte da NPShop.',
                'type' => 1,
                'options' => [
                    [
                        'name' => 'listar',
                        'description' => 'Lista seus tickets abertos.',
                        'type' => 1, // SUB_COMMAND
                    ],
                    [
                        'name' => 'abrir',
                        'description' => 'Abre um novo ticket de suporte.',
                        'type' => 1,
                        'options' => [
                            ['name' => 'assunto', 'description' => 'Assunto do ticket', 'type' => 3, 'required' => true],
                            ['name' => 'mensagem', 'description' => 'Descrição do problema', 'type' => 3, 'required' => true],
                        ],
                    ],
                    [
                        'name' => 'responder',
                        'description' => 'Responde a um ticket existente. Admins podem responder qualquer ticket como suporte.',
                        'type' => 1,
                        'options' => [
                            ['name' => 'ticket', 'description' => 'Número do ticket (ex: SUP-XXXXXXXX)', 'type' => 3, 'required' => true],
                            ['name' => 'mensagem', 'description' => 'Sua resposta', 'type' => 3, 'required' => true],
                        ],
                    ],
                    [
                        'name' => 'status',
                        'description' => '[Admin] Altera o status de um ticket.',
                        'type' => 1,
                        'options' => [
                            ['name' => 'ticket', 'description' => 'Número do ticket (ex: SUP-XXXXXXXX)', 'type' => 3, 'required' => true],
                            [
                                'name' => 'status',
                                'description' => 'Novo status',
                                'type' => 3,
                                'required' => true,
                                'choices' => [
                                    ['name' => 'Aguardando suporte', 'value' => 'pending_support'],
                                    ['name' => 'Aguardando usuário', 'value' => 'pending_user'],
                                    ['name' => 'Resolvido',          'value' => 'resolved'],
                                    ['name' => 'Fechado',            'value' => 'closed'],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];

        $this->info('Registrando comandos...');

        foreach ($commands as $cmd) {
            $response = Http::withHeaders($headers)
                ->post(self::API_BASE . "/applications/{$appId}/commands", $cmd);

            if ($response->successful()) {
                $this->info("  ✅ /{$cmd['name']} registrado com sucesso.");
            } else {
                $this->error("  ❌ /{$cmd['name']} falhou: {$response->status()} — {$response->body()}");
            }
        }

        $this->newLine();
        $this->info('Concluído. Os comandos podem levar até 1h para aparecer globalmente no Discord.');
        $this->line('Para ativação instantânea no seu servidor, use guild commands (--guild flag em uma futura versão).');

        return self::SUCCESS;
    }
}
