<?php

// Снимок для журнала сверки. Файлы и историю экземпляров сохраняет catalog-backup.ps1.
use App\Models\CatalogCategory;
use App\Models\DeviceModel;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

if (PHP_SAPI !== 'cli') {
    exit(1);
}

require __DIR__.'/../vendor/autoload.php';
$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

if (! $app->environment('local') || DB::connection()->getDatabaseName() !== 'lapa'
    || DB::connection()->getConfig('host') !== 'mysql') {
    throw new RuntimeException('Expected local mysql/lapa');
}

$snapshot = DB::transaction(fn () => [
    'observed_at' => now('Europe/Moscow')->toIso8601String(),
    'categories' => CatalogCategory::orderBy('id')->get(),
    'models' => DeviceModel::with(['offers', 'photos'])->withCount('instances')->orderBy('id')->get(),
]);

echo json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR), PHP_EOL;
