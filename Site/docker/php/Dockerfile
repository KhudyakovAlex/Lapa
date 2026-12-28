FROM php:8.3-fpm-alpine

RUN apk add --no-cache git unzip icu-dev libzip-dev oniguruma-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring intl bcmath zip opcache

# Локальный dev: на Windows bind-mount файлы принадлежат root, поэтому php-fpm
# должен работать от root, иначе storage/ и bootstrap/cache/ недоступны для записи.
RUN sed -i 's/^user = www-data/user = root/; s/^group = www-data/group = root/' /usr/local/etc/php-fpm.d/www.conf

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html
