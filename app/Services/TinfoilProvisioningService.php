<?php

namespace App\Services;

use App\Models\TinfoilUser;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TinfoilProvisioningService
{
    /**
     * Cria 1 credencial Tinfoil automática para o usuário premium,
     * caso ainda não exista credencial ativa.
     *
     * @return array<string,mixed>|null
     */
    public function ensureForUser(User $user): ?array
    {
        if (!$user->hasReachedAnnualSupport()) {
            return null;
        }

        $existing = TinfoilUser::query()
            ->where('user_id', (int) $user->id)
            ->where('active', true)
            ->first();

        if ($existing) {
            return null;
        }

        $username = $this->generateUniqueUsernameFor($user);
        $password = $this->generateEasyPassword();

        $created = DB::transaction(function () use ($user, $username, $password) {
            $tinfoilUser = TinfoilUser::create([
                'user_id' => (int) $user->id,
                'username' => $username,
                'password' => Hash::make($password),
                'label' => 'auto-premium',
                'active' => true,
            ]);

            // Mantém compatibilidade com fluxo legado.
            $user->forceFill([
                'tinfoilpassword' => $password,
            ])->saveQuietly();

            return $tinfoilUser;
        });

        return [
            'created' => true,
            'user_id' => (int) $user->id,
            'tinfoil_user_id' => (int) $created->id,
            'username' => $username,
            'password' => $password,
        ];
    }

    /**
     * @return array<string,mixed>|null
     */
    public function ensureForUserId(int $userId): ?array
    {
        if ($userId <= 0) {
            return null;
        }

        $user = User::query()->find($userId);
        if (!$user) {
            return null;
        }

        return $this->ensureForUser($user);
    }

    private function generateUniqueUsernameFor(User $user): string
    {
        $seed = strtolower((string) ($user->username ?: ''));
        if ($seed === '') {
            $seed = strtolower((string) ($user->name ?: ''));
        }
        if ($seed === '') {
            $seed = 'user' . (string) $user->id;
        }

        $base = preg_replace('/[^a-z0-9]/', '', $seed) ?? '';
        $base = substr($base, 0, 8);

        if (strlen($base) < 4) {
            $digits = (string) abs((int) $user->id);
            $base = substr(($base . $digits), 0, 8);
        }
        if (strlen($base) < 4) {
            $base = str_pad($base, 4, '0');
        }

        if (!$this->usernameExists($base)) {
            return $base;
        }

        for ($i = 1; $i <= 9999; $i++) {
            $suffix = (string) $i;
            $prefix = substr($base, 0, max(1, 8 - strlen($suffix)));
            $candidate = $prefix . $suffix;
            if (strlen($candidate) < 4) {
                continue;
            }

            if (!$this->usernameExists($candidate)) {
                return $candidate;
            }
        }

        // fallback extremo
        do {
            $candidate = 'np' . str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } while ($this->usernameExists($candidate));

        return $candidate;
    }

    private function usernameExists(string $username): bool
    {
        return TinfoilUser::query()->where('username', $username)->exists();
    }

    private function generateEasyPassword(): string
    {
        $blocks = ['ba', 'be', 'bi', 'bo', 'bu', 'ca', 'ce', 'ci', 'co', 'cu', 'da', 'de', 'di', 'do', 'du'];
        $left = $blocks[array_rand($blocks)];
        $right = $blocks[array_rand($blocks)];
        $digits = str_pad((string) random_int(0, 99), 2, '0', STR_PAD_LEFT);

        // Ex.: "bace42" (6 chars, alfanumérico, fácil de ditar)
        return substr($left . $right . $digits, 0, 8);
    }
}

