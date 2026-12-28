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
