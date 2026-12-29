# Каталог устройств в /pro

Дата: 29.12.2026

Сделано:
- Панельные права по образцу Dominion: тип `ui_panels`, действие `open`, ресурсы `users`, `roles`, `catalog` (`panel.pro.<key>.open`), `User::hasPanel()`, middleware `pro.permission:panel.pro.<key>.open`; в форме роли — блок «Страницы».
- Каталог: миграция `2026_12_29_000003_create_catalog_tables` (`catalog_categories`, `device_models`, `device_offers`), модели `CatalogCategory`, `DeviceModel`, `DeviceOffer`.
- `/pro/catalog` — «Дерево категорий»: редактирование дерева категорий (CRUD с выбором родителя и защитой от циклов, + раздел, ↑/↓). Непустую категорию удалить нельзя.
- `/pro/catalog/models` — «Модели устройств»: слева дерево категорий (выбор ветки, «Все модели»), в центре таблица моделей выбранной ветки (с подкатегориями) с ↑/↓ и «✎ ×», карточка модели с фотографиями и предложения открываются в отдельных панелях Dockview. Расположение панелей можно менять. `/pro/catalog/models/{id}/edit` редиректит на эту страницу с `?category=&model=`.
- Сортировка ↑/↓ на своём уровне: категории среди siblings, модели внутри категории; миграция `2026_12_29_000004_add_sort_order_to_catalog_tables`. Фото и предложения внутри модели тоже сортируются ↑/↓; главное фото — первое, выбирается ★ (миграция `2026_12_29_000010_add_sort_order_to_photos_and_offers`).
- Карточка модели (миграция `2026_12_29_000005_add_catalog_card_fields`): описание, фото, протокол (ничего / Zigbee / Matter по Wi-Fi). Фото — несколько на модель (`device_photos`, миграция `2026_12_29_000008_create_device_photos_table`): загрузка нескольких файлов jpg/png/webp до 4 МБ или вставка из буфера Ctrl+V; удаление по одному. У предложения — магазин (`shop`: ничего / Озон / ВБ / АлиЭкспресс, миграция `2026_12_29_000006_add_shop_to_device_offers`), цена в ₽ за шт и срок поставки двумя границами `delivery_from` / `delivery_to` в днях (миграция `2026_12_29_000009_change_offer_delivery_to_range`; от X до Y дн.); название у предложения убрано (миграция 000007).
- Права: `catalog.read` — просмотр дерева, `catalog.update` — изменения; сидер `AccessSeeder` дополнен.
- Тесты: `CatalogTest`, обновлён `ProAccessTest` — 11 тестов, 78 проверок, зелёные.

Проверено:
- `docker compose exec -T app php artisan migrate --force`, `db:seed --class=AccessSeeder --force`.
- `docker compose exec -T app php artisan test` — 11 passed.

Не проверено: ручной проход в браузере; деплой на Beget (миграции и сидер там не запускались).

Риск: каталог только локально; на Beget нужно применить новые миграции (000003–000005) и пересеять `AccessSeeder`, а также обеспечить запись в `Site/public/uploads/catalog`. Загрузка фото тестом не покрыта (в образе нет GD, только fileinfo) — проверена валидация и сброс фото.
