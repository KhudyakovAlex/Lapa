# Раздел /pro и RBAC сайта

Дата: 29.12.2026

Сделано:
- Схема RBAC (порт Dominion без scope): миграции `2026_12_29_000001_add_access_fields_to_users`, `2026_12_29_000002_create_access_tables`; модели `User`, `Role`, `ResourceType`, `Resource`, `Action`, `RolePermission`.
- Middleware `pro.auth` и `pro.permission`; вход/выход по логину и паролю, `X-Robots-Tag: noindex, nofollow`, `Disallow: /pro` в `robots.txt`.
- `/pro`: сводка, пользователи (создание, редактирование, статус, роли, отключение), роли (создание, права, удаление).
- `AccessSeeder`: ресурсы `users`/`roles`, системная роль «Администратор», пользователь `admin` (пароль из `LAPA_ADMIN_PASSWORD`, иначе `admin12345`).
- Тесты: `AccessRbacTest`, `ProAccessTest` (7 тестов, 36 проверок — зелёные).

Проверка:
- `docker compose exec -T app php artisan migrate --force`, `db:seed --class=AccessSeeder --force`.
- `docker compose exec -T app php artisan test` — 7 passed.
- `curl http://localhost:8080/pro/login` — 200, `X-Robots-Tag: noindex, nofollow`.

Не проверено: вход через браузер вручную; деплой на Beget.

Риск: пароль `admin12345` по умолчанию — на сервере задать `LAPA_ADMIN_PASSWORD`; гости на `/pro` получают редирект на логин, а не 404.
