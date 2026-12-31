# Сборка адресной карты в DEV

Операции выполняются из `Site/`. Исходные данные и результаты сборки хранятся в `storage/app/address-map-*`. Публичные файлы выпуска попадают в `public/address-map/`. Оба каталога исключены из Git.

## Снимки

1. Взять `GarXMLFullURL` из [метаданных ФНС](https://fias.nalog.ru/WebServices/Public/GetLastDownloadFileInfo). Сохранить точный URL и номер версии.
2. Для каждого субъекта взять `<имя>.osm.pbf`, `<имя>.osm.pbf.md5`, `<имя>.state.txt` и `<имя>.poly` из [региональных вырезок OpenStreetMap France](https://download.openstreetmap.fr/extracts/russia/central_federal_district/) и [каталога полигонов](https://download.openstreetmap.fr/polygons/russia/central_federal_district/). Сверить даты репликации. Сохранить все четыре файла в `storage/app/address-map-sources`.
3. Из [Natural Earth](https://www.naturalearthdata.com/downloads/50m-cultural-vectors/) взять архивы масштаба 1:50 млн `ne_50m_admin_0_countries.zip`, `ne_50m_admin_1_states_provinces.zip`, `ne_50m_populated_places.zip` и [озёра](https://www.naturalearthdata.com/downloads/50m-physical-vectors/50m-lakes/). Имена файлов оставить исходными.
4. Сохранить открытые [глифы Noto Sans](https://tiles.openfreemap.org/fonts/Noto%20Sans%20Regular/1024-1279.pbf) и их [лицензию](https://github.com/google/fonts/blob/main/ofl/notosans/OFL.txt) в `public/address-map/glyphs/Noto Sans Regular/`. Для русских подписей обязательны `0-255.pbf` и `1024-1279.pbf`, для остальных надписей могут потребоваться дополнительные диапазоны.

```powershell
docker build -t lapa-address-map-tools tools/address-map
$mapMount = "type=bind,source=$($PWD.Path),target=/work"
docker run --rm --mount $mapMount lapa-address-map-tools python tools/address-map/gar.py https://fias-file.nalog.ru/downloads/2026.12.25/gar_xml.zip storage/app/address-map-sources/gar-20261225 44 76
docker run --rm --mount $mapMount lapa-address-map-tools python tools/address-map/build.py storage/app/address-map-sources storage/app/address-map-sources/gar-20261225 storage/app/address-map-build/pilot-20261231 public/address-map/releases/pilot-20261231-a pilot-20261231-a --region 44 kostroma_oblast 'Костромская область' --region 76 yaroslavl_oblast 'Ярославская область'
```

Для нового выпуска задавать новое имя каталога и версии. ZIP ФНС читается по HTTP Range с проверкой ETag. При отсутствии Range можно передать путь к уже скачанному архиву. В отчёте сохраняются SHA-256 извлечённых файлов, исходные номера репликации, объём и число записей. Сборка сначала пишет манифест и тайлы во временный каталог, затем переименовывает его в каталог выпуска.

## Контур России и границы регионов в обзоре Pro

Панель «Карта» загружает отдельный GeoJSON с обобщёнными границами регионов уже на минимальном масштабе. Сохраните архив линий версии 5.1.1 из [Natural Earth 1:10 млн](https://www.naturalearthdata.com/downloads/10m-cultural-vectors/10m-admin-1-states-provinces/) в каталог источников. SHA-256 архива `86acd56ce6c0e47f5fa79725591533b5766f26d6ed1437b086f2b8d4028fe456`.

```powershell
New-Item -ItemType Directory -Force public/address-map/regions | Out-Null
$source = 'storage/app/address-map-sources/ne_10m_admin_1_states_provinces_lines.zip'
$output = 'public/address-map/regions/russia-ne-5.1.1.geojson'
docker run --rm --mount $mapMount lapa-address-map-tools ogr2ogr -f GeoJSON -where "ADM0_A3 = 'RUS'" -select NAME_L,NAME_R -simplify 0.02 -lco COORDINATE_PRECISION=4 -lco RFC7946=YES $output "/vsizip//work/$source"
```

Для нового снимка используйте новое имя GeoJSON и обновите путь в `resources/views/pro/map.blade.php`. При отсутствии файла панель отображает границы из обзорных тайлов.

Для подсветки и перехода к региону нужен архив полигонов версии 5.1.1 из того же источника. SHA-256 архива `efc59726337323058f9446210adc96673179cd344e053666ee3d28cb58ba2b05`.

```powershell
docker run --rm --mount $mapMount lapa-address-map-tools python tools/address-map/region_areas.py storage/app/address-map-sources/ne_10m_admin_1_states_provinces.zip public/address-map/regions/russia-areas-ne-5.1.1.geojson
```

Контур России извлекается из того же архива стран 1:50 млн, что и суша на обзорной карте. При извлечении удаляются искусственные отрезки вдоль 180-го меридиана, полученные при разрезании геометрии.

```powershell
$source = 'storage/app/address-map-sources/ne_50m_admin_0_countries.zip'
$output = 'public/address-map/regions/russia-outline-ne-50m-v1.geojson'
$sql = "SELECT ST_Difference(ST_Boundary(geometry), GeomFromText('MULTILINESTRING((-180 0,-180 90),(180 0,180 90))', 4326)) AS geometry FROM ne_50m_admin_0_countries WHERE ADM0_A3 = 'RUS'"
docker run --rm --mount $mapMount lapa-address-map-tools ogr2ogr -f GeoJSON -dialect SQLite -sql $sql -a_srs EPSG:4326 -lco COORDINATE_PRECISION=5 -lco RFC7946=YES $output "/vsizip//work/$source"
```

## Промежуточный обзор областей

Для показа двух пилотных областей в Pro на масштабах 6–9 соберите промежуточный PMTiles из тех же снимков OSM. В нём хранятся основные дороги, водоёмы, реки и населённые пункты. Адресный индекс и выпуск детальных тайлов остаются общими с адресной картой.

```powershell
docker run --rm --mount $mapMount lapa-address-map-tools python tools/address-map/regional.py public/address-map/regions/pilot-44-76-z6-v1.pmtiles storage/app/address-map-sources/kostroma_oblast.osm.pbf storage/app/address-map-sources/yaroslavl_oblast.osm.pbf
```

Для новых снимков задайте новое имя PMTiles и обновите путь в `resources/views/pro/map.blade.php`.

## Проверка и переключение

DEV использует отдельную MySQL-схему `lapa_address_map_dev`. Её создают с кодировкой `utf8mb4` и сопоставлением `utf8mb4_0900_as_cs`. Пользователю базы сайта выдаётся доступ к этой схеме. Параметр `ADDRESS_MAP_DATABASE` позволяет задать имя схемы. `ADDRESS_MAP_CONNECTION` переключает подключение Laravel, если отдельное подключение определено в конфигурации.

```powershell
npm.cmd run build
docker compose exec -T nginx nginx -t
docker compose exec -T nginx nginx -s reload
docker run --rm --mount $mapMount lapa-address-map-tools python tools/address-map/verify.py public/address-map/releases/pilot-20261231-a storage/app/address-map-build/pilot-20261231/detail-reference.pmtiles --url http://host.docker.internal:8080/address-map/releases/pilot-20261231-a
docker compose exec -T app php -d memory_limit=512M artisan address-map:release pilot-20261231-a --input=storage/app/address-map-build/pilot-20261231
docker compose exec -T app php artisan address-map:release pilot-20261231-a --activate
```

Скрипт сравнивает содержимое каждого упакованного тайла с единым архивом и проверяет начало, середину и конец файлов через nginx. Команда Laravel сверяет SHA-256 статических файлов и индекса, загружает отдельную схему и помечает выпуск готовым после транзакции. `--activate` заменяет только указатель после проверки готовности. Для отката исполнить последнюю команду с идентификатором предыдущего выпуска. Старые вкладки сохраняют версию в запросах.

Проверять в [панелях DEV](http://localhost:8080/dev/address-map). Независимые экземпляры используют один набор данных и разные параметры. Публикация данных OSM требует сохранения атрибуции и соблюдения ODbL с учётом связей, производных от OSM. Условия выпуска описаны в [разборе источников](../../../Research/site-address-map.md).
