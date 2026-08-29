<?php

namespace App\Console\Commands;

use App\Models\DeviceError;
use App\Models\UserPushNotification;
use App\Services\DeviceAuth;
use Illuminate\Console\Command;

class NotifyOutdatedAppUsersCommand extends Command
{
    protected $signature = 'devices:notify-outdated-app
        {--hours=24 : Janela em horas}
        {--dry-run : Apenas simula sem gravar notificações}';

    protected $description = 'Notifica usuários com erro app_version_not_supported para atualizar o app.';

    public function handle(): int
    {
        $hours = max(1, min(720, (int) $this->option('hours')));
        $dryRun = (bool) $this->option('dry-run');
        $since = now()->subHours($hours);
        $minVersion = DeviceAuth::minimumSupportedAppVersion() ?: '2.5.1';

        $userIds = DeviceError::query()
            ->where('created_at', '>=', $since)
            ->where('code', 'app_version_not_supported')
            ->whereNotNull('user_id')
            ->distinct()
            ->pluck('user_id')
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->values();

        $count = $userIds->count();
        if ($count === 0) {
            $this->info("Nenhum usuário encontrado com app_version_not_supported nas últimas {$hours}h.");
            return self::SUCCESS;
        }

        $this->info("Usuários alvo: {$count} (janela {$hours}h)");
        if ($dryRun) {
            $this->line('Dry-run ativo: nenhuma notificação criada.');
            return self::SUCCESS;
        }

        $now = now();
        $expires = $now->copy()->addDays(7);
        $rows = [];
        foreach ($userIds as $userId) {
            $rows[] = [
                'user_id' => $userId,
                'created_by' => 0,
                'type' => 'system',
                'title' => 'Atualize seu app NPShop',
                'message' => sprintf('Detectamos versão desatualizada no console. Atualize o app para %s ou superior para normalizar downloads.', $minVersion),
                'action_url' => route('tutorials.switch.app', [], false),
                'payload' => json_encode([
                    'reason' => 'app_version_not_supported',
                    'min_version' => $minVersion,
                ], JSON_UNESCAPED_UNICODE),
                'is_read' => false,
                'read_at' => null,
                'expires_at' => $expires,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        UserPushNotification::query()->insert($rows);
        $this->info("Notificações criadas: {$count}");

        return self::SUCCESS;
    }
}
