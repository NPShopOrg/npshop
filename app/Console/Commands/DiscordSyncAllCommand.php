<?php

namespace App\Console\Commands;

use App\Jobs\SyncDiscordRolesJob;
use App\Models\User;
use App\Services\DiscordService;
use Illuminate\Console\Command;

class DiscordSyncAllCommand extends Command
{
    protected $signature = 'discord:sync-all
        {--chunk=100 : Tamanho do chunk para processamento}
        {--sync : Executa sincronização imediata sem fila}';

    protected $description = 'Sincroniza cargos Discord para todos os usuários com discord_id.';

    public function handle(DiscordService $discordService): int
    {
        if (!$discordService->isConfigured()) {
            $this->error('Discord não está configurado (DISCORD_BOT_TOKEN / DISCORD_GUILD_ID).');
            return self::INVALID;
        }

        $chunk = max(10, min(1000, (int) $this->option('chunk')));
        $runSync = (bool) $this->option('sync');
        $scheduled = 0;

        User::query()
            ->select('id')
            ->whereNotNull('discord_id')
            ->whereRaw("TRIM(discord_id) <> ''")
            ->orderBy('id')
            ->chunkById($chunk, function ($users) use (&$scheduled, $runSync) {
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

        $this->info($runSync
            ? "Sincronização concluída para {$scheduled} usuário(s)."
            : "Jobs de sincronização enfileirados para {$scheduled} usuário(s).");

        return self::SUCCESS;
    }
}
