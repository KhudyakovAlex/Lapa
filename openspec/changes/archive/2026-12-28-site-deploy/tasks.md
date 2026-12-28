# Tasks: site-deploy

- [x] Настроить SSH-доступ на Beget по ключу.
- [x] Включить PHP 8.5 и создать MySQL 8 БД `l580al9x_lapa`.
- [x] Сделать бэкап старого сайта (`~/backups/`).
- [x] Собрать production `vendor` и загрузить Laravel в `~/lapa-home.ru/`, публичные файлы — в `~/lapa-home.ru/public_html/`.
- [x] Создать `.env` production (права 600), сгенерировать `APP_KEY`, выполнить `migrate --force` и `optimize`.
- [x] Проверить ответ `https://lapa-home.ru`, `https://www.lapa-home.ru`, `http://lapa-home.ru` — 200.
- [x] Описать деплой и обновление в `Site/README.md` и артефакт шага в `Prototype/step-02-site-deploy.md`.
