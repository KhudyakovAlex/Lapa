<?php

namespace App\Console\Commands;

use App\Services\AddressMap\Import;
use App\Services\AddressMap\Index;
use App\Services\AddressMap\Release;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use RuntimeException;

class AddressMapRelease extends Command
{
    protected $signature = 'address-map:release {version} {--input= : Каталог индекса} {--activate : Переключить текущий выпуск}';

    protected $description = 'Проверить и загрузить выпуск адресной карты либо переключить текущий указатель';

    public function handle(Index $index): int
    {
        try {
            $digest = Release::verify($this->argument('version'));
            $version = $this->argument('version');
            $db = $index->connection();
            if ($input = $this->option('input')) {
                $manifest = json_decode(file_get_contents(Release::directory($version).'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
                foreach (['address' => 'addresses', 'feature' => 'features'] as $name => $file) {
                    $path = $input.'/'.$file.'.ndjson';
                    if (! is_file($path) || ! hash_equals($manifest[$name.'_digest'] ?? '', hash_file('sha256', $path))) {
                        throw new RuntimeException('Не совпадает контрольная сумма '.$file);
                    }
                }
                $migration = $this->call('migrate', [
                    '--database' => $db->getName(), '--path' => 'database/migrations/address-map', '--force' => true,
                ]);
                if ($migration !== self::SUCCESS) {
                    return self::FAILURE;
                }
                (new Import($index))->run($version, $input, $digest);
            }
            if ($this->option('activate')) {
                $ready = $db->table('releases')->where(['version' => $version, 'digest' => $digest])
                    ->whereNotNull('ready_at')->exists();
                if (! $ready) {
                    throw new RuntimeException('Индекс выпуска ещё не загружен');
                }
                Release::activate($version);
            }
        } catch (QueryException $error) {
            $this->error('Ошибка базы адресного индекса ('.($error->errorInfo[1] ?? $error->getCode()).').');

            return self::FAILURE;
        } catch (RuntimeException $error) {
            $this->error($error->getMessage());

            return self::FAILURE;
        }
        $this->info('Выпуск '.$version.' проверен.');

        return self::SUCCESS;
    }
}
