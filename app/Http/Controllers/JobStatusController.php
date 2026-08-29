<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class JobStatusController extends Controller
{
    private const WATCHDOG_MINUTES = 12;

    private function ensureJobOwnership(array $state): bool
    {
        // Backward compatibility: jobs antigos podem ter apenas user_id.
        $ownerId = (int)($state['owner_id'] ?? ($state['user_id'] ?? 0));
        if ($ownerId <= 0) {
            return false;
        }

        return (int)auth()->id() === $ownerId;
    }

    public function show(string $jobId)
    {
        $key = "npshop:job:{$jobId}";

        if (!Cache::has($key)) {
            return response()->json([
                'status' => 'not_found',
                'message' => 'Job não encontrado (expirado ou inexistente).',
            ], 404);
        }

        $state = Cache::get($key, []);

        if (!$this->ensureJobOwnership($state)) {
            return response()->json([
                'message' => 'Você não tem permissão para acessar este job.',
            ], 403);
        }

        $state = $this->applyWatchdogIfStale($jobId, $state);
        $state = $this->normalizeState($state);

        return response()->json($state);
    }

    public function active(Request $request)
    {
        $connectionName = (string) config('cache.stores.redis.connection', 'cache');
        $prefix = Cache::getStore()->getPrefix();
        $keys = Redis::connection($connectionName)->keys($prefix . 'npshop:job:*');

        $bestJobId = null;
        $bestState = null;
        $bestTs = null;

        foreach ($keys as $redisKey) {
            $jobId = Str::after((string) $redisKey, $prefix . 'npshop:job:');
            if ($jobId === '' || $jobId === (string) $redisKey) {
                continue;
            }

            $state = Cache::get("npshop:job:{$jobId}", []);
            if (!is_array($state) || !$this->ensureJobOwnership($state)) {
                continue;
            }

            $state = $this->applyWatchdogIfStale($jobId, $state);
            $status = strtolower((string) ($state['status'] ?? ''));
            if (!in_array($status, ['running', 'queued', 'pending', 'syncing'], true)) {
                continue;
            }

            $tsRaw = (string) ($state['heartbeat_at'] ?? $state['started_at'] ?? '');
            try {
                $ts = $tsRaw !== '' ? Carbon::parse($tsRaw) : null;
            } catch (\Throwable) {
                $ts = null;
            }

            if ($bestTs === null || ($ts && $ts->greaterThan($bestTs))) {
                $bestTs = $ts;
                $bestJobId = $jobId;
                $bestState = $state;
            }
        }

        if ($bestJobId === null || !is_array($bestState)) {
            return response()->json([
                'status' => 'not_found',
                'message' => 'Nenhum job ativo para este usuário.',
            ], 404);
        }

        $bestState = $this->normalizeState($bestState);

        return response()->json(array_merge($bestState, [
            'job_id' => $bestJobId,
        ]));
    }

    private function normalizeState(array $state): array
    {
        $processed = (int) ($state['processed'] ?? 0);
        $ok = (int) ($state['ok'] ?? 0);
        $skip = (int) ($state['skip'] ?? 0);
        $err = (int) ($state['err'] ?? 0);
        $total = (int) ($state['total'] ?? 0);
        if ($total <= 0) {
            $total = max($processed, $ok + $skip + $err);
        }

        $state['status'] = (string) ($state['status'] ?? 'queued');
        $state['title'] = (string) ($state['title'] ?? ($state['operation_label'] ?? 'Job em andamento'));
        $state['processed'] = $processed;
        $state['ok'] = $ok;
        $state['skip'] = $skip;
        $state['err'] = $err;
        $state['total'] = $total;
        $state['current'] = (string) ($state['current'] ?? '-');
        $state['logs'] = is_array($state['logs'] ?? null) ? $state['logs'] : [];
        $state['errors'] = is_array($state['errors'] ?? null) ? $state['errors'] : [];

        return $state;
    }

    private function applyWatchdogIfStale(string $jobId, array $state): array
    {
        $status = strtolower((string) ($state['status'] ?? ''));
        $operation = strtolower((string) ($state['operation'] ?? ''));
        if ($status !== 'running' || !in_array($operation, ['import_b2', 'import_b2_real', 'import_b2_children'], true)) {
            return $state;
        }

        $heartbeatRaw = (string) ($state['heartbeat_at'] ?? $state['started_at'] ?? '');
        if ($heartbeatRaw === '') {
            return $state;
        }

        try {
            $heartbeat = Carbon::parse($heartbeatRaw);
        } catch (\Throwable) {
            return $state;
        }

        if ($heartbeat->greaterThanOrEqualTo(now()->subMinutes(self::WATCHDOG_MINUTES))) {
            return $state;
        }

        $state['status'] = 'failed';
        $state['finished_at'] = now()->toIso8601String();
        $state['current'] = 'Job marcado como falha automaticamente (watchdog: sem heartbeat).';
        $logs = is_array($state['logs'] ?? null) ? $state['logs'] : [];
        $logs[] = sprintf(
            'ERRO: watchdog encerrou o job por inatividade (%d min sem heartbeat).',
            self::WATCHDOG_MINUTES
        );
        $state['logs'] = array_slice($logs, -20);

        Cache::put("npshop:job:{$jobId}", $state, now()->addHours(6));

        return $state;
    }
    public function cancel(string $jobId)
    {
        $key = "npshop:job:{$jobId}";

        if (!Cache::has($key)) {
            return response()->json([
                'message' => 'Job não encontrado'
            ], 404);
        }

        $state = Cache::get($key, []);
        if (!$this->ensureJobOwnership($state)) {
            return response()->json([
                'message' => 'Você não tem permissão para cancelar este job.',
            ], 403);
        }

        $state['status'] = 'canceled';
        $state['canceled_at'] = now()->toIso8601String();

        Cache::put($key, $state, now()->addHours(2));

        analytics()->track('job_cancelled', ['job_id' => $jobId]);

        return response()->json([
            'message' => 'Job cancelado'
        ]);
    }
}
