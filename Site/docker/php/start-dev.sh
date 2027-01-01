#!/bin/sh
set -eu

# Файл с настройками и ключами живёт только в памяти этого контейнера.
# Переменная достанется PHP-FPM, но не docker compose exec и тестам.
cache_dir=$(mktemp -d /dev/shm/lapa-config.XXXXXX)
export APP_CONFIG_CACHE="$cache_dir/config.php"

watch_config() {
    previous=''
    while :; do
        if [ -f .env ] && [ -f vendor/autoload.php ]; then
            current=$(sha256sum .env config/*.php bootstrap/providers.php composer.lock 2>/dev/null | sha256sum)
            if [ "$previous" != "$current" ]; then
                # Собираем отдельно, чтобы запрос не прочитал частично записанный PHP.
                if APP_CONFIG_CACHE="$cache_dir/next.php" php artisan config:cache --quiet >/dev/null 2>&1; then
                    mv "$cache_dir/next.php" "$APP_CONFIG_CACHE"
                else
                    rm -f "$APP_CONFIG_CACHE" "$cache_dir/next.php"
                    echo 'Кеш настроек не собран. Laravel читает исходные файлы.' >&2
                fi
                previous=$current
            fi
        elif [ -n "$previous" ]; then
            rm -f "$APP_CONFIG_CACHE"
            previous=''
        fi
        sleep 2
    done
}

watch_config &
exec php-fpm -R
