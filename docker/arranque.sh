#!/bin/sh
# Prepara a base de dados e arranca o site. Corre em todos os deploys: só aplica o que faltar.
set -e
cd /var/www/siga

for nome in APP_URL APP_CHAVE DB_SENHA ADMIN_EMAIL; do
    eval "valor=\${$nome:-}"
    if [ -z "$valor" ]; then
        echo "[siga] Falta a variavel $nome. Veja docs/coolify.md." >&2
        exit 1
    fi
done

# Um volume novo pode vir vazio ou com outro dono.
for pasta in cache copias exportacoes fotografias logs pdf sessoes; do
    mkdir -p "storage/$pasta"
done
chown -R www-data:www-data storage

tentativa=1
until siga migrar; do
    if [ "$tentativa" -ge 10 ]; then
        echo "[siga] Nao foi possivel preparar a base de dados. Veja o erro acima." >&2
        exit 1
    fi
    tentativa=$((tentativa + 1))
    sleep 3
done
siga seed

echo "[siga] Pronto: $APP_URL"
exec "$@"
