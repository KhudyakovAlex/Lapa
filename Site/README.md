# Сайт Lapa

Laravel 13 (PHP 8.3) + MySQL 8. Локальная разработка — в Docker, стек совместим с виртуальным хостингом Beget.

## Запуск

```sh
docker compose up -d --wait
```

- Сайт: <http://localhost:8080>
- Миграции: `docker compose exec app php artisan migrate`
- Тесты: `docker compose exec app php artisan test`
- Остановка: `docker compose down`
- Первый запуск на чистой машине: `docker compose run --rm app composer install`, затем `cp .env.example .env` и `docker compose exec app php artisan key:generate`.

MySQL: база `lapa`, пользователь `lapa`, пароль `lapa` (см. `.env`).

Требования к сайту — в [ТЗ.md](ТЗ.md).

## Деплой на Beget

- Сайт: <https://lapa-home.ru> (Beget Blog, PHP 8.5.14, MySQL 8.0).
- SSH: `l580al9x@l580al9x.beget.tech`, порт 22.
- Раскладка: корень Laravel — `~/lapa-home.ru/`, публичные файлы (`Site/public/`) — `~/lapa-home.ru/public_html/`. Бэкапы — `~/backups/`.
- PHP CLI на сервере: `/usr/local/bin/php8.5`. Штатный `composer` на сервере старый (1.10), поэтому `vendor` собирается локально под Composer 2 в Docker (`--no-dev --no-scripts`) и загружается архивом.
- Обновление: загрузить изменённые файлы и `vendor` (при смене зависимостей), затем на сервере:
  ```sh
  cd ~/lapa-home.ru
  /usr/local/bin/php8.5 artisan migrate --force
  /usr/local/bin/php8.5 artisan optimize
  ```
- `.env` на сервере лежит в `~/lapa-home.ru/.env` (права 600) и в git не хранится.
