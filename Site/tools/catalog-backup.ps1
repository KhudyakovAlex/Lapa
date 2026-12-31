#Requires -Version 7.4
# Снимок DEV и пробное восстановление в одноразовом MySQL без сети.
param([Parameter(Mandatory)][string]$Directory, [switch]$VerifyOnly, [switch]$ExportData)
$ErrorActionPreference = 'Stop'
$PSNativeCommandUseErrorActionPreference = $true
$root = [IO.Path]::GetFullPath($Directory, $PWD.Path)
$repo = [IO.Path]::GetFullPath("$PSScriptRoot/../..")
if ($root.StartsWith($repo, [StringComparison]::OrdinalIgnoreCase)) { throw 'Выберите папку вне репозитория' }
$sql = Join-Path $root 'catalog.sql'
$tables = 'catalog_categories device_models device_offers device_photos device_instances device_instance_events device_issues'
$counts = ($tables.Split(' ') | ForEach-Object { "SELECT '$_',COUNT(*) FROM $_" }) -join ' UNION ALL '
$paths = "SELECT CONCAT('public/',path) FROM device_photos UNION SELECT CONCAT('storage/app/private/',photo) FROM device_instances WHERE photo IS NOT NULL"
$test = 'lapa-verify-' + [guid]::NewGuid().ToString('N')
Push-Location "$PSScriptRoot/.."
try {
    if (!$VerifyOnly) {
        if (Test-Path -LiteralPath $root) { throw 'Нужна новая папка для копии' }
        docker compose exec -T app php -r 'require "vendor/autoload.php"; $app=require "bootstrap/app.php"; $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap(); if (!$app->environment("local") || config("database.connections.mysql.host") !== "mysql" || config("database.connections.mysql.database") !== "lapa") throw new Exception("Expected local mysql/lapa");'
        New-Item -ItemType Directory -Path $root | Out-Null
        $query = 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -N -B -u"$MYSQL_USER" "$MYSQL_DATABASE" -e "$1"'
        docker compose exec -T mysql sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump --single-transaction --skip-lock-tables --skip-add-drop-table --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 -u"$MYSQL_USER" "$MYSQL_DATABASE" $1' sh $tables > $sql
        docker compose exec -T mysql sh -c $query sh $counts | Set-Content "$root/counts.tsv"
        $files = docker compose exec -T mysql sh -c $query sh $paths
        foreach ($file in $files) {
            if ($file -notmatch '^(public/uploads/catalog|storage/app/private/instances)/[\w-]+\.(jpg|jpeg|png|webp)$') { throw "Незнакомый путь $file" }
            New-Item -ItemType Directory -Force -Path (Split-Path "$root/$file") | Out-Null
            Copy-Item -LiteralPath $file -Destination "$root/$file"
        }
        $hashes = foreach ($file in @('catalog.sql','counts.tsv') + @($files | Where-Object { $_ })) {
            [PSCustomObject]@{path=$file; sha256=(Get-FileHash -LiteralPath "$root/$file").Hash}
        }
        $hashes | Export-Csv "$root/files.csv"
    }
    $manifest = Import-Csv "$root/files.csv"
    foreach ($row in $manifest) {
        if ($row.path -notmatch '^(catalog\.sql|counts\.tsv|(public/uploads/catalog|storage/app/private/instances)/[\w-]+\.(jpg|jpeg|png|webp))$') { throw 'Незнакомый путь в манифесте' }
        if ($row.sha256 -ne (Get-FileHash -LiteralPath "$root/$($row.path)").Hash) { throw "Не совпала сумма $($row.path)" }
    }
    docker run --pull=never --rm -d --name $test --network none --tmpfs /var/lib/mysql -e MYSQL_RANDOM_ROOT_PASSWORD=yes -e MYSQL_DATABASE=restore -e MYSQL_USER=verify -e "MYSQL_PASSWORD=$test" mysql:8.4 | Out-Null
    try {
        $ready = $false
        for ($i=0; $i -lt 60; $i++) {
            $ready = docker exec $test sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -h127.0.0.1 -uverify restore -N -e "SELECT 1" 2>/dev/null || true'
            if ($ready -eq '1') { break }
            Start-Sleep 1
        }
        if ($ready -ne '1') { throw 'Тестовый MySQL не запустился' }
        docker cp $sql "$($test):/tmp/catalog.sql"
        docker exec $test sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -uverify restore < /tmp/catalog.sql'
        $check = 'MYSQL_PWD="$MYSQL_PASSWORD" mysql -N -B -uverify restore -e "$1"'
        $actual = docker exec $test sh -c $check sh $counts
        if (Compare-Object (Get-Content "$root/counts.tsv") $actual) { throw 'Количество строк не совпало' }
        $restored = docker exec $test sh -c $check sh $paths
        if (Compare-Object @($manifest.path) (@('catalog.sql','counts.tsv') + @($restored | Where-Object { $_ }))) { throw 'Список фотографий не совпал' }
        if ($ExportData) {
            # Для отдельного чистого DEV после миграций. Сохраняем следующий номер даже после удалений.
            if (Test-Path "$root/data.sql") { throw 'Файл data.sql уже существует' }
            docker exec $test sh -c 'MYSQL_PWD="$MYSQL_PASSWORD" mysqldump --no-create-info --skip-triggers --skip-lock-tables --skip-add-locks --no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 -uverify restore $1' sh $tables > "$root/data.sql"
            $sequence = "SELECT CONCAT('ALTER TABLE ',TABLE_NAME,' AUTO_INCREMENT=',AUTO_INCREMENT,';') FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND AUTO_INCREMENT IS NOT NULL"
            docker exec $test sh -c $check sh $sequence | Add-Content "$root/data.sql" -Encoding utf8
        }
        $actual
        "Проверено файлов с данными и фото: $($manifest.Count)"
    } finally {
        docker stop -t 10 $test | Out-Null
    }
} finally {
    Pop-Location
}
