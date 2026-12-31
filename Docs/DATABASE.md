# База данных сайта

Схема локального MySQL 8.4 на 31.12.2026. Источники — [миграции](../Site/database/migrations), [модели Laravel](../Site/app/Models) и [маршруты Pro](../Site/routes/web.php). Из каталога `Site` состояние конкретной установки показывает `docker compose exec -T app php artisan migrate:status`.

## Каталог и склад

Стрелка ведёт от родителя к зависимым строкам. На каждой связи допустимо несколько дочерних записей.

```mermaid
flowchart LR
    C[catalog_categories] -->|parent_id| C
    C -->|category_id| M[device_models]
    M -->|device_model_id| O[device_offers]
    M -->|device_model_id| P[device_photos]
    M -->|device_model_id| I[device_instances]
    M -->|device_model_id| B[marketplace_purchases]
    B -->|marketplace_purchase_id| I
    B -->|marketplace_purchase_id| S[marketplace_status_events]
    B -->|marketplace_purchase_id| A8[marketplace_amount_events]
    I -->|device_instance_id| E[device_instance_events]
    I -->|device_instance_id| D[device_issues]
    W[warehouses] -->|warehouse_id| I
    UO[users] -->|user_id| EM[employees]
    EM -->|employee_id| ORD[orders]
    W -->|warehouse_id| E
    W -->|warehouse_id| H[hubs]
    HM[hub_models] -->|hub_model_id| H
    HM -->|hub_model_id| HS[hub_model_slots]
    M -->|device_model_id| HS
    HS -->|hub_model_slot_id| HP[hub_device_instances]
    H -->|hub_id| K[kits]
    H -->|hub_id| HP[hub_device_instances]
    I -->|device_instance_id| HP
    K -->|kit_id| KI[kit_device_instances]
    I -->|device_instance_id| KI
```

| Таблица | Что хранит | Ограничения |
|---|---|---|
| `catalog_categories` | `title`, `parent_id`, `sort_order`, `hub_part_key` | Ключ ветки комплектующих уникален, `root` у её корня, у обычных категорий `NULL`. У корня родитель пуст. Дочерние категории и модели блокируют удаление категории. |
| `device_protocols` | Код, название, логотип | Начальные записи `none`, `zigbee`, `matter_wifi`. |
| `marketplaces` | Код, название, короткое название, логотип | Начальные записи `ozon`, `wb`, `aliexpress`. |
| `marketplace_domains` | Домен и код маркетплейса | Уникальный домен связан с одной площадкой. |
| `device_models` | Категория, `title`, `description`, `protocol`, `segment`, `archived_at`, порядок | `protocol` хранит код из `device_protocols`. Сегменты `standard` по умолчанию и `premium`. Пустое `archived_at` у активной модели и черновика. |
| `device_offers` | `url`, `shop`, `price` за штуку, `delivery_from`, `delivery_to` в днях, `checked_on`, порядок | `shop` хранит код из `marketplaces` или пустое значение. Обе границы срока независимы. |
| `device_photos` | `path` относительно `Site/public`, порядок | У модели может быть несколько снимков. Файлы лежат в `uploads/catalog`. |
| `device_instances` | `status`, `serial`, `ieee`, `supplier`, `purchase_order`, `unit_cost`, `location`, `tracking`, `notes`, `photo`, `revision` | Заполненный IEEE уникален. Номер для QR формируется из ID в формате `LAPA-%08d`. Экземпляр блокирует удаление модели. |
| Партия из закупки | `marketplace_purchases.units_per_pack`, `confirmed_amount`, `device_instances.marketplace_purchase_id`, `purchase_unit` | Уникальна пара закупки и порядкового номера единицы с 1. В ручном учёте оба поля связи пусты. Экземпляры защищают закупку от удаления. |
| Изменение на площадке | `marketplace_purchases.status` при импорте, `observed_status`, `status_checked_at`, `status_revision` | Только подтверждённое наблюдение текущей версии меняет статус и увеличивает версию. Отправка может перевести ожидаемые единицы из `ordered` в `incoming` с отдельными событиями. |
| Место получения | `marketplace_purchases.pickup_place` | Необязательная подпись ПВЗ владельца до 120 символов. Не копируется в общее складское местонахождение. |
| Повторные заказы | `trust_repeats`, `automatic` | Разрешение хранится на партии-образце. В рамках активного подключения сравниваются артикул, вариант, продавец, название и подтверждённая комплектность. Признак автоматического создания новой закупки сам по себе прав не даёт. |
| Сверка стоимости | `observed_quantity`, `observed_amount`, `review_revision`, `amount_reviewed` | Исходные поля импорта сохраняются. Новая наблюдаемая сумма сбрасывает отметку о проверке. Подтверждение новой стоимости целой партии меняет `confirmed_amount`, стоимость и версии экземпляров. |
| `marketplace_amount_events` | Закупка, прежняя и наблюдаемая суммы, решение, автор, время | Журнал явных решений владельца. Отменённые и возвращённые единицы сохраняют историю. |
| `marketplace_status_events` | Закупка, `previous_status`, `status`, `created_at`, `read_at` | Владелец определяется по закупке. Новый переход создаёт одно непрочитанное уведомление. |
| `device_instance_events` | Этап, место, трек, `actor` текстом и `occurred_on` | История переходов конкретной единицы. |
| `device_issues` | `stage`, `kind`, `description`, `detected_on`, `status`, `solution`, `resolved_on` | Состояния `open`, `working`, `resolved`. События и проблемы блокируют удаление экземпляра. |
| `warehouses` | Уникальное название, `address`, `address_details`, `latitude`, `longitude` | При создании и изменении обязательны здание из адресной базы и координаты. В JSON сохраняются ключ, источник, версия справочника, идентификатор ГАР при наличии, части адреса и необязательные уточнения. У складов до миграции 000018 JSON может быть пустым до выбора здания. Подъезд, этаж, домофон и комментарий не входят в публичную подпись метки. |
| `warehouse_id` | Внешний ключ в `device_instances`, `device_instance_events` и `hubs` | При сохранении экземпляра в `stored` или хаба в `assembly` и `ready` приложение требует склад. В прежних событиях поле может быть пустым. Ссылки защищают склад от удаления. При смене склада хаба меняется и склад установленных деталей. |
| `hub_models` | Уникальное название, комментарий | Прежние аппаратные версии перенесены с теми же ID. |
| `hub_model_slots` | `hub_model_id`, `device_model_id` | Каждая позиция требует одну конкретную модель комплектующего. Для одинаковых деталей создаются отдельные позиции. |
| `hub_firmware_versions` | Уникальное название версии | Справочник прошивок независим от аппаратной конфигурации. |
| `hubs` | Название, серийный номер, `hub_model_id`, `firmware_version_id`, `status`, комментарий | Заполненный серийный номер уникален. Начальное состояние `assembly`. Для `ready` и `active` требуются все позиции модели и версия прошивки. Состояние `retired` окончательное. |
| `kits` | Физический комплект с названием, комментарием и `hub_id` | У комплекта один хаб. У хаба может быть несколько комплектов. |
| `hub_device_instances` | `hub_id`, `hub_model_slot_id`, уникальный `device_instance_id` | Пара хаб и позиция уникальна. Старые установки могут не иметь позиции. При снятии удаляется только связь. |
| `kit_device_instances` | `kit_id`, `device_instance_id` | Один экземпляр входит максимум в один комплект. Связь защищает экземпляр и комплект от удаления. |

У предложения отдельно хранятся рейтинг товара `rating`, отзывы `reviews_count`, продажи `sales_count`, продавец `seller`, его оценка `seller_rating` и признак процентов `seller_rating_percent`. NULL означает отсутствие данных. Сводные значения в таблице моделей вычисляются по предложениям. Порог рейтинга и поиск троек применяет агент по [регламенту](CATALOG_REFRESH.md). В БД нет отдельной таблицы троек или ограничения рейтинга 4.

У экземпляра закупка зафиксирована собственными полями. Изменение ссылки или цены в каталоге не меняет историю закупки. Этапы, формирование номера и выбор снимка предыдущего экземпляра определяет [DeviceInstance](../Site/app/Models/DeviceInstance.php). Собственный файл относится к закрытому диску Laravel. Изменения карточки проверяют `revision` в [контроллере](../Site/app/Http/Controllers/Pro/DeviceInstanceController.php).

[OfferWriter::remove](../Site/app/Services/OfferWriter.php) блокирует модель и снимает предложение. При снятии последнего предложения [DeviceModel::deleteFromCatalog](../Site/app/Models/DeviceModel.php) проверяет внешние связи. Модели с экземплярами, закупками или другими связями получают `archived_at`. Номера, фото и история сохраняются. Регистрация экземпляров без предложений также архивирует модель. `OfferWriter::append` снимает отметку при добавлении предложения в той же транзакции. Прямое удаление используемой модели запрещено. При удалении неиспользуемой модели её предложения и записи фото удаляются каскадно. [DevicePhoto](../Site/app/Models/DevicePhoto.php) удаляет свободный файл после фиксации транзакции. Прямой DELETE обходит проверки и очистку файлов.

## Доступ и инфраструктура

- `marketplace_accounts` хранит привязки покупателя в Pro. В паре `user_id` и `shop` уникальны название `name` и случайный UUID `connection_key` по отдельности. Удаление сотрудника каскадно удаляет его привязки. Признаки заказов для сравнения остаются в профиле Chrome.
- `marketplace_sync_runs` хранит до 30 автоматических запусков для подключения. Запись содержит дату, режим, счётчики и категорию ошибки. При удалении подключения журнал удаляется каскадно.
- `marketplace_purchases` хранит подтверждённые позиции владельца. Ссылки на сотрудника и модель защищены от удаления, при отключении площадки `marketplace_account_id` обнуляется, сохраняются `shop` и `account_name`. Внутри подключения уникален `line_key` — отпечаток RID WB либо номера заказа, артикула и варианта (при отсутствии артикула — названия и продавца) с индексом повтора. `quantity` измеряется в упаковках, `price` и `amount` содержат доступные цену и сумму строки в рублях. Отсутствующие значения остаются пустыми.

- `employees` хранит ФИО в `title`, один тип работы в `type` (`courier`, `electrician`, `engineer`), адрес с обязательным зданием в `address` и `address_details`, координаты в `latitude` и `longitude`. Обязательный уникальный `user_id` ссылается на `users.id`. У аккаунта может быть максимум одна карточка сотрудника. Удаление связанного аккаунта запрещено, отключение входа сохраняет связь.
- `users` и `roles` связаны через `user_roles`. У аккаунта может быть несколько ролей доступа независимо от типа сотрудника. `role_permissions` связывает роль с типом ресурса, действием и необязательным конкретным ресурсом.
- `resource_types` задаёт типы, `resources` — объекты, `actions` — действия. Составные внешние ключи проверяют принадлежность действия и ресурса к одному типу. [AccessSeeder](../Site/database/seeders/AccessSeeder.php) создаёт системные права и панели. Для каталога и экземпляров раздельно нужны открытие панели, чтение и право изменения.
- `pro_user_layouts` хранит именованные раскладки Dockview с `user_id`, `name` и JSON-снимком панелей. Имя уникально для владельца. Удаление пользователя каскадно удаляет его личные раскладки.
- `pro_default_layouts` хранит снимки для фиксированных ключей `catalog`, `inventory`, `access`. Пустой снимок означает исходную раскладку из приложения. Изменять снимки может только `admin`. Текущая раскладка сотрудника сохраняется в браузере.
- Laravel ведёт `migrations`, `sessions`, `password_reset_tokens`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`.
- `orders` хранит клиентские заказы отдельно от закупок. `kind` задаёт услугу или комплект, `customer_path` — путь клиента, `description` — состав и работы. `required_type` задаёт минимальный уровень. Назначение `employee_id` ссылается на `employees.id` и защищено от удаления. Для статусов `new` и `cancelled` исполнитель необязателен, для `in_progress` и `completed` обязателен.
- Телефон `phone` и адрес выезда `address` обязательны. В `address_details` храним сведения о доме и пояснения для выезда. Для ручного ввода источник — `manual`. Координаты `latitude` и `longitude` могут отсутствовать только вместе. `delivery_address` заполняют при отдельной доставке. Данные заказа не входят в [снимок каталога](CATALOG_BACKUP.md).
