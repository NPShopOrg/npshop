<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Game;
use App\Services\GameMirrorService;
use App\Services\Storage\FileExistenceService;
use App\Services\Storage\GoogleDriveProvider;
use App\Services\Storage\OneDriveProvider;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Log;

class CheckStorageFiles extends Command
{
    protected $signature = 'storage:check
        {--game= : Verifica apenas um jogo específico}
        {--limit=25 : Quantos jogos por lote (chunk)}
        {--write-status : Permite atualizar status (missing/no_access) no banco}';

    protected $description = 'Verifica se arquivos ainda existem no Google Drive / OneDrive';
    private bool $writeStatus = false;

    public function handle(
        FileExistenceService $checker,
        GoogleDriveProvider $google,
        OneDriveProvider $onedrive,
        GameMirrorService $mirrors
    ): int {

        /* Evita FD exhaustion */
        if (App::runningInConsole()) {
            config([
                'cache.default'   => 'array',
                'logging.default' => 'stderr',
            ]);
        }

        $gameId = $this->option('game');
        $limit  = max(1, (int) $this->option('limit'));
        $this->writeStatus = (bool) $this->option('write-status');

        $query = Game::query()
            ->where('status', 'active')
            ->orderBy('id');

        if ($gameId) {
            $query->where('id', $gameId);
        }

        $totalChecked = 0;
        $totalOk = 0;
        $totalMissing = 0;
        $totalNoAccess = 0;
        $totalSystemErrors = 0;
        $totalUnknownErrors = 0;
        $totalProviderUnknown = 0;
        $totalOwnerMissing = 0;

        $query->chunkById($limit, function ($games) use (
            &$totalChecked,
            &$totalOk,
            &$totalMissing,
            &$totalNoAccess,
            &$totalSystemErrors,
            &$totalUnknownErrors,
            &$totalProviderUnknown,
            &$totalOwnerMissing,
            $checker,
            $google,
            $onedrive,
            $mirrors
        ) {

            $this->info("Verificando lote de {$games->count()} jogo(s)...");

            foreach ($games as $game) {
                $totalChecked++;

                $provider = match ($game->storage_provider) {
                    'onedrive' => $onedrive,
                    'google', null => $google,
                    default => null,
                };

                if (!$provider) {
                    $totalProviderUnknown++;
                    $this->warn("Game {$game->id}: provider desconhecido");
                    continue;
                }

                $owner = $game->user;

                if (!$owner) {
                    $totalOwnerMissing++;
                    $this->warn("Game {$game->id}: owner não encontrado");
                    continue;
                }

                $this->line("→ Game {$game->id}: {$game->filename}");

                try {
                    // Garante token válido do DONO do arquivo antes da verificação.
                    if (method_exists($provider, 'ensureBearer')) {
                        $provider->ensureBearer($owner);
                    }

                    $exists = $checker->exists($provider, $owner, $game, 'game');

                    if (!$exists) {
                        $totalMissing++;
                        $this->markGameStatus($game, 'missing');
                        $fallback = $mirrors->hasActiveMirror($game)
                            ? ' (mirror ativo disponível para fallback)'
                            : '';
                        $suffix = $this->writeStatus
                            ? 'marcado como missing'
                            : 'sem alterar status';
                        $this->error("   ✖ Arquivo inexistente → {$suffix}{$fallback}");
                        continue;
                    }

                    $totalOk++;
                    $this->info("   ✔ OK");

                } catch (\Throwable $e) {

                    $type = $this->classifyError($e);

                    switch ($type) {

                        case 'system':
                            $totalSystemErrors++;
                            $this->warn("   ⚠ Erro sistêmico ignorado");
                            usleep(400_000);
                            continue 2;

                        case 'auth':
                            $this->warn("   ↺ Token inválido → tentando refresh");

                            if (method_exists($provider, 'refreshToken')
                                && $provider->refreshToken($owner)) {

                                usleep(300_000);

                                try {
                                    if (method_exists($provider, 'ensureBearer')) {
                                        $provider->ensureBearer($owner);
                                    }
                                    if ($checker->exists($provider, $owner, $game, 'game')) {
                                        $this->info("   ✔ OK após refresh");
                                        continue 2;
                                    }
                                } catch (\Throwable) {
                                }
                            }

                            $totalNoAccess++;
                            $this->markGameStatus($game, 'no_access');
                            $suffix = $this->writeStatus
                                ? 'status no_access aplicado'
                                : 'sem alterar status';
                            $this->error("   ✖ Sem acesso ao arquivo → {$suffix}");
                            continue 2;

                        case 'missing':
                            $totalMissing++;
                            $this->markGameStatus($game, 'missing');
                            $fallback = $mirrors->hasActiveMirror($game)
                                ? ' (mirror ativo disponível para fallback)'
                                : '';
                            $suffix = $this->writeStatus
                                ? 'marcado como missing'
                                : 'sem alterar status';
                            $this->error("   ✖ Arquivo inexistente → {$suffix}{$fallback}");
                            continue 2;

                        default:
                            $totalUnknownErrors++;
                            $summary = $this->summarizeException($e);
                            $this->warn("   ⚠ Erro desconhecido ignorado ({$summary})");
                            Log::warning('storage:check unknown error', [
                                'game_id' => $game->id,
                                'user_id' => $game->user_id,
                                'titleid' => $game->titleid,
                                'filename' => $game->filename,
                                'provider' => $game->storage_provider,
                                'owner_id' => $owner->id,
                                'exception_class' => get_class($e),
                                'exception_message' => $e->getMessage(),
                            ]);
                            continue 2;
                    }
                }

                usleep(150_000); // throttle
            }

            gc_collect_cycles(); // libera memória / FD
            sleep(1); // pausa entre chunks
        });

        $this->info("Verificação concluída. Total verificado: {$totalChecked}");
        $this->line("Resumo:");
        $this->line(" - OK: {$totalOk}");
        $this->line(" - Missing: {$totalMissing}");
        $this->line(" - No access: {$totalNoAccess}");
        $this->line(" - Erro sistêmico ignorado: {$totalSystemErrors}");
        $this->line(" - Erro desconhecido ignorado: {$totalUnknownErrors}");
        $this->line(" - Provider desconhecido: {$totalProviderUnknown}");
        $this->line(" - Owner não encontrado: {$totalOwnerMissing}");
        return self::SUCCESS;
    }

    /* =========================
       Marca somente o game atual (sem propagar para mirrors/cópias)
       ========================= */
    private function markGameStatus(Game $game, string $reason): void
    {
        if (!$this->writeStatus) {
            return;
        }

        // status é IMUTÁVEL (guard em Game::booted): mudá-lo aqui lançava LogicException
        // e derrubava o comando. O switch reversível de visibilidade é is_active — mesmo
        // mecanismo do B2ReconcileGamesCommand. missing/no_access => esconde do catálogo.
        // O save() dispara o observer e invalida o cache do catálogo automaticamente.
        if ((int) $game->is_active === 0) {
            return; // já escondido
        }

        $game->is_active = 0;
        $game->updated_at = now();
        $game->save();

        Log::info('storage:check hid broken game', [
            'game_id' => $game->id,
            'titleid' => $game->titleid,
            'reason'  => $reason,
        ]);
    }

    /* =========================
       Classificação de erro
       ========================= */
    private function classifyError(\Throwable $e): string
    {
        $msg = strtolower($e->getMessage());

        if (str_contains($msg, 'too many open files')
            || str_contains($msg, 'failed to open stream')
            || str_contains($msg, 'include(')
            || str_contains($msg, 'file_put_contents')) {
            return 'system';
        }

        if (str_contains($msg, 'invalid token')
            || str_contains($msg, '401')
            || str_contains($msg, 'unauthorized')
            || str_contains($msg, 'forbidden')
            || str_contains($msg, '403')) {
            return 'auth';
        }

        if (str_contains($msg, '404')
            || str_contains($msg, 'not found')
            || str_contains($msg, 'file not found')) {
            return 'missing';
        }

        return 'unknown';
    }

    private function summarizeException(\Throwable $e): string
    {
        $class = class_basename($e);
        $msg = trim((string)$e->getMessage());
        if ($msg === '') {
            return $class;
        }

        $msg = preg_replace('/\s+/', ' ', $msg) ?: $msg;
        if (strlen($msg) > 120) {
            $msg = substr($msg, 0, 117) . '...';
        }

        return "{$class}: {$msg}";
    }
}
