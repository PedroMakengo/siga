#!/bin/sh
# Corre `cron` no início de cada minuto: emails, lembretes, faltas, vagas e métricas. Um erro não pára as voltas seguintes.
trap 'exit 0' TERM INT
while :; do
    siga cron || true
    segundos=$(date +%s)
    sleep $((60 - segundos % 60)) &
    wait $!
done
