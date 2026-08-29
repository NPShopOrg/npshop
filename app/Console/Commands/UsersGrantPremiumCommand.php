<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\UserBadgeService;
use App\Services\UserProfileBadgeService;
use Illuminate\Console\Command;

class UsersGrantPremiumCommand extends Command
{
    protected $signature = 'users:grant-premium
        {users* : IDs dos usuários}
        {--from= : Data inicial no formato Y-m-d (opcional)}
        {--until= : Data limite no formato Y-m-d}
        {--lifetime : Concessão vitalícia}
        {--plan=toad : Código do plano premium para quota}
        {--source=manual : Fonte da concessão}
        {--note= : Observação interna}';

    protected $description = 'Concede premium manual para usuários específicos.';

    public function handle(): int
    {
        $userIds = collect((array) $this->argument('users'))
            ->map(fn($id) => (int) $id)
            ->filter(fn($id) => $id > 0)
            ->unique()
            ->values();

        if ($userIds->isEmpty()) {
            $this->error('Informe pelo menos um ID válido.');
            return self::INVALID;
        }

        $from = trim((string) $this->option('from'));
        $until = trim((string) $this->option('until'));
        $lifetime = (bool) $this->option('lifetime');
        $plan = trim(strtolower((string) $this->option('plan')));
        $source = trim((string) $this->option('source')) ?: 'manual';
        $note = trim((string) $this->option('note')) ?: null;

        if (!$lifetime && $until === '') {
            $this->error('Use --lifetime ou informe --until=YYYY-MM-DD.');
            return self::INVALID;
        }

        if ($until !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])-[0-3][0-9]$/', $until)) {
            $this->error('Formato inválido para --until. Use YYYY-MM-DD.');
            return self::INVALID;
        }
        if ($from !== '' && !preg_match('/^\d{4}-(0[1-9]|1[0-2])-[0-3][0-9]$/', $from)) {
            $this->error('Formato inválido para --from. Use YYYY-MM-DD.');
            return self::INVALID;
        }
        if (!$lifetime && $from !== '' && $until !== '' && $from > $until) {
            $this->error('A data inicial (--from) deve ser menor ou igual à data final (--until).');
            return self::INVALID;
        }

        $updated = 0;
        foreach ($userIds as $userId) {
            $user = User::query()->find($userId);
            if (!$user) {
                $this->warn("Usuário {$userId} não encontrado.");
                continue;
            }

            $user->premium_grant_lifetime = $lifetime;
            $user->premium_granted_from = $lifetime ? null : ($from !== '' ? $from : null);
            $user->premium_granted_until = $lifetime ? null : $until;
            $user->premium_grant_plan_code = $plan !== '' ? $plan : null;
            $user->premium_grant_source = $source;
            $user->premium_grant_note = $note;
            $user->premium_granted_by = null;
            $user->save();

            app(UserProfileBadgeService::class)->sync($user);
            app(UserBadgeService::class)->syncForUser($user);

            $updated++;
        }

        $this->info("Concessão aplicada em {$updated} usuário(s).");
        return self::SUCCESS;
    }
}
