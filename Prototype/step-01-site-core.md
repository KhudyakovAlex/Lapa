# Шаг 1 — каркас сайта (site-core)

Дата: 28.12.2026

Сделано:
- `Site/` — Laravel 13 (PHP 8.3, `composer create-project`), пакет назван `laravel/laravel`, приложение — Lapa.
- `Site/docker-compose.yml`: `app` (php-fpm 8.3 + Composer), `nginx` (порт 8080), `mysql` 8.4 (БД `lapa`, пользователь `lapa`, healthcheck).
- `Site/docker/php/Dockerfile`: расширения `pdo_mysql`, `mbstring`, `intl`, `bcmath`, `zip`, `opcache`; для Windows bind-mount php-fpm работает от root (`php-fpm -R`).
- `.env.example` и локальный `.env` переведены на MySQL, `APP_NAME=Lapa`, `APP_URL=http://localhost:8080`, локаль `ru`.
- Удалены сгенерированные Laravel `Site/AGENTS.md` и `Site/CLAUDE.md` (конфликтуют с правилами проекта).
- Удалён неиспользуемый `database/database.sqlite`.

Проверено:
- `docker compose build app` — образ собирается;
- `docker compose up -d --wait` — все сервисы healthy;
- `docker compose exec app php artisan migrate --force` — миграции применены к MySQL;
- `curl http://127.0.0.1:8080/` — HTTP 200.

Не проверено: деплой на Beget (нет доступа), PHP-версия конкретного тарифа Beget.
