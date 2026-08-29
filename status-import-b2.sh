#!/usr/bin/env bash
set -euo pipefail

cd /var/www/npshop

if command -v rg >/dev/null 2>&1; then
  FIND_CMD="rg"
else
  FIND_CMD="grep -E"
fi

echo "=== $(date '+%Y-%m-%d %H:%M:%S %Z') ==="
echo

echo "[DB]"
php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make("Illuminate\\Contracts\\Console\\Kernel")->bootstrap(); $db=\Illuminate\Support\Facades\DB::connection(); echo "games=".$db->table("games")->count().PHP_EOL; echo "updates=".$db->table("game_updates")->count().PHP_EOL; echo "dlcs=".$db->table("game_dlcs")->count().PHP_EOL; echo "shares=".$db->table("game_shares")->count().PHP_EOL;'

echo
echo "[Workers high]"
supervisorctl status npshop-high:* || true

echo
echo "[Queue high length]"
redis-cli LLEN queues:high || true

echo
echo "[Scan lock]"
redis-cli EXISTS 'npshop_database_npshop_cache_:laravel-queue-overlap:App\Jobs\ScanB2StorageJob:scan-b2-storage:user:15906' || true

echo
echo "[Status scan B2]"
LOG_FILE="storage/logs/laravel-$(date +%F).log"
if [ -f "$LOG_FILE" ]; then
  LAST_PROGRESS="$(eval "$FIND_CMD -i 'ScanB2 progress' \"$LOG_FILE\"" | tail -n 1 || true)"
  LAST_FLUSH="$(eval "$FIND_CMD -i 'ScanB2 flush' \"$LOG_FILE\"" | tail -n 1 || true)"
  LAST_FINISH="$(eval "$FIND_CMD -i 'ScanB2 v3 finished' \"$LOG_FILE\"" | tail -n 1 || true)"
  LAST_TIMEOUT="$(eval "$FIND_CMD -i 'ScanB2StorageJob.*FAIL|App\\\\Jobs\\\\ScanB2StorageJob has been attempted too many times' \"$LOG_FILE\"" | tail -n 1 || true)"
  LAST_RUNNING="$(eval "$FIND_CMD -i 'ScanB2StorageJob .*RUNNING' storage/logs/high_00.log storage/logs/high_01.log" | tail -n 1 || true)"
  LAST_PROGRESS_TS="$(echo "$LAST_PROGRESS" | sed -n 's/^\[\([^]]*\)\].*/\1/p')"
  LAST_PROGRESS_JSON="$(echo "$LAST_PROGRESS" | sed -n 's/.*ScanB2 progress //p')"

  echo "last_running: ${LAST_RUNNING:-n/a}"
  echo "last_progress: ${LAST_PROGRESS:-n/a}"
  echo "last_flush: ${LAST_FLUSH:-n/a}"
  echo "last_finish: ${LAST_FINISH:-n/a}"
  echo "last_timeout_or_fail: ${LAST_TIMEOUT:-n/a}"

  if [ -n "${LAST_PROGRESS_TS}" ]; then
    NOW_EPOCH="$(date +%s)"
    PROGRESS_EPOCH="$(date -d "$LAST_PROGRESS_TS" +%s 2>/dev/null || echo 0)"
    if [ "$PROGRESS_EPOCH" -gt 0 ]; then
      AGE_SEC=$((NOW_EPOCH - PROGRESS_EPOCH))
      echo "progress_age_sec: ${AGE_SEC}"
    fi
  fi

  if [ -n "${LAST_PROGRESS_JSON}" ]; then
    echo "progress_counters: ${LAST_PROGRESS_JSON}"
    PROCESSED_FILES="$(echo "$LAST_PROGRESS_JSON" | sed -n 's/.*"processed":\([0-9]\+\).*/\1/p')"
    PROGRESS_OK="$(echo "$LAST_PROGRESS_JSON" | sed -n 's/.*"ok":\([0-9]\+\).*/\1/p')"
    PROGRESS_SKIP="$(echo "$LAST_PROGRESS_JSON" | sed -n 's/.*"skip":\([0-9]\+\).*/\1/p')"
    PROGRESS_ERR="$(echo "$LAST_PROGRESS_JSON" | sed -n 's/.*"err":\([0-9]\+\).*/\1/p')"
    [ -n "${PROCESSED_FILES}" ] && echo "processed_files: ${PROCESSED_FILES}"
    [ -n "${PROGRESS_OK}" ] && echo "processed_ok: ${PROGRESS_OK}"
    [ -n "${PROGRESS_SKIP}" ] && echo "processed_skip: ${PROGRESS_SKIP}"
    [ -n "${PROGRESS_ERR}" ] && echo "processed_err: ${PROGRESS_ERR}"
  fi

  echo "base_games_site: $(php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make("Illuminate\\Contracts\\Console\\Kernel")->bootstrap(); echo (int) \App\Models\Game::query()->where("storage_provider","b2")->count();')"
  echo "updates_total: $(php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make("Illuminate\\Contracts\\Console\\Kernel")->bootstrap(); echo (int) \App\Models\GameUpdate::query()->where("storage_provider","b2")->count();')"
  echo "dlcs_total: $(php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make("Illuminate\\Contracts\\Console\\Kernel")->bootstrap(); echo (int) \App\Models\GameDlc::query()->where("storage_provider","b2")->count();')"

  echo
  echo "[Últimas linhas relevantes]"
  eval "$FIND_CMD -i 'ScanB2 progress|ScanB2 flush|ScanB2 v3 finished|ScanB2StorageJob|MaxAttemptsExceededException' \"$LOG_FILE\"" | tail -n 25 || true
else
  echo "log do dia não encontrado"
fi
