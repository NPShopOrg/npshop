#!/usr/bin/env bash
set -u

DIR="${1:-/var/www/npshop/storage/app/nsps}"
LOG="storage/logs/chunk-v3/batch.log"
OK="storage/logs/chunk-v3/ok.txt"
FAIL="storage/logs/chunk-v3/failed.txt"

echo "Iniciando batch em: $DIR" | tee -a "$LOG"
echo "Data: $(date)" | tee -a "$LOG"

while IFS= read -r -d '' file; do
    echo "" | tee -a "$LOG"
    echo "==================================================" | tee -a "$LOG"
    echo "Processando: $file" | tee -a "$LOG"
    echo "Início: $(date)" | tee -a "$LOG"

    php8.3 artisan npshop:chunk-game-v3 "$file" --upload 2>&1 | tee -a "$LOG"
    code=${PIPESTATUS[0]}

    if [ "$code" -eq 0 ]; then
        echo "OK: $file" | tee -a "$OK" "$LOG"
    else
        echo "FAIL [$code]: $file" | tee -a "$FAIL" "$LOG"
    fi

    echo "Fim: $(date)" | tee -a "$LOG"
done < <(find "$DIR" -type f -iname '*.nsp' -print0)

echo "Batch finalizado: $(date)" | tee -a "$LOG"
