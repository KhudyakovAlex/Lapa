# Копирование и восстановление каталога DEV

[Скрипт PowerShell](../Site/tools/catalog-backup.ps1) сохраняет семь [таблиц каталога и учёта экземпляров](DATABASE.md) со структурой и ID, фотографии моделей и собственные снимки экземпляров. Он не включает пользователей, права, раскладки, ключи и остальную БД сайта. Внутри могут быть данные закупок, треки и фотографии. Храните копию в закрытой папке вне Git и вне веб-корня.

Начиная с миграции 000016 у экземпляров, их событий и хабов могут быть ссылки на склады. Для полного переноса отдельно сохраните закрытую таблицу `warehouses` с адресами и восстановите её с исходными ID до загрузки экземпляров. Проверка семи таблиц не подтверждает наличие этих складов на целевой базе.

## Снимок перед изменениями

Нужны PowerShell 7.4+ (сохраняет байты вывода mysqldump), локальный Docker Desktop с запущенным [DEV](../Site/README.md) и уже загруженный образ mysql:8.4. Из корня репозитория выполните команды ниже. На время копирования приостановите правки каталога и экземпляров. Файлы читаются отдельно от транзакции MySQL.

```powershell
$copy = Join-Path $env:LOCALAPPDATA ("Lapa/backups/" + (Get-Date -Format yyyyMMdd-HHmmss))
./Site/tools/catalog-backup.ps1 -Directory $copy
```

Скрипт требует новую папку. В ней появятся `catalog.sql`, числа строк `counts.tsv`, контрольные суммы SHA-256 `files.csv` и копии файлов с путями относительно Site. Папки без связанных файлов могут отсутствовать. При ошибке не начинайте удаление. Проверьте причину и сделайте новый снимок. В Beads сохраните путь к успешной копии и отдельно путь к журналу сверки.

## Проверка и подготовка переноса

Архив хранится в `device_models.archived_at` и переносится с моделью. В старых копиях этого столбца нет. Согласуйте схему снимка с миграциями целевой базы. Проверьте, что у архивных моделей сохранены ID, экземпляры и фото, а действующих предложений нет. Если у экземпляров заполнен `marketplace_purchase_id`, для полного переноса нужны также связанные закупки и их владельцы. Семь таблиц снимка этих связей целиком не покрывают.

Для полного переноса хабов и физических комплектов отдельно сохраните `hub_models`, `hub_model_slots`, `hub_firmware_versions`, `hubs`, `hub_device_instances`, `kits` и `kit_device_instances`. Загружайте их в этом порядке после восстановления экземпляров с исходными ID. Снимки со старой таблицей `hub_hardware_versions` восстанавливайте на схеме до миграции 000015, затем примените миграцию. Справочник типов комплектующих входит в `catalog_categories`. На пустой базе запускайте `HubPartSeeder` после загрузки снимка, чтобы сохранить номера категорий.

Укажите путь к существующей доверенной копии в `$copy`. Для проверки достаточно первой команды. Вторая дополнительно создаёт `data.sql` для переноса в уже созданные пустые таблицы, включая значения AUTO_INCREMENT.

```powershell
./Site/tools/catalog-backup.ps1 -Directory $copy -VerifyOnly
./Site/tools/catalog-backup.ps1 -Directory $copy -VerifyOnly -ExportData
```

Каждая проверка сверяет хеши, запускает одноразовый MySQL без сети, загружает `catalog.sql`, сравнивает числа строк и ссылки на файлы с манифестом и останавливает временный контейнер. Код завершения должен быть 0. Не используйте чужие дампы. Контрольные суммы выявляют повреждение, но не подтверждают автора. Файл `data.sql` создаётся однократно и не входит в исходный манифест.

## Восстановление в отдельном чистом DEV

Подготовьте **отдельную** копию Site той же версии с собственным проектом Compose, свободным портом nginx и новым томом MySQL. При необходимости остановите исходный nginx на время проверки. Не подключайте существующий том. Установите зависимости, примените миграции и создайте права по [инструкции сайта](../Site/README.md). До импорта не открывайте Pro для записи.

В PowerShell из папки нового Site проверьте через `docker compose ps` имя проекта и порт. Переменная `$copy` указывает на проверенную копию с `data.sql`. Импорт допускается только при пустых семи таблицах и отсутствии старых папок со снимками.

```powershell
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
$dirs = 'public/uploads/catalog','storage/app/private/instances'
foreach ($dir in $dirs) {
    if (Test-Path $dir) { throw "Проверьте существующую папку $dir" }
}
$count = docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -N -u"$MYSQL_USER" "$MYSQL_DATABASE" -e "SELECT (SELECT COUNT(*) FROM catalog_categories)+(SELECT COUNT(*) FROM device_models)+(SELECT COUNT(*) FROM device_offers)+(SELECT COUNT(*) FROM device_photos)+(SELECT COUNT(*) FROM device_instances)+(SELECT COUNT(*) FROM device_instance_events)+(SELECT COUNT(*) FROM device_issues)"'
if ($count -ne '0') { throw 'Нужен чистый DEV' }
Get-Content -LiteralPath "$copy/data.sql" -Raw -Encoding utf8 | docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql --default-character-set=utf8mb4 -u"$MYSQL_USER" "$MYSQL_DATABASE"'
foreach ($dir in $dirs) {
    if (Test-Path "$copy/$dir") {
        New-Item -ItemType Directory -Force -Path (Split-Path $dir) | Out-Null
        Copy-Item -LiteralPath "$copy/$dir" -Destination $dir -Recurse
    }
}
```

Сделайте снимок нового DEV в третьей папке. Сравните оба `counts.tsv` и строки фотографий в `files.csv` по путям и хешам. Проверьте в Pro модель с несколькими предложениями, главную фотографию и при наличии экземпляра его номер, QR, историю, снимок и проблемы. Приватные файлы должны оставаться в `storage/app/private`. При сбое сохраните исходный DEV и копию, повторите импорт в новой чистой установке. Не применяйте дамп поверх рабочей базы. Для возврата одной записи сначала извлеките её из проверенной копии и проверьте текущие связи и изменения после даты снимка.
