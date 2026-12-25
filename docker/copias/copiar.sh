#!/bin/bash
# Cópia diária da base de dados para /copias. Guarda as últimas COPIAS_DIAS. Com "agora", faz uma cópia e acaba.
set -o pipefail
umask 077

copiar() {
    local ficheiro
    ficheiro="/copias/siga-$(date +%Y%m%d-%H%M%S).sql.gz"
    # A senha vai pelo ambiente, para não aparecer na lista de processos.
    if ! MYSQL_PWD="$DB_SENHA" mysqldump --host="$DB_HOST" --user="$DB_UTILIZADOR" --single-transaction --no-tablespaces \
        --default-character-set=utf8mb4 "$DB_NOME" | gzip > "$ficheiro.parcial"; then
        rm -f "$ficheiro.parcial"
        echo "[copias] ERRO: a copia falhou." >&2
        return 1
    fi
    mv "$ficheiro.parcial" "$ficheiro"
    echo "[copias] Feita: $ficheiro"
    # Só apaga as antigas depois de uma nova ter corrido bem.
    ls -1t /copias/siga-*.sql.gz | tail -n "+$((${COPIAS_DIAS:-14} + 1))" | while read -r antiga; do
        rm -f -- "$antiga"
    done
}

if [ "${1:-}" = agora ]; then
    copiar
    exit
fi

trap 'exit 0' TERM INT
while :; do
    # Cada deploy reinicia isto: só faz outra se a última já tiver quase um dia.
    espera=3600
    ultima=$(ls -1t /copias/siga-*.sql.gz 2>/dev/null | head -n 1)
    if [ -z "$ultima" ] || [ $(($(date +%s) - $(stat -c %Y "$ultima"))) -ge 85000 ]; then
        copiar || espera=600
    fi
    sleep "$espera" &
    wait $!
done
