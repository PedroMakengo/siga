#!/bin/sh
# Consola do SIGA com o utilizador do servidor web. Como root, deixaria em storage/ ficheiros que o site não consegue escrever.
# Uso, no Terminal do Coolify: siga correio:testar pessoa@exemplo.ao
cd /var/www/siga || exit 1
if [ "$(id -u)" = 0 ]; then
    exec setpriv --reuid=www-data --regid=www-data --init-groups php bin/console "$@"
fi
exec php bin/console "$@"
