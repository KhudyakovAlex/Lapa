# Шаг 2 — деплой сайта на Beget (site-deploy)

Дата: 28.12.2026

Сделано:
- Доступ по SSH настроен: `l580al9x@l580al9x.beget.tech`, порт 22, вход по ключу (`~/.ssh/authorized_keys`).
- В панели Beget для `lapa-home.ru` включён PHP 8.5 (веб отдаёт `X-Powered-By: PHP/8.5.14`), создана MySQL 8.0 БД `l580al9x_lapa` (пользователь `l580al9x_lapa`).
- Сделан бэкап старого сайта: `~/backups/lapa-home.ru-20261228-225547.tar.gz`; старый `public_html` также перемещён в `~/backups/public_html-20261228-230355`.
- Production-архив собран локально в Docker (`composer install --no-dev --no-scripts --optimize-autoloader`), `vendor` 27 МБ.
- Раскладка на сервере: корень Laravel — `~/lapa-home.ru/` (`app`, `bootstrap`, `config`, `database`, `resources`, `routes`, `storage`, `vendor`, `artisan`, `.env`), публичные файлы — `~/lapa-home.ru/public_html/` (`index.php`, `.htaccess`, `favicon.ico`, `robots.txt`). `public/index.php` работает без правок, т.к. `public_html` лежит на уровне `public/`.
- `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://lapa-home.ru`, `APP_LOCALE=ru`, `DB_CONNECTION=mysql`, `DB_HOST=localhost`, `DB_DATABASE=l580al9x_lapa`; `APP_KEY` сгенерирован; права 600.
- Выполнены `php8.5 artisan package:discover`, `migrate --force`, `optimize` (config/events/routes/views CACHE).

Проверено:
- `php8.5 artisan migrate --force` — таблицы `users`, `sessions`, `cache`, `jobs` и др. созданы в MySQL.
- `php8.5 artisan about` — Laravel 13.49.0, PHP 8.5.14, environment production, debug OFF, драйверы mysql/database.
- `curl` `https://lapa-home.ru` — HTTP 200, `<title>Lapa</title>`; `https://www.lapa-home.ru` — 200; `http://lapa-home.ru` — 200.
- `storage/logs/laravel.log` на сервере отсутствует (ошибок нет).

Не проверено: фоновые очереди/крон на Beget (не настроены), отправка почты (сейчас `MAIL_MAILER=log`).

Риски:
- Локально PHP 8.3, на Beget — 8.5.14; при проблемах переключить сайт в панели на PHP 8.3 и проверить.
- `composer` на сервере старый (1.10), поэтому зависимости ставятся локально и загружаются с `vendor`; при обновлении зависимостей пересобирать архив.
