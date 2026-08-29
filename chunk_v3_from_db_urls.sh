#!/usr/bin/env bash
set -u

LIST="${1:-storage/app/chunk_v3_sources.tsv}"

LOG="storage/logs/chunk-v3/batch.log"
OK="storage/logs/chunk-v3/ok.tsv"
FAIL="storage/logs/chunk-v3/failed.tsv"

mkdir -p storage/logs/chunk-v3

while IFS=$'\t' read -r db_type db_titleid label url; do
    [ -z "${url:-}" ] && continue

    safe_label="$(basename "${label%%\?*}")"
    [ -z "$safe_label" ] && safe_label="${db_titleid}-${db_type}.nsp"

    echo "" | tee -a "$LOG"
    echo "==================================================" | tee -a "$LOG"
    echo "Tipo DB: $db_type" | tee -a "$LOG"
    echo "Title DB: $db_titleid" | tee -a "$LOG"
    echo "Label: $safe_label" | tee -a "$LOG"
    echo "URL: $url" | tee -a "$LOG"
    echo "Início: $(date)" | tee -a "$LOG"

    php8.3 artisan npshop:chunk-game-v3 "$safe_label" \
        --source-url="$url" \
        --upload 2>&1 | tee -a "$LOG"

    code=${PIPESTATUS[0]}

    if [ "$code" -eq 0 ]; then
        echo -e "${db_type}\t${db_titleid}\t${safe_label}\t${url}" >> "$OK"
        echo "OK: $safe_label" | tee -a "$LOG"
    else
        echo -e "${db_type}\t${db_titleid}\t${safe_label}\t${url}" >> "$FAIL"
        echo "FAIL [$code]: $safe_label" | tee -a "$LOG"
    fi

    echo "Fim: $(date)" | tee -a "$LOG"
done < "$LIST"
