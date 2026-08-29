<?php

namespace App\Console\Commands;

use App\Jobs\SyncDiscordRolesJob;
use App\Models\User;
use App\Services\DiscordService;
use Illuminate\Console\Command;

class DiscordSyncRolesCommand extends Command
{
    protected $signature = 'discord:sync-roles
        {--user= : ID do usuário específico}
        {--chunk=100 : Tamanho do chunk para processamento}
        {--sync : Executa sincronização imediata sem fila}';

    protected $description = 'Sincroniza TODOS os cargos Discord (beta, premium, badges) para usuários com conta Discord conectada.';

    public function handle(DiscordService $discordService): int
    {
        if (!$discordService->isConfigured()) {
            $this->error('Discord não está configurado (DISCORD_BOT_TOKEN / DISCORD_GUILD_ID).');
            return self::INVALID;
        }

        $chunk = max(10, min(1000, (int) $this->option('chunk')));
        $userId = (int) $this->option('user');
        $runSync = (bool) $this->option('sync');
        $scheduled = 0;

        $query = User::query()
            ->select('id')
            ->whereNotNull('discord_id')
            ->whereRaw("TRIM(discord_id) <> ''")
            ->orderBy('id');

        if ($userId > 0) {
            $query->where('id', $userId);
        }

        $query->chunkById($chunk, function ($users) use (&$scheduled, $runSync) {
            foreach ($users as $user) {
                $scheduled++;

                if ($runSync) {
                    SyncDiscordRolesJob::dispatchSync((int) $user->id);
                    continue;
                }

                SyncDiscordRolesJob::dispatch((int) $user->id);
            }
        });

        if ($scheduled === 0) {
            $this->warn('Nenhum usuário elegível encontrado para sincronização.');
            return self::SUCCESS;
        }

        if ($runSync) {
            $this->info("Sincronização concluída para {$scheduled} usuário(s).");
            return self::SUCCESS;
        }

        $this->info("Jobs de sincronização enfileirados para {$scheduled} usuário(s).");

        return self::SUCCESS;
    }
}
