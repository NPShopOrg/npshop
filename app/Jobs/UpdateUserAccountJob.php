<?php

namespace App\Jobs;

use App\Models\User;
use App\Services\UserBadgeService;
use App\Services\UserProfileBadgeService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;

class UpdateUserAccountJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, Concerns\JobProgress;

    public int $tries = 2;
    public int $timeout = 120;

    public function __construct(
        public string $jobId,
        public int $initiatorId,
        public int $targetUserId,
        public array $payload
    ) {
    }

    public function handle(): void
    {
        $this->initProgress($this->jobId, 4, 'running', $this->initiatorId);

        try {
            $this->updateProgress($this->jobId, [
                'processed' => 1,
                'current' => 'Validando usuário alvo...',
            ]);

            $user = User::findOrFail($this->targetUserId);

            $this->updateProgress($this->jobId, [
                'processed' => 2,
                'current' => 'Aplicando dados da conta...',
            ]);

            $user->name = (string) ($this->payload['name'] ?? $user->name);
            $user->username = (string) ($this->payload['username'] ?? $user->username);
            $user->email = (string) ($this->payload['email'] ?? $user->email);
            $user->type = trim((string) ($this->payload['type'] ?? '')) ?: $user->type;
            $user->title = trim((string) ($this->payload['title'] ?? '')) ?: null;
            $user->phone = trim((string) ($this->payload['phone'] ?? '')) ?: null;
            $user->lang = trim((string) ($this->payload['lang'] ?? '')) ?: $user->lang;

            if (array_key_exists('plan', $this->payload)) {
                $user->plan = $this->payload['plan'];
            }

            $user->plan_expire_date = $this->payload['plan_expire_date'] ?? null;
            $incomingReferralCode = trim((string) ($this->payload['referral_code'] ?? ''));
            if ($incomingReferralCode !== '') {
                $user->referral_code = strtoupper($incomingReferralCode);
            } elseif (array_key_exists('referral_code', $this->payload)) {
                $user->referral_code = null;
            }
            $user->referred_by_user_id = $this->payload['referred_by_user_id'] ?? null;
            $user->premium_grant_lifetime = (bool) ($this->payload['premium_grant_lifetime'] ?? false);
            $user->premium_granted_from = $this->payload['premium_granted_from'] ?? null;
            $user->premium_granted_until = $this->payload['premium_granted_until'] ?? null;
            $user->premium_grant_plan_code = $this->payload['premium_grant_plan_code'] ?? null;
            $user->premium_grant_source = $this->payload['premium_grant_source'] ?? null;
            $user->premium_grant_note = $this->payload['premium_grant_note'] ?? null;
            $user->premium_granted_by = $this->payload['premium_granted_by'] ?? null;
            $user->is_active = (bool) ($this->payload['is_active'] ?? false);
            $user->is_certified = (bool) ($this->payload['is_certified'] ?? false);

            $this->updateProgress($this->jobId, [
                'processed' => 3,
                'current' => 'Persistindo alterações...',
            ]);

            $user->save();
            Cache::forget("user:{$user->id}:supporter_status");
            Cache::forget("user:{$user->id}:supporter_until");
            app(UserProfileBadgeService::class)->sync($user, (string) ($this->payload['type'] ?? ''));
            app(UserBadgeService::class)->syncForUser($user);

            $this->finishProgress($this->jobId, [
                'processed' => 4,
                'ok' => 1,
                'err' => 0,
                'current' => 'Conta atualizada com sucesso.',
            ]);
        } catch (\Throwable $e) {
            $this->failProgress($this->jobId, $e);
            throw $e;
        }
    }
}
