<?php

namespace App\Console\Commands;

use App\Models\ConsoleProfileLink;
use App\Models\Profile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Pré-cataloga perfis detectados na telemetria (console_states.accounts) como
 * status=detected — SEM dono e SEM conta Nintendo. A posse (status=linked + nsa)
 * acontece só via código+QR (ProfileLinkService). Aqui é só visibilidade/histórico.
 *
 * Idempotente: nunca sobrescreve um perfil já linked/pending. Seguro re-rodar.
 */
class BackfillProfiles extends Command
{
    protected $signature = 'profiles:backfill {--dry-run : Só conta, não grava}';

    protected $description = 'Cataloga perfis detectados (console_states.accounts) como detected, sem vincular';

    public function handle(): int
    {
        $dry = (bool) $this->option('dry-run');
        $seen = 0;
        $created = 0;
        $links = 0;
        $skippedOwned = 0;
        $dryUids = []; // dedupe de uids no dry-run p/ contagem honesta

        $this->info($dry ? 'DRY-RUN (nada será gravado)' : 'Catalogando perfis detectados…');

        DB::table('console_states')
            ->whereNotNull('device_id')
            ->whereRaw("accounts IS NOT NULL AND accounts NOT IN ('', '[]')")
            ->select('device_id', 'accounts', 'last_seen_at', 'updated_at')
            ->orderBy('id')
            ->chunk(300, function ($rows) use (&$seen, &$created, &$links, &$skippedOwned, $dry) {
                foreach ($rows as $row) {
                    $accounts = json_decode($row->accounts, true);
                    if (!is_array($accounts)) {
                        continue;
                    }

                    $deviceId = strtoupper((string) $row->device_id);
                    $when = $row->last_seen_at ?? $row->updated_at;

                    foreach ($accounts as $acc) {
                        $uid = Profile::normalizeUid($acc['account_uid'] ?? null);
                        if ($uid === null) {
                            continue;
                        }
                        $seen++;
                        $nickname = isset($acc['nickname']) ? mb_substr((string) $acc['nickname'], 0, 64) : null;

                        $profile = Profile::withTrashed()->where('account_uid', $uid)->first();

                        // Nunca mexe num perfil já reivindicado.
                        if ($profile && in_array($profile->status, [Profile::STATUS_LINKED, Profile::STATUS_PENDING], true)) {
                            $skippedOwned++;
                            continue;
                        }

                        if (!$dry) {
                            if (!$profile) {
                                $profile = Profile::create([
                                    'account_uid' => $uid,
                                    'device_id' => $deviceId,
                                    'nickname' => $nickname,
                                    'status' => Profile::STATUS_DETECTED,
                                    'last_seen_at' => $when,
                                ]);
                                $created++;
                            } else {
                                // atualiza metadados do detected
                                $profile->device_id = $deviceId;
                                $profile->nickname = $profile->nickname ?: $nickname;
                                $profile->last_seen_at = $when;
                                $profile->save();
                            }

                            $link = ConsoleProfileLink::firstOrNew([
                                'profile_id' => $profile->id,
                                'device_id' => $deviceId,
                            ]);
                            if (!$link->exists) {
                                $link->first_seen_at = $when;
                                $links++;
                            }
                            $link->is_active = true;
                            $link->last_seen_at = $when;
                            $link->save();
                        } else {
                            // dry-run: conta uid único ainda inexistente
                            if (!$profile && !isset($dryUids[$uid])) {
                                $dryUids[$uid] = true;
                                $created++;
                            }
                        }
                    }
                }
                gc_collect_cycles();
                return true;
            });

        $this->newLine();
        $this->table(
            ['perfis vistos', 'novos detected', 'vínculos console', 'já reivindicados (pulados)'],
            [[$seen, $created, $links, $skippedOwned]]
        );

        return self::SUCCESS;
    }
}
