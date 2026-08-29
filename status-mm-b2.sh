#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
cd "$ROOT_DIR"

printf "[%s] MM->B2 COPY STATUS\n" "$(date '+%Y-%m-%d %H:%M:%S %z')"
printf "Project: %s\n\n" "$ROOT_DIR"

echo "== Workers (supervisor) =="
if command -v supervisorctl >/dev/null 2>&1; then
  supervisorctl status 'npshop-mm-copy:*' || true
else
  echo "supervisorctl não encontrado"
fi

echo
echo "== Worker processes (ps) =="
if ps -eo user,pid,ppid,etimes,cmd | awk '/queue:work redis --queue=mm-copy/ && $0 !~ /awk/ {print}' | sed '/^$/d' | tee /tmp/mm_copy_ps.$$ >/dev/null; then
  if [[ -s /tmp/mm_copy_ps.$$ ]]; then
    cat /tmp/mm_copy_ps.$$
  else
    echo "nenhum processo mm-copy encontrado"
  fi
fi
rm -f /tmp/mm_copy_ps.$$

echo
echo "== Queue counters =="
php artisan tinker --execute='
$queue = "mm-copy";
$pendingDb = \Illuminate\Support\Facades\DB::table("jobs")->where("queue", $queue)->count();
$failedDb = \Illuminate\Support\Facades\Schema::hasTable("failed_jobs")
    ? \Illuminate\Support\Facades\DB::table("failed_jobs")->where("queue", $queue)->count()
    : 0;
$redisConn = (string) config("queue.connections.redis.connection", "default");
$redis = \Illuminate\Support\Facades\Redis::connection($redisConn);
$kPending = "queues:".$queue;
$kReserved = "queues:".$queue.":reserved";
$kDelayed = "queues:".$queue.":delayed";
$pendingRedis = (int) $redis->llen($kPending);
$reservedRedis = (int) $redis->zcard($kReserved);
$delayedRedis = (int) $redis->zcard($kDelayed);
echo "db.jobs.pending=".$pendingDb.PHP_EOL;
echo "redis.pending=".$pendingRedis.PHP_EOL;
echo "redis.reserved=".$reservedRedis.PHP_EOL;
echo "redis.delayed=".$delayedRedis.PHP_EOL;
echo "db.failed=".$failedDb.PHP_EOL;
' || true

echo
echo "== Failure reasons (recent failed_jobs, top 5) =="
php artisan tinker --execute='
$queue = "mm-copy";
$rows = \Illuminate\Support\Facades\DB::table("failed_jobs")
    ->where("queue", $queue)
    ->orderByDesc("id")
    ->limit(300)
    ->pluck("exception");

$counts = [];
foreach ($rows as $raw) {
    $msg = (string)$raw;
    if (preg_match("/[Ee]xception:\\s*([^\\n]+)/", $msg, $m)) {
        $msg = trim($m[1]);
    }
    $msg = preg_replace("/\\s+/", " ", $msg) ?: $msg;
    $msg = mb_substr($msg, 0, 140);
    $counts[$msg] = ($counts[$msg] ?? 0) + 1;
}
arsort($counts);
$top = array_slice($counts, 0, 5, true);
if (empty($top)) {
    echo "sem falhas recentes em failed_jobs".PHP_EOL;
} else {
    foreach ($top as $reason => $count) {
        echo $count."x ".$reason.PHP_EOL;
    }
}
' || true

echo
echo "== Recent MM copy log (tail -n 20) =="
if [[ -f storage/logs/mm-copy.log ]]; then
  tail -n 20 storage/logs/mm-copy.log
else
  echo "storage/logs/mm-copy.log não encontrado"
fi
