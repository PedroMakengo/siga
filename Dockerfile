# SIGA: PHP + Apache. A mesma imagem serve o site e corre as tarefas de cada minuto (docker-compose.yml).
FROM composer:2 AS dependencias
WORKDIR /app
COPY composer.json composer.lock ./
# As extensões do PHP estão na imagem final, e não nesta.
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-reqs
COPY app ./app
RUN composer dump-autoload --no-dev --optimize --no-interaction --ignore-platform-reqs

FROM php:8.5-apache
# O mbstring, o xmlwriter e o OPcache já vêm na imagem oficial.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libfreetype6-dev libjpeg62-turbo-dev libpng-dev libwebp-dev libzip-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg --with-webp \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql zip \
    && a2enmod deflate headers remoteip rewrite \
    && rm -rf /var/lib/apt/lists/*

COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/zz-siga.ini
COPY docker/siga.sh /usr/local/bin/siga
COPY docker/arranque.sh /usr/local/bin/siga-arranque
COPY docker/tarefas.sh /usr/local/bin/siga-tarefas

WORKDIR /var/www/siga
COPY . .
COPY --from=dependencias /app/vendor ./vendor
# Falha aqui, e não em produção, se faltar alguma extensão do PHP.
RUN chmod 755 /usr/local/bin/siga /usr/local/bin/siga-arranque /usr/local/bin/siga-tarefas \
    && php -r 'foreach (["gd", "mbstring", "pdo_mysql", "xmlwriter", "zip", "Zend OPcache"] as $e) { if (!extension_loaded($e)) { fwrite(STDERR, "Falta a extensao $e\n"); exit(1); } }' \
    && chown -R www-data:www-data storage

EXPOSE 80
ENTRYPOINT ["siga-arranque"]
CMD ["apache2-foreground"]
